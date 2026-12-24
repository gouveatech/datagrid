<?php

declare(strict_types=1);

namespace GouveaTech\DataGrid\Tests;

use GouveaTech\Authorization\Contract\AuthorizationManagerInterface;
use GouveaTech\Authorization\Context\AuthorizationContext;
use GouveaTech\Authorization\Decision\AuthorizationDecision;
use GouveaTech\Authorization\Identity\AuthorizationPrincipal;
use GouveaTech\Authorization\Permission\PermissionName;
use GouveaTech\Authorization\Request\AuthorizationRequest;
use GouveaTech\Authorization\Request\AuthorizationResource;
use GouveaTech\DataGrid\GridAction;
use GouveaTech\DataGrid\Integration\AuthorizationRecordAuthorizer;
use GouveaTech\DataGrid\Integration\SecurityCsrfVerifier;
use GouveaTech\DataGrid\ArrayDataSource;
use GouveaTech\DataGrid\ActionDispatcher;
use GouveaTech\DataGrid\DataGrid;
use GouveaTech\DataGrid\DataSourceInterface;
use GouveaTech\DataGrid\Exception\InvalidGridStateException;
use GouveaTech\DataGrid\GridBuilder;
use GouveaTech\DataGrid\GridCsvExporter;
use GouveaTech\DataGrid\GridQuery;
use GouveaTech\DataGrid\GridResult;
use GouveaTech\DataGrid\GridSelection;
use GouveaTech\DataGrid\GridState;
use GouveaTech\DataGrid\HtmlGridRenderer;
use GouveaTech\Security\Csrf\CsrfProtector;
use GouveaTech\Security\Csrf\CsrfTokenStoreInterface;
use PHPUnit\Framework\TestCase;

final class GridBehaviorTest extends TestCase
{
    public function testEveryFilterKindNormalizesAllowlistedState(): void
    {
        $definition = (new GridBuilder('records', 'Records'))
            ->column('name', 'Name', 'name')
            ->filter('term', 'Name contains', 'name')
            ->filter('minimum', 'Minimum', 'amount', 'number')
            ->filter('created_on', 'Created on', 'created_on', 'date')
            ->filter('active', 'Active', 'active', 'boolean')
            ->filter('status', 'Status', 'status', 'select', ['open' => 'Open', 'closed' => 'Closed'])
            ->filter('states', 'States', 'status', 'multi', ['open' => 'Open', 'closed' => 'Closed'])
            ->filter('amount_range', 'Amount', 'amount', 'range')
            ->filter('date_range', 'Date range', 'created_on', 'range', [], 'date')
            ->filter('deleted', 'Deleted', 'deleted_at', 'nullable')
            ->build();

        $state = $definition->stateFromQuery([
            'gtg_records_f_term' => '  synthetic  ',
            'gtg_records_f_minimum' => '12.50',
            'gtg_records_f_created_on' => '2026-02-28',
            'gtg_records_f_active' => '0',
            'gtg_records_f_status' => 'open',
            'gtg_records_f_states_open' => '1',
            'gtg_records_f_states_closed' => '0',
            'gtg_records_f_amount_range_from' => '10.25',
            'gtg_records_f_amount_range_to' => '20',
            'gtg_records_f_date_range_from' => '2026-02-01',
            'gtg_records_f_date_range_to' => '2026-02-28',
            'gtg_records_f_deleted' => 'null',
        ]);

        self::assertSame('synthetic', $state->filters['term']);
        self::assertSame('12.50', $state->filters['minimum']);
        self::assertSame('2026-02-28', $state->filters['created_on']);
        self::assertSame('0', $state->filters['active']);
        self::assertSame('open', $state->filters['status']);
        self::assertSame(['open'], $state->filters['states']);
        self::assertSame(['10.25', '20'], $state->filters['amount_range']);
        self::assertSame(['2026-02-01', '2026-02-28'], $state->filters['date_range']);
        self::assertSame('null', $state->filters['deleted']);

        foreach ([
            ['gtg_records_f_minimum' => '1e9'],
            ['gtg_records_f_created_on' => '2026-02-30'],
            ['gtg_records_f_status' => 'admin'],
            ['gtg_records_f_amount_range_from' => '21', 'gtg_records_f_amount_range_to' => '20'],
            ['gtg_records_f_date_range_from' => '2026-02-29'],
        ] as $invalidParameters) {
            self::assertTrue($this->rejectsInvalidState(static fn () => $definition->stateFromQuery($invalidParameters)));
        }
    }

