<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use GouveaTech\DataGrid\ArrayDataSource;
use GouveaTech\DataGrid\DataGrid;
use GouveaTech\DataGrid\GridBuilder;

$definition = (new GridBuilder('customers', 'Synthetic customers'))
    ->column('name', 'Name', 'name', sortable: true)
    ->column('status', 'Status', 'status', type: 'badge')
    ->filter('status', 'Status', 'status', 'select', ['active' => 'Active', 'paused' => 'Paused'])
    ->searchable('name', 'email')
    ->build();
$records = [
    ['id' => 1, 'name' => 'Ava Example', 'email' => 'ava@example.test', 'status' => 'active'],
    ['id' => 2, 'name' => 'Noah Example', 'email' => 'noah@example.test', 'status' => 'paused'],
];

echo (new DataGrid($definition, new ArrayDataSource($records)))->render([], ['baseUrl' => '/customers']);
