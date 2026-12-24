<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use GouveaTech\DataGrid\ArrayDataSource;
use GouveaTech\DataGrid\DataGrid;
use GouveaTech\DataGrid\GridBuilder;

$definition = (new GridBuilder('invoices', 'Synthetic invoices'))
    ->column('number', 'Number', 'number', sortable: true)
    ->column('amount', 'Amount', 'amount', type: 'currency', alignment: 'end')
    ->column('issued', 'Issued', 'issued_at', type: 'date', sortable: true)
    ->filter('state', 'State', 'state', 'multi', ['draft' => 'Draft', 'sent' => 'Sent', 'paid' => 'Paid'])
    ->filter('amount', 'Amount range', 'amount', 'range')
    ->searchable('number', 'customer')
    ->pageSizes([10, 25, 50], 10)
    ->defaultSort([['issued', 'DESC']])
    ->build();
$records = [
    ['id' => 1, 'number' => 'INV-1001', 'amount' => '120.00', 'issued_at' => '2026-12-01', 'state' => 'sent', 'customer' => 'Ava Example'],
    ['id' => 2, 'number' => 'INV-1002', 'amount' => '80.00', 'issued_at' => '2026-12-02', 'state' => 'paid', 'customer' => 'Noah Example'],
];

echo (new DataGrid($definition, new ArrayDataSource($records)))->render($_GET, ['baseUrl' => '/invoices']);
