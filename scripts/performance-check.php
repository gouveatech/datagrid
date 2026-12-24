<?php

declare(strict_types=1);

use GouveaTech\DataGrid\DataGrid;
use GouveaTech\DataGrid\DataLayerDataSource;
use GouveaTech\DataGrid\DataSourceInterface;
use GouveaTech\DataGrid\GridBuilder;
use GouveaTech\DataGrid\GridQuery;
use GouveaTech\DataGrid\GridResult;
use GouveaTech\DataLayer\Connection;
use GouveaTech\DataLayer\ConnectionConfig;

require dirname(__DIR__) . '/vendor/autoload.php';

$recordCount = 20_000;
$connection = Connection::connect(ConnectionConfig::sqlite());
$connection->executeStatement('CREATE TABLE synthetic_orders (id INTEGER PRIMARY KEY, tenant_id TEXT NOT NULL, name TEXT NOT NULL, active INTEGER NOT NULL, amount INTEGER NOT NULL)');
$connection->executeStatement(
    "WITH RECURSIVE rows(id) AS (SELECT 1 UNION ALL SELECT id + 1 FROM rows WHERE id < {$recordCount}) "
    . "INSERT INTO synthetic_orders (id, tenant_id, name, active, amount) "
    . "SELECT id, CASE WHEN id % 2 = 0 THEN 'tenant-a' ELSE 'tenant-b' END, printf('Synthetic-%05d', id), "
    . 'CASE WHEN id % 4 = 0 THEN 1 ELSE 0 END, id % 1000 FROM rows',
);

$definition = (new GridBuilder('scale', 'Synthetic scale check'))
    ->column('name', 'Name', 'name', sortable: true)
    ->column('amount', 'Amount', 'amount', type: 'number', sortable: true)
    ->filter('active', 'Active', 'active', 'boolean')
    ->filter('amount', 'Amount', 'amount', 'range')
    ->searchable('name')
    ->defaultSort([['amount', 'DESC'], ['name', 'ASC']])
    ->pageSizes([25, 50], 25)
    ->build();
$source = new class (new DataLayerDataSource(
    static fn () => $connection->table('synthetic_orders')->where('tenant_id', '=', 'tenant-a'),
    'id',
)) implements DataSourceInterface {
    public int $fetches = 0;

    public function __construct(private readonly DataLayerDataSource $inner)
    {
    }

    public function fetch(GridQuery $query): GridResult
    {
        $this->fetches++;
        return $this->inner->fetch($query);
    }
};
$parameters = [
    'gtg_scale_per_page' => '25',
    'gtg_scale_f_active' => '1',
    'gtg_scale_f_amount_from' => '100',
    'gtg_scale_f_amount_to' => '900',
    'gtg_scale_q' => 'Synthetic',
];
$startedAt = hrtime(true);
$html = (string) (new DataGrid($definition, $source))->render($parameters);
$elapsedMilliseconds = (hrtime(true) - $startedAt) / 1_000_000;
if (preg_match('/<tbody>(.*?)<\/tbody>/s', $html, $body) !== 1) {
    throw new RuntimeException('The synthetic scale check did not render a table body.');
}
$renderedRows = substr_count($body[1], '<tr>');
if ($source->fetches !== 1 || $renderedRows !== 25 || !str_contains($html, 'page 1 of')) {
    throw new RuntimeException('The synthetic scale check did not preserve one bounded server page.');
}
if (!preg_match('/>([0-9]+) records; page 1 of ([0-9]+)\.<\/p>/', $html, $summary)) {
    throw new RuntimeException('The synthetic scale check did not expose its filtered total.');
}

printf(
    "Synthetic rows: %d; filtered total: %s; rendered page rows: %d; DataSource fetches: %d; elapsed: %.2f ms; peak memory: %d bytes\n",
    $recordCount,
    $summary[1],
    $renderedRows,
    $source->fetches,
    $elapsedMilliseconds,
    memory_get_peak_usage(true),
);
