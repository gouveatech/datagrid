<?php

declare(strict_types=1);

namespace GouveaTech\DataGrid\Tests\Support;

use GouveaTech\DataGrid\CallbackGridExportAuthorizer;
use GouveaTech\DataGrid\CallbackRecordAuthorizer;
use GouveaTech\DataGrid\CsrfVerifierInterface;
use GouveaTech\DataGrid\DataGrid;
use GouveaTech\DataGrid\DataLayerDataSource;
use GouveaTech\DataGrid\Exception\InvalidGridStateException;
use GouveaTech\DataGrid\GridBuilder;
use GouveaTech\DataGrid\GridCsvExporter;
use GouveaTech\DataGrid\GridQuery;
use GouveaTech\DataLayer\Connection;
use PHPUnit\Framework\Assert;

/**
 * Driver-independent adversarial checks of DataLayerDataSource against a real database. The same
 * assertions run on SQLite locally and on MySQL 8.4 and PostgreSQL 17 services in CI.
 */
final class DatabaseAudit
{
    private const TENANT_ROWS = 23;

    /** @return array<string, mixed> evidence for the mission report */
    public static function run(Connection $connection, string $driver): array
    {
        $table = 'gt_datagrid_audit_' . $driver . '_' . bin2hex(random_bytes(4));
        $connection->executeStatement('CREATE TABLE ' . $table . ' (id BIGINT PRIMARY KEY, tenant_id VARCHAR(40) NOT NULL, name VARCHAR(100) NULL, score INTEGER NULL, state VARCHAR(20) NOT NULL)');
        try {
            $expectedIds = [];
            for ($id = 1; $id <= self::TENANT_ROWS; $id++) {
                // Duplicate names, NULL names and NULL scores stress the identity tie-breaker.
                $name = match (true) {
                    $id % 7 === 0 => null,
                    $id === 5 => 'Conceição',
                    $id === 6 => '50% off_sale',
                    default => 'Name ' . ($id % 4),
                };
                $connection->executeStatement('INSERT INTO ' . $table . ' (id, tenant_id, name, score, state) VALUES (?, ?, ?, ?, ?)', [$id, 'tenant-a', $name, $id % 5 === 0 ? null : $id % 6, $id % 2 === 0 ? 'open' : 'closed']);
                $expectedIds[] = (string) $id;
            }
            for ($id = 101; $id <= 105; $id++) {
                $connection->executeStatement('INSERT INTO ' . $table . ' (id, tenant_id, name, score, state) VALUES (?, ?, ?, ?, ?)', [$id, 'tenant-b', 'Name 1 secret', 1, 'open']);
            }
            $factoryCalls = 0;
            $source = new DataLayerDataSource(static function () use ($connection, $table, &$factoryCalls) {
                $factoryCalls++;
                return $connection->table($table)->where('tenant_id', '=', 'tenant-a');
            }, 'id');
            $definition = (new GridBuilder('audit', 'Audit'))
                ->column('name', 'Name', 'name', sortable: true)
                ->column('score', 'Score', 'score', type: 'number', sortable: true)
                ->column('state', 'State', 'state', sortable: true)
                ->filter('state', 'State', 'state', 'select', ['open' => 'Open', 'closed' => 'Closed'])
                ->filter('score', 'Score', 'score', 'range')
                ->filter('named', 'Named', 'name', 'nullable')
                ->searchable('name')
                ->pageSizes([1, 4, 7], 7)
                ->action('open', 'Open', '/actions', static fn (array $record): mixed => $record['id'])
                ->build();
            $evidence = ['driver' => $driver];

            // Every page size and sort order covers each in-scope row exactly once, and repeats identically.
            foreach ([1, 4, 7] as $perPage) {
                foreach (['', 'name:asc', 'name:desc', 'score:desc,name:asc', 'state:asc,score:asc'] as $sort) {
                    $seen = [];
                    $page = 1;
                    do {
                        $result = $source->fetch(new GridQuery($definition, $definition->stateFromQuery(['gtg_audit_per_page' => (string) $perPage, 'gtg_audit_sort' => $sort, 'gtg_audit_page' => (string) $page])));
                        $again = $source->fetch(new GridQuery($definition, $definition->stateFromQuery(['gtg_audit_per_page' => (string) $perPage, 'gtg_audit_sort' => $sort, 'gtg_audit_page' => (string) $page])));
                        Assert::assertSame(array_map(static fn (array $row): string => $source->idOf($row), $result->items), array_map(static fn (array $row): string => $source->idOf($row), $again->items));
                        foreach ($result->items as $row) {
                            $seen[] = $source->idOf($row);
                        }
                        $page++;
                    } while ($result->hasNextPage());
                    Assert::assertSame(self::TENANT_ROWS, $result->total);
                    $sorted = $seen;
                    sort($sorted, SORT_NUMERIC);
                    Assert::assertSame($expectedIds, $sorted, $driver . ' pagination skipped or repeated rows for ' . $perPage . '/' . $sort);
                }
            }
            $evidence['deterministicPagination'] = '3 page sizes x 5 sort orders, 23 rows, no gaps or repeats';

            // One factory call (COUNT + one bounded SELECT inside paginate) per fetch, independent of the page size.
            $factoryCalls = 0;
            $source->fetch(new GridQuery($definition, $definition->stateFromQuery(['gtg_audit_per_page' => '7'])));
            Assert::assertSame(1, $factoryCalls);
            $factoryCalls = 0;
            Assert::assertCount(3, $source->findByIds(['1', '2', '3']));
            Assert::assertSame(1, $factoryCalls, 'Record lookup uses one IN query, not one query per id.');

            // Filters are bound parameters and keep the tenant scope.
            $range = $source->fetch(new GridQuery($definition, $definition->stateFromQuery(['gtg_audit_f_score_from' => '2', 'gtg_audit_f_score_to' => '4', 'gtg_audit_per_page' => '7'])));
            $expectedRange = count(array_filter(range(1, self::TENANT_ROWS), static fn (int $id): bool => $id % 5 !== 0 && $id % 6 >= 2 && $id % 6 <= 4));
            Assert::assertSame($expectedRange, $range->total);
            $nulls = $source->fetch(new GridQuery($definition, $definition->stateFromQuery(['gtg_audit_f_named' => 'null', 'gtg_audit_per_page' => '7'])));
            Assert::assertSame(3, $nulls->total);
            $hostile = $source->fetch(new GridQuery($definition, $definition->stateFromQuery(['gtg_audit_q' => "x'); DROP TABLE " . $table . '; --', 'gtg_audit_per_page' => '7'])));
            Assert::assertSame(0, $hostile->total);
            Assert::assertEquals(self::TENANT_ROWS + 5, $connection->scalar('SELECT COUNT(*) FROM ' . $table), 'The hostile search must not change the table.');
            $unicode = $source->fetch(new GridQuery($definition, $definition->stateFromQuery(['gtg_audit_q' => 'Conceição', 'gtg_audit_per_page' => '7'])));
            Assert::assertSame(1, $unicode->total);
            $beyond = $source->fetch(new GridQuery($definition, $definition->stateFromQuery(['gtg_audit_page' => '999', 'gtg_audit_per_page' => '7'])));
            Assert::assertSame([], $beyond->items);
            Assert::assertSame(self::TENANT_ROWS, $beyond->total);
            try {
                $definition->stateFromQuery(['gtg_audit_q' => "Name\0"]);
                Assert::fail('A NUL byte reached the ' . $driver . ' query.');
            } catch (InvalidGridStateException $exception) {
                Assert::assertNotSame('', $exception->getMessage());
            }

            // Documented limitation: DataLayer has no LIKE ESCAPE, so % and _ in a search act as wildcards.
            $wildcard = $source->fetch(new GridQuery($definition, $definition->stateFromQuery(['gtg_audit_q' => '%', 'gtg_audit_per_page' => '7'])));
            Assert::assertSame(self::TENANT_ROWS - 3, $wildcard->total);
            // Documented limitation: PostgreSQL LIKE is case-sensitive, SQLite and MySQL (default collation) are not.
            $lower = $source->fetch(new GridQuery($definition, $definition->stateFromQuery(['gtg_audit_q' => 'conceição', 'gtg_audit_per_page' => '7'])));
            $evidence['lowercaseSearchMatches'] = $lower->total;
            if ($driver === 'pgsql') {
                Assert::assertSame(0, $lower->total);
            }
            $evidence['wildcardSearch'] = '"%" matched ' . $wildcard->total . ' rows (every non-NULL name)';

            // Actions: the tenant scope of the lookup and the posted page decide what can be targeted.
            $grid = new DataGrid($definition, $source);
            $csrf = new class implements CsrfVerifierInterface {
                public function verify(mixed $candidate): bool
                {
                    return $candidate === 'synthetic-token';
                }
            };
            $post = ['csrf_token' => 'synthetic-token', 'gtg_audit_action' => 'open', 'gtg_audit_record_id' => '2', 'gtg_audit_per_page' => '7'];
            Assert::assertEquals(2, $grid->handleAction($post, 'POST', $csrf, new CallbackRecordAuthorizer(static fn (): bool => true))->value);
            Assert::assertSame([], $source->findByIds(['101']));
            try {
                $grid->handleAction(['gtg_audit_record_id' => '101'] + $post, 'POST', $csrf, new CallbackRecordAuthorizer(static fn (): bool => true));
                Assert::fail('A record of another tenant was accepted.');
            } catch (InvalidGridStateException $exception) {
                Assert::assertNotSame('', $exception->getMessage());
            }

            // CSV export pages through the scoped source and never reads other tenants.
            $csvRows = 0;
            foreach ((new GridCsvExporter(1000, 5))->stream(new GridQuery($definition, $definition->stateFromQuery(['gtg_audit_sort' => 'name:asc'])), $source, new CallbackGridExportAuthorizer(static fn (): bool => true)) as $row) {
                Assert::assertStringNotContainsString('secret', $row);
                $csvRows++;
            }
            Assert::assertSame(self::TENANT_ROWS + 1, $csvRows);
            $evidence['csvRows'] = $csvRows;

            return $evidence;
        } finally {
            $connection->executeStatement('DROP TABLE ' . $table);
        }
    }
}
