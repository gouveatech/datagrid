<?php

declare(strict_types=1);

use GouveaTech\DataGrid\ArrayDataSource;
use GouveaTech\DataGrid\DataGrid;
use GouveaTech\DataGrid\GridBuilder;

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

header('Content-Security-Policy: default-src \'none\'; style-src \'self\'; script-src \'self\'; connect-src \'self\'; form-action \'self\'; base-uri \'none\'; object-src \'none\'; img-src \'self\' data:');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
$path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if ($path === '/datagrid.css') {
    header('Content-Type: text/css; charset=utf-8');
    readfile($root . '/resources/datagrid.css');
    return;
}
if ($path === '/browser-fixture.css') {
    header('Content-Type: text/css; charset=utf-8');
    readfile(__DIR__ . '/browser-fixture.css');
    return;
}
if ($path === '/browser-start.mjs') {
    header('Content-Type: text/javascript; charset=utf-8');
    echo "import { start } from '/ui-live.mjs';\nstart();\n";
    return;
}
if ($path === '/ui-live.mjs') {
    $runtime = $root . '/vendor/gouveatech/ui-live/resources/js/ui-live.mjs';
    if (!is_file($runtime)) {
        http_response_code(404);
        return;
    }
    header('Content-Type: text/javascript; charset=utf-8');
    readfile($runtime);
    return;
}

$tenant = ($_GET['tenant'] ?? 'alpha') === 'beta' ? 'beta' : 'alpha';
$theme = ($_GET['theme'] ?? 'light') === 'dark' ? 'dark' : 'light';
$records = $tenant === 'alpha'
    ? [
        ['id' => 101, 'tenant_id' => 'alpha', 'name' => 'Ava Synthetic Customer With A Long Name To Test Wrapping', 'state' => 'active'],
        ['id' => 102, 'tenant_id' => 'alpha', 'name' => 'Noah Example', 'state' => 'paused'],
        ['id' => 103, 'tenant_id' => 'alpha', 'name' => 'Mia Example', 'state' => 'active'],
      ]
    : [
        ['id' => 201, 'tenant_id' => 'beta', 'name' => 'Luca Example', 'state' => 'active'],
        ['id' => 202, 'tenant_id' => 'beta', 'name' => 'Theo Synthetic Customer With A Long Name To Test Wrapping', 'state' => 'paused'],
        ['id' => 203, 'tenant_id' => 'beta', 'name' => 'Lia Example', 'state' => 'active'],
      ];
$definition = (new GridBuilder('browser-grid', 'Synthetic tenant records'))
    ->column('name', 'Name', 'name', sortable: true, responsivePriority: 1)
    ->column('state', 'State', 'state', type: 'badge', responsivePriority: 2)
    ->filter('state', 'State', 'state', 'select', ['active' => 'Active', 'paused' => 'Paused'])
    ->searchable('name')
    ->pageSizes([2, 3], 3)
    ->action('open', 'Open record', '/actions', static fn (array $record): int => (int) $record['id'])
    ->build();
$grid = new DataGrid($definition, new ArrayDataSource($records, 'id', 10));
$baseUrl = '/?tenant=' . $tenant . '&theme=' . $theme;
header('Content-Type: text/html; charset=utf-8');
?><!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Synthetic DataGrid browser check</title>
  <link rel="stylesheet" href="/datagrid.css">
  <link rel="stylesheet" href="/browser-fixture.css">
  <script type="module" src="/browser-start.mjs"></script>
</head>
<body class="tenant-<?= htmlspecialchars($tenant, ENT_QUOTES, 'UTF-8') ?> theme-<?= htmlspecialchars($theme, ENT_QUOTES, 'UTF-8') ?>">
  <main>
    <p id="tenant-marker">Tenant <?= htmlspecialchars($tenant, ENT_QUOTES, 'UTF-8') ?></p>
    <?= $grid->render($_GET, ['baseUrl' => $baseUrl, 'uiLiveFrameId' => 'grid-' . $tenant, 'csrfToken' => 'browser-synthetic-token']) ?>
  </main>
</body>
</html>
