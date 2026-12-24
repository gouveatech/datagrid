<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use GouveaTech\DataGrid\DataGrid;
use GouveaTech\DataGrid\DataLayerDataSource;
use GouveaTech\DataGrid\GridBuilder;
use GouveaTech\DataLayer\Connection;
use GouveaTech\DataLayer\ConnectionConfig;

$connection = Connection::connect(ConnectionConfig::sqlite());
$connection->executeStatement('CREATE TABLE customers (id INTEGER PRIMARY KEY, tenant_id TEXT, name TEXT, email TEXT, status TEXT)');
$connection->executeStatement('INSERT INTO customers VALUES (?, ?, ?, ?, ?)', [1, 'tenant-demo', 'Ava Example', 'ava@example.test', 'active']);
$tenantId = 'tenant-demo';
$source = new DataLayerDataSource(static fn () => $connection->table('customers')->where('tenant_id', '=', $tenantId), 'id');
$definition = (new GridBuilder('customers', 'Synthetic tenant customers'))
    ->column('name', 'Name', 'name', sortable: true)
    ->column('status', 'Status', 'status', type: 'badge')
    ->filter('status', 'Status', 'status', 'select', ['active' => 'Active', 'paused' => 'Paused'])
    ->searchable('name', 'email')
    ->build();

echo (new DataGrid($definition, $source))->render([], ['baseUrl' => '/customers']);
