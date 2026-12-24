<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use GouveaTech\DataGrid\ArrayDataSource;
use GouveaTech\DataGrid\DataGrid;
use GouveaTech\DataGrid\GridBuilder;

$tenant = ['id' => 'tenant-demo']; // Substitute the authenticated Multitenant context in the host application.
$allSyntheticRecords = [
    ['id' => 1, 'tenant_id' => 'tenant-demo', 'name' => 'Visible synthetic row'],
    ['id' => 2, 'tenant_id' => 'other-demo', 'name' => 'Must remain outside this grid'],
];
$tenantRecords = array_values(array_filter($allSyntheticRecords, static fn (array $row): bool => $row['tenant_id'] === $tenant['id']));
$definition = (new GridBuilder('tenant-customers', 'Tenant scoped synthetic rows'))->column('name', 'Name', 'name')->build();

echo (new DataGrid($definition, new ArrayDataSource($tenantRecords)))->render([], ['baseUrl' => '/tenant/customers']);
