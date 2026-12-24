<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use GouveaTech\DataGrid\ArrayDataSource;
use GouveaTech\DataGrid\DataGrid;
use GouveaTech\DataGrid\GridBuilder;

$definition = (new GridBuilder('live-customers', 'Synthetic live customers'))
    ->column('name', 'Name', 'name', sortable: true)
    ->searchable('name')
    ->build();
$grid = new DataGrid($definition, new ArrayDataSource([['id' => 1, 'name' => 'Ava Example']]));
$options = ['baseUrl' => '/customers'];
if (class_exists(\GouveaTech\UiLive\Frame\Frames::class)) {
    $options['uiLiveFrameId'] = 'customer-grid';
}
echo $grid->render($_GET, $options);
