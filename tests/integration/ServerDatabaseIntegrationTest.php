<?php

declare(strict_types=1);

namespace GouveaTech\DataGrid\Tests\Integration;

use GouveaTech\DataGrid\DataLayerDataSource;
use GouveaTech\DataGrid\GridBuilder;
use GouveaTech\DataGrid\GridQuery;
use GouveaTech\DataGrid\Tests\Support\DatabaseAudit;
use GouveaTech\DataLayer\Connection;
use GouveaTech\DataLayer\ConnectionConfig;
use PHPUnit\Framework\TestCase;

final class ServerDatabaseIntegrationTest extends TestCase
{
    public function testMysql84PaginationFilterAndTenantScope(): void
    {
        $connection = Connection::connect(ConnectionConfig::mysql(
            getenv('GT_TEST_MYSQL_HOST') ?: '127.0.0.1',
            getenv('GT_TEST_MYSQL_DATABASE') ?: 'datagrid',
            getenv('GT_TEST_MYSQL_USER') ?: 'root',
            getenv('GT_TEST_MYSQL_PASSWORD') ?: 'datagrid-test',
        ));
        $this->assertScopedPage($connection, 'mysql');
        $evidence = DatabaseAudit::run($connection, 'mysql');
        self::assertSame(1, $evidence['lowercaseSearchMatches']);
    }

    public function testPostgresql17PaginationFilterAndTenantScope(): void
    {
        $connection = Connection::connect(ConnectionConfig::pgsql(
            getenv('GT_TEST_PGSQL_HOST') ?: '127.0.0.1',
            getenv('GT_TEST_PGSQL_DATABASE') ?: 'datagrid',
            getenv('GT_TEST_PGSQL_USER') ?: 'datagrid',
            getenv('GT_TEST_PGSQL_PASSWORD') ?: 'datagrid-test',
        ));
        $this->assertScopedPage($connection, 'pgsql');
        $evidence = DatabaseAudit::run($connection, 'pgsql');
        self::assertSame(0, $evidence['lowercaseSearchMatches']);
        // PostgreSQL rejects NUL in text; the grid refuses it before any query is built.
        $this->expectException(\GouveaTech\DataGrid\Exception\InvalidGridStateException::class);
        (new GridBuilder('nul', 'NUL'))->column('name', 'Name', 'name')->searchable('name')->build()->stateFromQuery(['gtg_nul_q' => "a\0"]);
    }

    private function assertScopedPage(Connection $connection, string $driver): void
    {
        $table = 'gt_datagrid_' . $driver . '_' . bin2hex(random_bytes(4));
        $connection->executeStatement('CREATE TABLE ' . $table . ' (id BIGINT PRIMARY KEY, tenant_id VARCHAR(40) NOT NULL, name VARCHAR(100) NOT NULL, state VARCHAR(20) NOT NULL)');
        try {
            $connection->executeStatement('INSERT INTO ' . $table . ' (id, tenant_id, name, state) VALUES (?, ?, ?, ?)', [1, 'tenant-a', 'Ava', 'open']);
            $connection->executeStatement('INSERT INTO ' . $table . ' (id, tenant_id, name, state) VALUES (?, ?, ?, ?)', [2, 'tenant-a', 'Ada', 'open']);
            $connection->executeStatement('INSERT INTO ' . $table . ' (id, tenant_id, name, state) VALUES (?, ?, ?, ?)', [3, 'tenant-a', 'Bea', 'closed']);
            $connection->executeStatement('INSERT INTO ' . $table . ' (id, tenant_id, name, state) VALUES (?, ?, ?, ?)', [4, 'tenant-b', 'Tenant secret', 'open']);
            $source = new DataLayerDataSource(static fn () => $connection->table($table)->where('tenant_id', '=', 'tenant-a'), 'id');
            $definition = (new GridBuilder('records', 'Synthetic records'))
                ->column('name', 'Name', 'name', sortable: true)
                ->filter('state', 'State', 'state', 'select', ['open' => 'Open', 'closed' => 'Closed'])
                ->searchable('name')
                ->pageSizes([1], 1)
                ->build();
            $state = $definition->stateFromQuery(['gtg_records_f_state' => 'open', 'gtg_records_q' => 'A', 'gtg_records_sort' => 'name:asc', 'gtg_records_per_page' => '1']);
            $result = $source->fetch(new GridQuery($definition, $state));
            self::assertSame(2, $result->total);
            self::assertCount(1, $result->items);
            self::assertSame('Ada', $result->items[0]['name']);
            self::assertTrue($result->hasNextPage());
            self::assertCount(0, $source->findByIds(['4']));
        } finally {
            $connection->executeStatement('DROP TABLE ' . $table);
        }
    }
}
