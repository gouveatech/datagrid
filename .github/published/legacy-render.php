<?php

declare(strict_types=1);

// Renders grids with the 0.1.0 public API only (no locale), so the output of 0.1.0 and 0.1.1 can be compared.
require getcwd() . '/vendor/autoload.php';

use GouveaTech\DataGrid\ArrayDataSource;
use GouveaTech\DataGrid\CallbackGridExportAuthorizer;
use GouveaTech\DataGrid\DataGrid;
use GouveaTech\DataGrid\DefaultCellFormatter;
use GouveaTech\DataGrid\GridAction;
use GouveaTech\DataGrid\GridBuilder;
use GouveaTech\DataGrid\GridColumn;
use GouveaTech\DataGrid\GridCsvExporter;
use GouveaTech\DataGrid\GridDefinition;
use GouveaTech\DataGrid\GridFilter;
use GouveaTech\DataGrid\GridQuery;
use GouveaTech\DataGrid\HtmlGridRenderer;

$rows = array_map(static fn (int $i): array => ['id' => $i, 'name' => 'N<' . $i . '>', 'ok' => $i % 2 === 0, 'flag' => (bool) ($i % 3), 'note' => $i % 4 ? null : 'x', 'state' => 'open', 'n' => $i, 'when' => new DateTimeImmutable('2026-01-0' . (1 + $i % 9))], range(1, 57));
$definition = (new GridBuilder('legacy', 'Legacy'))
    ->column('name', 'Name', 'name', sortable: true)->column('ok', 'OK', 'ok', type: 'boolean')->column('flag', 'Flag', 'flag')->column('when', 'When', 'when', type: 'date')
    ->filter('ok', 'OK', 'ok', 'boolean')->filter('note', 'Note', 'note', 'nullable')->filter('state', 'State', 'state', 'select', ['open' => 'Open'])->filter('n', 'N', 'n', 'range')
    ->action('del', 'Delete', '/a', static fn (array $r): string => 'd', destructive: true)
    ->action('arc', 'Archive', '/a', static fn (array $r): string => 'a', destructive: true, confirmationLabel: 'Confirm archive')
    ->action('bulk', 'Bulk', '/a', static fn (array $r): string => 'b', bulk: true, destructive: true)
    ->searchable('name')->pageSizes([10, 25], 10)
    ->build();
$out = '';
foreach ([[], ['gtg_legacy_page' => '3', 'gtg_legacy_sort' => 'name:desc'], ['gtg_legacy_q' => 'zzz'], ['gtg_legacy_page' => '9']] as $query) {
    $out .= (string) (new DataGrid($definition, new ArrayDataSource($rows)))->render($query, ['csrfToken' => 't', 'baseUrl' => '/g']);
}
$direct = new GridDefinition('direct', 'Direct', [new GridColumn('name', 'Name', 'name')], [new GridFilter('ok', 'OK', 'ok', 'boolean')], [new GridAction('x', 'X', '/a', static fn (array $r): int => 1, false, true, 'Confirm this action')]);
$out .= (string) (new DataGrid($direct, new ArrayDataSource($rows), new HtmlGridRenderer(new DefaultCellFormatter())))->render([], ['csrfToken' => 't']);
foreach ((new GridCsvExporter())->stream(new GridQuery($definition, $definition->stateFromQuery([])), new ArrayDataSource($rows), new CallbackGridExportAuthorizer(static fn (): bool => true)) as $chunk) {
    $out .= $chunk;
}
echo hash('sha256', $out), ' ', strlen($out), "\n";
