<?php

declare(strict_types=1);

use GouveaTech\DataGrid\CallbackGridExportAuthorizer;
use GouveaTech\DataGrid\DataGrid;
use GouveaTech\DataGrid\DataLayerDataSource;
use GouveaTech\DataGrid\DataSourceInterface;
use GouveaTech\DataGrid\GridBuilder;
use GouveaTech\DataGrid\GridCsvExporter;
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

// Adversarial bounds (P2 audit). Synthetic SQLite timings are evidence of bounded growth, not production benchmarks.
$measure = static function (callable $operation): array {
    gc_collect_cycles();
    $memoryBefore = memory_get_usage();
    $startedAt = hrtime(true);
    $value = $operation();
    return [$value, (hrtime(true) - $startedAt) / 1_000_000, memory_get_usage() - $memoryBefore];
};
$wide = (new GridBuilder('wide', 'Synthetic wide grid'))
    ->column('name', 'Name', 'name', sortable: true)
    ->column('amount', 'Amount', 'amount', type: 'number', sortable: true)
    ->column('active', 'Active', 'active', type: 'boolean')
    ->searchable('name')
    ->pageSizes([100, 500], 100)
    ->action('open', 'Open', '/actions', static fn (array $record): mixed => $record['id'])
    ->action('archive', 'Archive', '/actions', static fn (array $record): mixed => $record['id'], destructive: true)
    ->build();
$scoped = new DataLayerDataSource(static fn () => $connection->table('synthetic_orders')->where('tenant_id', '=', 'tenant-a'), 'id');
[$deepHtml, $deepMs] = $measure(static fn (): string => (string) (new DataGrid($wide, $scoped))->render(['gtg_wide_page' => '50', 'gtg_wide_per_page' => '100', 'gtg_wide_sort' => 'amount:desc', 'gtg_wide_q' => 'Synthetic'], ['csrfToken' => 'synthetic-token']));
$pageLinks = preg_match('/<nav.*<\/nav>/s', $deepHtml, $nav) === 1 ? substr_count($nav[0], '<a ') : 0;
if ($pageLinks > 9 || substr_count($deepHtml, 'class="gt-datagrid__row-action"') !== 200) {
    throw new RuntimeException('Pagination links or row-action forms are not bounded by the page.');
}
$noActions = (new GridBuilder('plain', 'Synthetic plain grid'))->column('name', 'Name', 'name', sortable: true)->column('amount', 'Amount', 'amount', sortable: true)->pageSizes([500], 500)->build();
[$bigHtml, $bigMs] = $measure(static fn (): string => (string) (new DataGrid($noActions, $scoped))->render(['gtg_plain_page' => '20']));
$likeAttack = str_repeat('%_', 100);
[$likePage, $likeMs] = $measure(static fn (): GridResult => $scoped->fetch(new GridQuery($wide, $wide->stateFromQuery(['gtg_wide_q' => $likeAttack]))));
if ($likeMs > 5_000) {
    throw new RuntimeException('A 200-byte LIKE wildcard search exceeded the synthetic bound.');
}
$manyFilters = new GridBuilder('filters', 'Synthetic filter limit');
$manyFilters->column('name', 'Name', 'name');
$filterParameters = [];
for ($i = 0; $i < 50; $i++) {
    $manyFilters->filter('f' . $i, 'Filter ' . $i, 'amount', 'range');
    $filterParameters['gtg_filters_f_f' . $i . '_from'] = (string) $i;
    $filterParameters['gtg_filters_f_f' . $i . '_to'] = '999';
}
$filtersDefinition = $manyFilters->build();
[$filteredPage, $filtersMs] = $measure(static fn (): GridResult => $scoped->fetch(new GridQuery($filtersDefinition, $filtersDefinition->stateFromQuery($filterParameters))));
$csvFetches = 0;
$countingScoped = new class ($scoped, $csvFetches) implements DataSourceInterface {
    public function __construct(private readonly DataSourceInterface $inner, private int &$fetches)
    {
    }

    public function fetch(GridQuery $query): GridResult
    {
        $this->fetches++;
        return $this->inner->fetch($query);
    }
};
[$csvStats, $csvMs, $csvMemory] = $measure(static function () use ($wide, $countingScoped): array {
    $rows = 0;
    $bytes = 0;
    $peakChunk = 0;
    foreach ((new GridCsvExporter(10_000, 500))->stream(new GridQuery($wide, $wide->stateFromQuery([])), $countingScoped, new CallbackGridExportAuthorizer(static fn (): bool => true)) as $chunk) {
        $rows++;
        $bytes += strlen($chunk);
        $peakChunk = max($peakChunk, strlen($chunk));
    }
    return ['rows' => $rows, 'bytes' => $bytes, 'largestChunk' => $peakChunk];
});
if ($csvStats['rows'] !== 10_001 || $csvFetches !== 20 || $csvMemory > 8 * 1024 * 1024) {
    throw new RuntimeException('CSV export is not incremental and bounded: ' . json_encode([$csvStats, $csvFetches, $csvMemory]));
}
$gridCount = 10;
[$multiHtml, $multiMs] = $measure(static function () use ($gridCount, $connection): string {
    $html = '';
    for ($i = 0; $i < $gridCount; $i++) {
        $definition = (new GridBuilder('grid-' . $i, 'Synthetic grid ' . $i))->column('name', 'Name', 'name', sortable: true)->pageSizes([25], 25)->build();
        $html .= (new DataGrid($definition, new DataLayerDataSource(static fn () => $connection->table('synthetic_orders')->where('tenant_id', '=', 'tenant-a'), 'id')))->render(['grid-0-ignored' => 'x', 'gtg_grid-3_page' => '4']);
    }
    return $html;
});
preg_match_all('/\sid="([^"]+)"/', $multiHtml, $multiIds);
if (count($multiIds[1]) !== count(array_unique($multiIds[1])) || !str_contains($multiHtml, 'page 4 of')) {
    throw new RuntimeException('Several grids on one page share ids or state.');
}
printf("Deep page 50 x 100 rows with 2 actions: %.2f ms, %d HTML bytes, %d pagination links\n", $deepMs, strlen($deepHtml), $pageLinks);
printf("Largest page (500 rows, no actions): %.2f ms, %d HTML bytes\n", $bigMs, strlen($bigHtml));
printf("200-byte LIKE wildcard search over %d rows: %.2f ms, %d matches\n", $recordCount, $likeMs, $likePage->total);
printf("50 range filters (definition maximum): %.2f ms, %d matches\n", $filtersMs, $filteredPage->total);
printf("CSV 10,000 rows in 500-row pages: %.2f ms, %d source fetches, %d bytes streamed, largest chunk %d bytes, retained memory %d bytes\n", $csvMs, $csvFetches, $csvStats['bytes'], $csvStats['largestChunk'], $csvMemory);
printf("%d grids on one page: %.2f ms, %d unique ids\n", $gridCount, $multiMs, count($multiIds[1]));
printf("Peak memory for the whole check: %d bytes\n", memory_get_peak_usage(true));