    public function testArraySourceAppliesMultiSortNumericRangeAndThreeValuedBooleans(): void
    {
        $definition = (new GridBuilder('records', 'Records'))
            ->column('amount', 'Amount', 'amount', type: 'number', sortable: true)
            ->column('name', 'Name', 'name', sortable: true)
            ->filter('active', 'Active', 'active', 'boolean')
            ->filter('status', 'Status', 'status', 'multi', ['open' => 'Open', 'closed' => 'Closed'])
            ->filter('amount', 'Amount', 'amount', 'range')
            ->filter('exact_amount', 'Exact amount', 'amount', 'number')
            ->filter('created', 'Created', 'created_at', 'range', [], 'date')
            ->filter('deleted', 'Deleted', 'deleted_at', 'nullable')
            ->defaultSort([['amount', 'DESC'], ['name', 'ASC']])
            ->pageSizes([10], 10)
            ->build();
        $source = new ArrayDataSource([
            ['id' => 4, 'name' => 'Ava', 'amount' => '12.50', 'active' => false, 'status' => 'open', 'created_at' => new \DateTimeImmutable('2026-02-10T10:00:00+00:00'), 'deleted_at' => null],
            ['id' => 2, 'name' => 'Noah', 'amount' => 12.5, 'active' => 0, 'status' => 'open', 'created_at' => new \DateTimeImmutable('2026-02-11T10:00:00+00:00'), 'deleted_at' => null],
            ['id' => 3, 'name' => 'Mia', 'amount' => 20, 'active' => true, 'status' => 'open', 'created_at' => new \DateTimeImmutable('2026-02-12T10:00:00+00:00'), 'deleted_at' => null],
            ['id' => 1, 'name' => 'Theo', 'amount' => 15, 'active' => null, 'status' => 'closed', 'created_at' => new \DateTimeImmutable('2026-02-13T10:00:00+00:00'), 'deleted_at' => '2026-01-01'],
        ]);

        $result = (new DataGrid($definition, $source))->result([
            'gtg_records_f_active' => '0',
            'gtg_records_f_status_open' => '1',
            'gtg_records_f_amount_from' => '10',
            'gtg_records_f_amount_to' => '20',
            'gtg_records_f_exact_amount' => '12.50',
            'gtg_records_f_created_from' => '2026-02-01',
            'gtg_records_f_created_to' => '2026-02-28',
        ]);
        self::assertSame(2, $result->total);
        self::assertSame([4, 2], array_column($result->items, 'id'));

        $nullResult = (new DataGrid($definition, $source))->result(['gtg_records_f_deleted' => 'null']);
        self::assertSame([3, 4, 2], array_column($nullResult->items, 'id'));
        $numberResult = (new DataGrid($definition, $source))->result(['gtg_records_f_exact_amount' => '12.50']);
        self::assertSame([4, 2], array_column($numberResult->items, 'id'));
    }

    public function testDirectStateConstructionCannotBypassDefinitionAllowlist(): void
    {
        $definition = (new GridBuilder('records', 'Records'))
            ->column('name', 'Name', 'name', sortable: true)
            ->pageSizes([2], 2)
            ->build();

        self::assertTrue($this->rejectsInvalidState(static fn () => new GridState(page: 0)));
        self::assertTrue($this->rejectsInvalidState(static fn () => new GridQuery($definition, new GridState(sort: ['unknown' => 'ASC']))));
        self::assertTrue($this->rejectsInvalidState(static fn () => new GridQuery($definition, new GridState(visibleColumns: ['unknown']))));
    }

