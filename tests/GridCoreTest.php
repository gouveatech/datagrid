<?php

declare(strict_types=1);

namespace GouveaTech\DataGrid\Tests;

use GouveaTech\DataGrid\ActionDispatcher;
use GouveaTech\DataGrid\ArrayDataSource;
use GouveaTech\DataGrid\CallbackGridExportAuthorizer;
use GouveaTech\DataGrid\CallbackRecordAuthorizer;
use GouveaTech\DataGrid\CsrfVerifierInterface;
use GouveaTech\DataGrid\DataGrid;
use GouveaTech\DataGrid\GridAction;
use GouveaTech\DataGrid\GridBuilder;
use GouveaTech\DataGrid\GridCsvExporter;
use GouveaTech\DataGrid\GridExportAuthorizerInterface;
use GouveaTech\DataGrid\GridQuery;
use GouveaTech\DataGrid\GridSelection;
use GouveaTech\DataGrid\HtmlGridRenderer;
use GouveaTech\DataGrid\Exception\GridExportDeniedException;
use GouveaTech\DataGrid\Exception\InvalidGridStateException;
use GouveaTech\Ui\Html\TrustedHtml;
use PHPUnit\Framework\TestCase;

final class GridCoreTest extends TestCase
{
    public function testStateIsNamespacedAndValidatesSortFiltersAndPageSizes(): void
    {
        $definition = (new GridBuilder('orders', 'Orders'))
            ->column('name', 'Name', 'name', sortable: true)
            ->column('status', 'Status', 'status')
            ->filter('status', 'Status', 'status', 'select', ['open' => 'Open', 'paid' => 'Paid'])
            ->searchable('name')
            ->build();
        $state = $definition->stateFromQuery([
            'gtg_orders_page' => '2', 'gtg_orders_per_page' => '10', 'gtg_orders_q' => 'Ava',
            'gtg_orders_sort' => 'name:desc', 'gtg_orders_f_status' => 'open', 'gtg_other_page' => '9',
        ]);
        self::assertSame(2, $state->page);
        self::assertSame('Ava', $state->search);
        self::assertSame(['name' => 'DESC'], $state->sort);
        self::assertSame(['status' => 'open'], $state->filters);
        self::assertSame('1', $definition->stateFromQuery(['gtg_other_page' => '9'])->toQueryParameters($definition)['gtg_orders_page']);
    }

    public function testStateRejectsHostileAndUnknownSortInput(): void
    {
        $definition = (new GridBuilder('orders', 'Orders'))->column('name', 'Name', 'name', sortable: true)->build();
        $this->assertStateRejected($definition, ['gtg_orders_sort' => 'name;DROP TABLE orders']);
        $this->assertStateRejected($definition, ['gtg_orders_per_page' => ['500']]);
    }

    public function testArraySourceSearchFilterStableSortAndServerPageBounds(): void
    {
        $definition = (new GridBuilder('orders', 'Orders'))
            ->column('name', 'Name', 'name', sortable: true)
            ->column('status', 'Status', 'status')
            ->filter('status', 'Status', 'status', 'select', ['open' => 'Open', 'paid' => 'Paid'])
            ->searchable('name')
            ->pageSizes([1, 2], 1)
            ->build();
        $source = new ArrayDataSource([
            ['id' => 3, 'name' => 'Ava', 'status' => 'open'],
            ['id' => 2, 'name' => 'Avery', 'status' => 'open'],
            ['id' => 1, 'name' => 'Bea', 'status' => 'paid'],
        ]);
        $result = (new DataGrid($definition, $source))->result([
            'gtg_orders_q' => 'Av', 'gtg_orders_f_status' => 'open', 'gtg_orders_sort' => 'name:asc',
        ]);
        self::assertSame(2, $result->total);
        self::assertSame('Ava', $result->items[0]['name']);
        self::assertTrue($result->hasNextPage());
        self::assertSame(1, $result->page);
    }

