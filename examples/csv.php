<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use GouveaTech\DataGrid\ArrayDataSource;
use GouveaTech\DataGrid\CallbackGridExportAuthorizer;
use GouveaTech\DataGrid\GridBuilder;
use GouveaTech\DataGrid\GridCsvExporter;
use GouveaTech\DataGrid\GridQuery;

$definition = (new GridBuilder('invoices', 'Synthetic invoice export'))
    ->column('number', 'Invoice', 'number')
    ->column('amount', 'Amount', 'amount', type: 'currency')
    ->column('secret', 'Internal note', 'internal_note', sensitive: true)
    ->build();
$source = new ArrayDataSource([['id' => 1, 'number' => 'INV-1001', 'amount' => '120.00', 'internal_note' => 'not exported']]);
$query = new GridQuery($definition, $definition->stateFromQuery([]));
$policy = new CallbackGridExportAuthorizer(static fn (): bool => true); // Replace with the current user's export policy.
foreach ((new GridCsvExporter())->stream($query, $source, $policy) as $csvChunk) {
    echo $csvChunk;
}