    public function testBulkPostPayloadHasAnExplicitBound(): void
    {
        $post = [];
        for ($index = 0; $index <= 1024; $index++) {
            $post['unrelated_' . $index] = '1';
        }
        $dispatcher = new ActionDispatcher();

        self::assertTrue($this->rejectsInvalidState(static fn () => $dispatcher->bulkIdsFromPost($post, 'records', new GridSelection(['1']))));
    }

    public function testResponsivePriorityPrimaryColumnAndBoundedPaginationRender(): void
    {
        $definition = (new GridBuilder('users', 'Users'))
            ->column('name', 'Name', 'name', sortable: true, responsivePriority: 1)
            ->column('role', 'Role', 'role', responsivePriority: 3)
            ->defaultSort([['name', 'ASC']])
            ->pageSizes([1], 1)
            ->build();
        $records = [];
        for ($id = 1; $id <= 50; $id++) {
            $records[] = ['id' => $id, 'name' => 'Synthetic ' . $id, 'role' => 'Member'];
        }
        $grid = new DataGrid($definition, new ArrayDataSource($records, 'id', 100), new HtmlGridRenderer());
        $html = (string) $grid->render([
            'gtg_users_page' => '25',
            'gtg_users_per_page' => '1',
            'gtg_users_visible_set' => '1',
            'gtg_users_v_role' => '1',
            'gtg_other_page' => '9',
        ], ['baseUrl' => '/users']);

        self::assertStringContainsString('Always shown: Name', $html);
        self::assertStringContainsString('data-priority="1"', $html);
        self::assertStringContainsString('data-priority="3"', $html);
        self::assertSame(1, substr_count($html, 'aria-sort='));
        self::assertSame(1, substr_count($html, 'name="gtg_users_visible_set"'));
        self::assertSame(1, substr_count($html, 'name="gtg_users_v_name"'));
        self::assertStringContainsString('aria-label="Previous page"', $html);
        self::assertStringContainsString('aria-label="Next page"', $html);
        self::assertStringContainsString('aria-label="Page 1"', $html);
        self::assertStringContainsString('aria-label="Page 50"', $html);
        self::assertLessThanOrEqual(8, substr_count($html, 'aria-label="Page '));
        self::assertStringContainsString('gtg_other_page=9', $html);

        $state = $definition->stateFromQuery([
            'gtg_users_visible_set' => '1',
            'gtg_users_v_role' => '0',
        ]);
        self::assertSame(['name'], $state->visibleColumns);
    }

    public function testCsvUsesGridFiltersSortAndExplicitRowCap(): void
    {
        $definition = (new GridBuilder('orders', 'Orders'))
            ->column('name', 'Name', 'name', sortable: true)
            ->filter('state', 'State', 'state', 'select', ['open' => 'Open', 'closed' => 'Closed'])
            ->searchable('name')
            ->pageSizes([1], 1)
            ->build();
        $source = new ArrayDataSource([
            ['id' => 1, 'name' => 'Zulu Synthetic', 'state' => 'open'],
            ['id' => 2, 'name' => 'Alpha Synthetic', 'state' => 'open'],
            ['id' => 3, 'name' => 'Beta Synthetic', 'state' => 'closed'],
        ]);
        $query = new GridQuery($definition, $definition->stateFromQuery([
            'gtg_orders_q' => 'Synthetic',
            'gtg_orders_f_state' => 'open',
            'gtg_orders_sort' => 'name:asc',
        ]));
        $authorizer = new \GouveaTech\DataGrid\CallbackGridExportAuthorizer(static fn (): bool => true);
        $csv = '';
        foreach ((new GridCsvExporter(1, 1))->stream($query, $source, $authorizer) as $chunk) {
            $csv .= $chunk;
        }

        $rows = array_map(
            static fn (string $line): array => str_getcsv($line, ',', '"', ''),
            array_values(array_filter(explode("\r\n", $csv), static fn (string $line): bool => $line !== '')),
        );
        self::assertSame([['Name'], ['Alpha Synthetic']], $rows);
    }

