<?php

declare(strict_types=1);

use GouveaTech\DataGrid\ArrayDataSource;
use GouveaTech\DataGrid\CallbackRecordAuthorizer;
use GouveaTech\DataGrid\CsrfVerifierInterface;
use GouveaTech\DataGrid\DataGrid;
use GouveaTech\DataGrid\GridBuilder;

// Synthetic browser fixture for scripts/browser-check.php. Every record, tenant and token here is fictitious.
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

$query = $path === '/actions' ? $_POST + $_GET : $_GET;
$tenant = ($query['tenant'] ?? 'alpha') === 'beta' ? 'beta' : 'alpha';
$theme = ($query['theme'] ?? 'light') === 'dark' ? 'dark' : 'light';
$tokens = ($query['tokens'] ?? 'app') === 'none' ? 'none' : 'app';
$requestedLocale = $query['locale'] ?? null;
$locale = is_string($requestedLocale) && in_array($requestedLocale, ['en-US', 'pt-BR'], true) ? $requestedLocale : 'en-US';
// Bounded artificial latency lets the browser check provoke out-of-order UI Live responses.
$delay = (int) ($_GET['delay'] ?? 0);
if ($delay > 0) {
    usleep(min($delay, 1500) * 1000);
}

$names = ['Ava', 'Noah', 'Mia', 'Liam', 'Zoe', 'Theo', 'Lia', 'Luca', 'Ivy', 'Otto', 'Nina', 'Hugo'];
$records = [];
foreach ($names as $index => $name) {
    $id = ($tenant === 'alpha' ? 100 : 200) + $index + 1;
    $records[] = [
        'id' => $id,
        'tenant_id' => $tenant,
        'name' => $index === 0 ? $name . ' Synthetic Customer With A Long Name To Test Wrapping' : $name . ' Example ' . $tenant,
        'state' => $index % 3 === 1 ? 'paused' : 'active',
        'note' => $index === 2 ? '<img src=x id=xss-probe>' : 'Synthetic note ' . $id,
        'site' => $index === 3 ? 'javascript:alert(1)' : '/customers/' . $id,
    ];
}
$definition = (new GridBuilder('browser-grid', 'Synthetic tenant records'))
    ->locale($locale)
    ->column('name', 'Name', 'name', sortable: true, responsivePriority: 1)
    ->column('state', 'State', 'state', type: 'badge', responsivePriority: 2)
    ->column('note', 'Note', 'note', responsivePriority: 3)
    ->column('site', 'Profile', 'site', type: 'link', responsivePriority: 3, linkUrl: static fn (array $record): ?string => is_string($record['site'] ?? null) ? $record['site'] : null)
    ->filter('state', 'State', 'state', 'select', ['active' => 'Active', 'paused' => 'Paused'])
    ->searchable('name')
    ->pageSizes([3, 6], 3)
    ->action('open', 'Open record', '/actions', static fn (array $record): string => 'opened ' . $record['id'])
    ->action('archive', 'Archive', '/actions', static fn (array $record): string => 'archived ' . $record['id'], destructive: true, confirmationLabel: 'Confirm archive', visibleWhen: static fn (array $record): bool => $record['state'] === 'active')
    ->action('pause', 'Pause selected', '/actions', static fn (array $records): string => 'paused ' . count($records), bulk: true)
    ->build();
$notesLocale = $locale === 'pt-BR' ? 'en-US' : 'pt-BR';
$notesDefinition = (new GridBuilder('browser-notes', 'Synthetic tenant notes'))
    ->locale($notesLocale)
    ->column('note', 'Note', 'note', sortable: true, responsivePriority: 1)
    ->pageSizes([4], 4)
    ->build();
$source = new ArrayDataSource($records, 'id', 50);
$grid = new DataGrid($definition, $source);
$notes = new DataGrid($notesDefinition, new ArrayDataSource($records, 'id', 50));
$token = 'browser-synthetic-token-' . $tenant;

if ($path === '/actions') {
    $csrf = new class ($token) implements CsrfVerifierInterface {
        public function __construct(private readonly string $expected)
        {
        }

        public function verify(mixed $candidate): bool
        {
            return is_string($candidate) && hash_equals($this->expected, $candidate);
        }
    };
    try {
        $result = $grid->handleAction($_POST, (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'), $csrf, new CallbackRecordAuthorizer(static fn (): bool => true));
        $message = is_string($result->value) ? $result->value : 'done';
        header('Location: /?tenant=' . $tenant . '&theme=' . $theme . '&locale=' . rawurlencode($locale) . '&done=' . rawurlencode($message), true, 303);
    } catch (Throwable $exception) {
        http_response_code(400);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Rejected: ', $exception->getMessage();
    }
    return;
}

$baseUrl = '/?tenant=' . $tenant . '&theme=' . $theme . '&locale=' . rawurlencode($locale) . ($tokens === 'none' ? '&tokens=none' : '');
$done = is_string($_GET['done'] ?? null) ? substr($_GET['done'], 0, 80) : '';
header('Content-Type: text/html; charset=utf-8');
?><!doctype html>
<html lang="<?= htmlspecialchars($locale, ENT_QUOTES, 'UTF-8') ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Synthetic DataGrid browser check</title>
  <link rel="stylesheet" href="/datagrid.css">
  <link rel="stylesheet" href="/browser-fixture.css">
  <script type="module" src="/browser-start.mjs"></script>
</head>
<body class="tokens-<?= $tokens ?> tenant-<?= htmlspecialchars($tenant, ENT_QUOTES, 'UTF-8') ?> theme-<?= htmlspecialchars($theme, ENT_QUOTES, 'UTF-8') ?>">
  <main>
    <p id="tenant-marker">Tenant <?= htmlspecialchars($tenant, ENT_QUOTES, 'UTF-8') ?></p>
    <p id="action-result"><?= htmlspecialchars($done, ENT_QUOTES, 'UTF-8') ?></p>
    <?= $grid->render($_GET, ['baseUrl' => $baseUrl, 'uiLiveFrameId' => 'grid-' . $tenant, 'csrfToken' => $token]) ?>
    <?= $notes->render($_GET, ['baseUrl' => $baseUrl, 'uiLiveFrameId' => 'notes-' . $tenant]) ?>
  </main>
</body>
</html>