    public function testRendererEscapesTextPreservesOtherGridStateAndHasNativeForms(): void
    {
        $definition = (new GridBuilder('orders', 'Orders'))
            ->column('name', 'Name', 'name', sortable: true)
            ->searchable('name')
            ->build();
        $html = (string) (new DataGrid($definition, new ArrayDataSource([['id' => 1, 'name' => '<img src=x onerror=alert(1)>']]), new HtmlGridRenderer()))
            ->render(['gtg_other_page' => '3']);
        self::assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $html);
        self::assertStringNotContainsString('<img src=x', $html);
        self::assertStringContainsString('method="get"', $html);
        self::assertStringContainsString('gtg_other_page=3', $html);
        self::assertStringContainsString('scope="col"', $html);
        self::assertStringNotContainsString('role="grid"', $html);
    }

    public function testActionDispatcherRechecksPostCsrfCurrentPageExistenceAndAuthorization(): void
    {
        $source = new ArrayDataSource([['id' => 1, 'name' => 'Ava'], ['id' => 2, 'name' => 'Bea']]);
        $result = $source->fetch(new GridQuery((new GridBuilder('people', 'People'))->column('name', 'Name', 'name')->build(), new \GouveaTech\DataGrid\GridState()));
        $selection = GridSelection::fromResult($result, $source);
        $invocations = 0;
        $action = new GridAction('archive', 'Archive', '/actions/archive', static function (array $record) use (&$invocations): int {
            $invocations++;
            return is_int($record['id'] ?? null) ? $record['id'] : 0;
        }, destructive: true);
        $dispatcher = new ActionDispatcher();
        $csrf = new class implements CsrfVerifierInterface {
            public function verify(mixed $candidate): bool { return $candidate === 'valid-token'; }
        };
        $authorizer = new CallbackRecordAuthorizer(static fn (GridAction $action, array $record): bool => $record['id'] === 1);
        $outcome = $dispatcher->dispatch($action, 'POST', 'valid-token', ['1'], true, $selection, $source, $csrf, $authorizer);
        self::assertSame(1, $outcome->value);
        self::assertSame(1, $invocations);

        foreach ([
            ['GET', 'valid-token', ['1'], true],
            ['POST', 'bad-token', ['1'], true],
            ['POST', 'valid-token', ['1'], false],
            ['POST', 'valid-token', ['999'], true],
            ['POST', 'valid-token', ['2'], true],
        ] as [$method, $token, $ids, $confirmed]) {
            try {
                $dispatcher->dispatch($action, $method, $token, $ids, $confirmed, $selection, $source, $csrf, $authorizer);
                self::fail('Expected action request to be rejected.');
            } catch (InvalidGridStateException) {
            }
        }
    }

    public function testBulkSelectionCanOnlyReferToTheRenderedPage(): void
    {
        $source = new ArrayDataSource([['id' => 3], ['id' => 4]]);
        $selection = new GridSelection(['3', '4']);
        $dispatcher = new ActionDispatcher();
        self::assertSame(['4'], $dispatcher->bulkIdsFromPost([
            'gtg_orders_select_1' => '1', 'gtg_orders_selected_id_1' => '4',
        ], 'orders', $selection));
        $this->expectException(InvalidGridStateException::class);
        $dispatcher->bulkIdsFromPost(['gtg_orders_select_9' => '1'], 'orders', $selection);
    }

    public function testCsvStreamsAndNeutralizesFormulaCells(): void
    {
        $definition = (new GridBuilder('people', 'People'))
            ->column('name', 'Name', 'name')
            ->column('secret', 'Secret', 'secret', sensitive: true)
            ->build();
        $source = new ArrayDataSource([
            ['id' => 1, 'name' => "\t=1+1", 'secret' => 'not-exported'],
            ['id' => 2, 'name' => 'Safe', 'secret' => 'also hidden'],
        ]);
        $query = new GridQuery($definition, new \GouveaTech\DataGrid\GridState());
        $authorizer = new CallbackGridExportAuthorizer(static fn (): bool => true);
        $csv = '';
        foreach ((new GridCsvExporter(1, 1))->stream($query, $source, $authorizer) as $chunk) {
            $csv .= $chunk;
        }
        self::assertStringContainsString("Name\r\n", $csv);
        $rows = array_map(static fn (string $line): array => str_getcsv($line, ',', '"', ''), array_values(array_filter(explode("\r\n", $csv), static fn (string $line): bool => $line !== '')));
        self::assertSame("'\t=1+1", $rows[1][0]);
        self::assertStringNotContainsString('Secret', $csv);
        self::assertStringNotContainsString('not-exported', $csv);
        self::assertSame(2, substr_count($csv, "\r\n"));
    }

    public function testCsvFailsClosedWhenCellAuthorizationIsDenied(): void
    {
        $definition = (new GridBuilder('people', 'People'))->column('name', 'Name', 'name')->build();
        $source = new ArrayDataSource([['id' => 1, 'name' => 'Ava']]);
        $denied = new CallbackGridExportAuthorizer(static fn (): bool => false);
        $stream = (new GridCsvExporter())->stream(new GridQuery($definition, new \GouveaTech\DataGrid\GridState()), $source, $denied);
        $iterator = (static function () use ($stream): \Generator { yield from $stream; })();
        $iterator->rewind();
        self::assertSame("Name\r\n", $iterator->current());
        $this->expectException(GridExportDeniedException::class);
        $iterator->next();
    }

    /** @param array<mixed> $parameters */
    private function assertStateRejected(\GouveaTech\DataGrid\GridDefinition $definition, array $parameters): void
    {
        $rejected = false;
        try {
            $definition->stateFromQuery($parameters);
        } catch (InvalidGridStateException) {
            $rejected = true;
        }
        self::assertTrue($rejected);
    }
}