    public function testCustomPagedDataSourceIsCalledOncePerGridResult(): void
    {
        $source = new class implements DataSourceInterface {
            public int $calls = 0;

            public function fetch(GridQuery $query): GridResult
            {
                $this->calls++;
                return new GridResult([['id' => 1, 'name' => 'Custom source']], 1, $query->state->page, $query->state->perPage);
            }
        };
        $definition = (new GridBuilder('custom', 'Custom'))
            ->column('name', 'Name', 'name')
            ->build();
        $result = (new DataGrid($definition, $source))->result();

        self::assertSame(1, $source->calls);
        self::assertSame('Custom source', $result->items[0]['name']);
    }

    public function testOptionalUiLiveFrameUsesThePublishedFrameContract(): void
    {
        $definition = (new GridBuilder('live-users', 'Live users'))
            ->column('name', 'Name', 'name')
            ->build();
        $html = (string) (new DataGrid($definition, new ArrayDataSource([['id' => 1, 'name' => 'Synthetic']])))->render(
            [],
            ['uiLiveFrameId' => 'users-frame'],
        );

        self::assertStringContainsString('data-gt-frame', $html);
        self::assertStringContainsString('Synthetic', $html);
    }

    public function testOptionalAuthorizationAndSecurityAdaptersUsePublishedContracts(): void
    {
        $manager = new class implements AuthorizationManagerInterface {
            public function decide(AuthorizationRequest $request): AuthorizationDecision
            {
                return $this->allows($request) ? AuthorizationDecision::granted() : AuthorizationDecision::denied();
            }

            public function allows(AuthorizationRequest $request): bool
            {
                return $request->permission->value === 'records.archive' && $request->resource?->identifier === '42';
            }
        };
        $action = new GridAction('archive', 'Archive', '/records/archive', static fn () => null);
        $principal = new AuthorizationPrincipal('user', 'synthetic-user', 'session', 'v1');
        $authorizer = new AuthorizationRecordAuthorizer($manager, static function (GridAction $action, array $record) use ($principal): AuthorizationRequest {
            $recordId = $record['id'] ?? null;
            $resourceId = is_string($recordId) || is_int($recordId) ? (string) $recordId : 'missing';
            return new AuthorizationRequest(
                $principal,
                new PermissionName('records.' . $action->id),
                new AuthorizationContext(),
                new AuthorizationResource('record', $resourceId),
            );
        });
        self::assertTrue($authorizer->allows($action, ['id' => 42]));
        self::assertFalse($authorizer->allows($action, ['id' => 43]));

        $store = new class implements CsrfTokenStoreInterface {
            /** @var array<string, int> */
            private array $tokens = [];

            public function all(): array
            {
                return $this->tokens;
            }

            public function add(string $token, int $expiresAt, int $now, int $maximum): void
            {
                $this->tokens[$token] = $expiresAt;
            }

            public function clear(): void
            {
                $this->tokens = [];
            }
        };
        $protector = new CsrfProtector($store);
        $token = $protector->issueToken();
        $csrf = new SecurityCsrfVerifier($protector);
        self::assertTrue($csrf->verify($token));
        self::assertFalse($csrf->verify(['not' => 'a token']));
        $protector->invalidate();
        self::assertFalse($csrf->verify($token));
    }

    /** @param callable(): mixed $operation */
    private function rejectsInvalidState(callable $operation): bool
    {
        try {
            $operation();
        } catch (InvalidGridStateException) {
            return true;
        }
        return false;
    }
}
