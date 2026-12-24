<?php

declare(strict_types=1);

namespace GouveaTech\DataGrid\Tests;

use GouveaTech\DataGrid\DataLayerDataSource;
use GouveaTech\DataGrid\CallbackGridExportAuthorizer;
use GouveaTech\DataGrid\GridCsvExporter;
use GouveaTech\DataGrid\GridBuilder;
use GouveaTech\DataGrid\GridQuery;
use GouveaTech\DataGrid\Tests\Support\DatabaseAudit;
use GouveaTech\DataLayer\Connection;
use GouveaTech\DataLayer\ConnectionConfig;
use PHPUnit\Framework\TestCase;

final class DataLayerIntegrationTest extends TestCase
{
    public function testDataLayerSearchFiltersPaginationAndTenantScopeUseTheServerQuery(): void
    {
        $connection = Connection::connect(ConnectionConfig::sqlite());
        $connection->executeStatement('CREATE TABLE orders (id INTEGER PRIMARY KEY, tenant_id TEXT NOT NULL, name TEXT NOT NULL, status TEXT NOT NULL)');
        foreach ([
            [1, 'tenant-a', 'Ava', 'open'],
            [2, 'tenant-a', 'Bea', 'paid'],
            [3, 'tenant-a', 'Avery', 'open'],
            [4, 'tenant-b', 'Ava secret', 'open'],
        ] as [$id, $tenant, $name, $status]) {
            $connection->executeStatement('INSERT INTO orders (id, tenant_id, name, status) VALUES (?, ?, ?, ?)', [$id, $tenant, $name, $status]);
        }
        $source = new DataLayerDataSource(
            static fn () => $connection->table('orders')->where('tenant_id', '=', 'tenant-a'),
            'id',
        );
        $definition = (new GridBuilder('orders', 'Orders'))
            ->column('name', 'Name', 'name', sortable: true)
            ->column('status', 'Status', 'status')
            ->filter('status', 'Status', 'status', 'select', ['open' => 'Open', 'paid' => 'Paid'])
            ->searchable('name')
            ->pageSizes([1, 2], 1)
            ->build();
        $state = $definition->stateFromQuery([
            'gtg_orders_q' => 'A', 'gtg_orders_f_status' => 'open', 'gtg_orders_sort' => 'name:asc', 'gtg_orders_per_page' => '1',
        ]);
        $first = $source->fetch(new GridQuery($definition, $state));
        self::assertSame(2, $first->total);
        self::assertCount(1, $first->items);
        self::assertSame('Ava', $first->items[0]['name']);
        self::assertTrue($first->hasNextPage());
        self::assertCount(1, $source->findByIds(['1']));
        self::assertCount(0, $source->findByIds(['4']));

        $csv = '';
        foreach ((new GridCsvExporter(10, 1))->stream(
            new GridQuery($definition, $state),
            $source,
            new CallbackGridExportAuthorizer(static fn (): bool => true),
        ) as $chunk) {
            $csv .= $chunk;
        }
        self::assertStringContainsString('Ava', $csv);
        self::assertStringContainsString('Avery', $csv);
        self::assertStringNotContainsString('Ava secret', $csv);
    }

    public function testSqliteAdversarialPaginationScopeAndActions(): void
    {
        $evidence = DatabaseAudit::run(Connection::connect(ConnectionConfig::sqlite()), 'sqlite');
        self::assertSame(1, $evidence['lowercaseSearchMatches']);
    }
}
