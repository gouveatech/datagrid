<?php

declare(strict_types=1);

use GouveaTech\DataGrid\Tests\Support\Browser\Chrome;
use GouveaTech\DataGrid\Tests\Support\Browser\DevTools;

// Real-Chrome audit of the synthetic fixture in examples/browser-router.php. No external host is contacted.
$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';
$output = $root . '/build/browser';
$profiles = $output . '/profiles';
if (!is_dir($profiles) && !mkdir($profiles, 0700, true) && !is_dir($profiles)) {
    throw new RuntimeException('Cannot create the isolated Chrome profile directory.');
}
$portSocket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
if ($portSocket === false) {
    throw new RuntimeException('Cannot allocate a loopback browser test port.');
}
$socketName = stream_socket_get_name($portSocket, false);
fclose($portSocket);
$port = is_string($socketName) ? (int) substr($socketName, strrpos($socketName, ':') + 1) : 0;
if ($port < 1) {
    throw new RuntimeException('Cannot read the browser test port.');
}
$null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
$serverLog = $output . '/php-server.log';
$environment = getenv();
if (PHP_OS_FAMILY !== 'Windows') {
    // Concurrent workers let a slow response really arrive after a newer one (out-of-order delivery).
    $environment['PHP_CLI_SERVER_WORKERS'] = '4';
}
$server = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . $port, $root . '/examples/browser-router.php'], [0 => ['file', $null, 'r'], 1 => ['file', $null, 'w'], 2 => ['file', $serverLog, 'w']], $pipes, $root, $environment);
if (!is_resource($server)) {
    throw new RuntimeException('Cannot start the isolated PHP browser fixture.');
}
$chrome = null;
$report = ['browser' => null, 'matrix' => [], 'checks' => [], 'screenshots' => [], 'failures' => []];
$fail = static function (string $check, string $message) use (&$report): void {
    $report['failures'][] = $check . ': ' . $message;
};
$pass = static function (string $check, mixed $evidence = null) use (&$report): void {
    $report['checks'][] = ['name' => $check, 'status' => 'passed', 'evidence' => $evidence];
};
$waitFor = static function (DevTools $tools, string $condition, float $timeout = 6.0): bool {
    $deadline = microtime(true) + $timeout;
    while (microtime(true) < $deadline) {
        if ($tools->evaluate('(() => { try { return Boolean(' . $condition . '); } catch (e) { return false; } })()') === true) {
            return true;
        }
        usleep(50_000);
    }
    return false;
};
$waitForLoad = static function (DevTools $tools): void {
    $tools->waitFor('Page.loadEventFired', 15.0);
    $tools->settle();
};
// Lowest WCAG contrast of every visible text-bearing element and form control inside the grids.
$contrastScript = <<<'JS'
(() => {
  // Computed colors arrive as rgb()/rgba() (0-255) or, for color-mix(), as color(srgb r g b / a) with 0-1 channels.
  const parse = (value) => {
    const m = (value.match(/[\d.]+(?:e-?\d+)?/g) || []).map(Number);
    if (m.length < 3) return null;
    const scale = value.startsWith('color(srgb') ? 255 : 1;
    return { rgb: m.slice(0, 3).map((c) => c * scale), a: m.length > 3 ? m[3] : 1 };
  };
  const lum = ([r, g, b]) => { const f = (c) => { c /= 255; return c <= .04045 ? c / 12.92 : ((c + .055) / 1.055) ** 2.4; }; return .2126 * f(r) + .7152 * f(g) + .0722 * f(b); };
  const background = (el) => { for (let n = el; n; n = n.parentElement) { const c = parse(getComputedStyle(n).backgroundColor); if (c && c.a > .5) return c.rgb; } return [255, 255, 255]; };
  const ratio = (a, b) => { const x = lum(a), y = lum(b); return (Math.max(x, y) + .05) / (Math.min(x, y) + .05); };
  let worst = { ratio: 99, element: '' };
  for (const el of document.querySelectorAll('.gt-datagrid *')) {
    const style = getComputedStyle(el);
    if (style.display === 'none' || style.visibility === 'hidden' || el.getClientRects().length === 0) continue;
    const control = el.matches('input:not([type=hidden]):not([type=checkbox]), select, button');
    const ownText = [...el.childNodes].some((n) => n.nodeType === 3 && n.textContent.trim() !== '');
    if (!control && !ownText) continue;
    if (el.closest('thead') && getComputedStyle(el.closest('thead')).position === 'absolute') continue;
    const fg = parse(style.color);
    if (!fg) continue;
    const r = ratio(fg.rgb, background(el));
    if (r < worst.ratio) worst = { ratio: Math.round(r * 100) / 100, element: el.tagName + '.' + el.className + ' "' + (el.textContent || el.value || '').trim().slice(0, 30) + '"' };
  }
  return worst;
})()
JS;

try {
    $url = 'http://127.0.0.1:' . $port . '/';
    $deadline = microtime(true) + 15;
    while (@file_get_contents($url) === false) {
        if (microtime(true) > $deadline) {
            throw new RuntimeException('The isolated PHP browser fixture did not start.');
        }
        usleep(100_000);
    }
    $chrome = Chrome::launch(Chrome::find(), $profiles);
    $report['browser'] = $chrome->browserVersion();
    $tools = $chrome->tools;
    $tools->openPage();

    // 1. Layout, locale isolation, contrast, CSP, XSS and tenant matrix: the 7 roadmap widths plus the 320 px width
    //    homologated for 0.1.0 (longer pt-BR labels must not overflow it) x 2 locales/themes/tenants/token modes.
    $widths = [320, 390, 768, 1024, 1280, 1366, 1440, 1920];
    foreach (['app', 'none'] as $tokens) {
        foreach (['en-US', 'pt-BR'] as $locale) {
        foreach (['alpha', 'beta'] as $tenant) {
            foreach (['light', 'dark'] as $theme) {
                foreach ($widths as $width) {
                    $check = $tokens . '/' . $locale . '/' . $tenant . '/' . $theme . '/' . $width;
                    $tools->call('Emulation.setDeviceMetricsOverride', ['width' => $width, 'height' => 900, 'deviceScaleFactor' => 1, 'mobile' => false]);
                    $tools->call('Emulation.setEmulatedMedia', ['media' => 'screen', 'features' => [['name' => 'prefers-color-scheme', 'value' => $theme]]]);
                    $tools->scripts(true);
                    $tools->navigate($url . '?tenant=' . $tenant . '&theme=' . $theme . '&tokens=' . $tokens . '&locale=' . rawurlencode($locale));
                    $metrics = $tools->evaluate(<<<'JS'
(() => ({
  width: innerWidth,
  scrollWidth: document.documentElement.scrollWidth,
  frames: document.querySelectorAll('[data-gt-frame]').length,
  tenantText: document.querySelector('#tenant-marker')?.textContent.trim() || '',
  documentLocale: document.documentElement.lang,
  gridSearchLabel: document.querySelector('#gtg-search-browser-grid')?.getAttribute('aria-label') || '',
  gridPageSizeLabel: document.querySelector('label[for="gtg-size-browser-grid"]')?.textContent.trim() || '',
  notesSearchLabel: document.querySelector('#gtg-search-browser-notes')?.getAttribute('aria-label') || '',
  notesPageSizeLabel: document.querySelector('label[for="gtg-size-browser-notes"]')?.textContent.trim() || '',
  ids: [...document.querySelectorAll('.gt-datagrid input[name$="_record_id"]')].map((i) => i.value),
  rows: document.querySelectorAll('.gt-datagrid tbody tr').length,
  inlineStyles: document.querySelectorAll('[style]').length,
  xssElement: Boolean(document.querySelector('#xss-probe')),
  unsafeLinks: [...document.querySelectorAll('a[href]')].filter((a) => !/^(https?:|\/|\?|#)/.test(a.getAttribute('href'))).length,
  duplicateIds: (() => { const seen = new Set(); const dup = []; for (const el of document.querySelectorAll('[id]')) { if (seen.has(el.id)) dup.push(el.id); seen.add(el.id); } return dup; })(),
  roleGrid: document.querySelectorAll('[role=grid]').length,
  // Every internal theme variable must resolve (a cyclic or invalid var() silently drops borders, links and focus rings).
  unresolved: (() => { const s = getComputedStyle(document.querySelector('.gt-datagrid')); return ['text', 'surface', 'muted', 'border', 'link', 'focus'].filter((n) => s.getPropertyValue('--gt-datagrid-' + n).trim() === ''); })(),
  borderStyle: getComputedStyle(document.querySelector('.gt-datagrid')).borderTopStyle
}))()
JS);
                    $contrast = $tools->evaluate($contrastScript);
                    if (!is_array($metrics) || !is_array($contrast)) {
                        $fail($check, 'Chrome did not return layout metrics.');
                        continue;
                    }
                    $report['matrix'][] = ['tokens' => $tokens, 'locale' => $locale, 'tenant' => $tenant, 'theme' => $theme, 'width' => $width, 'scrollWidth' => $metrics['scrollWidth'] ?? null, 'minimumContrast' => $contrast];
                    if (($metrics['width'] ?? 0) !== $width || ($metrics['scrollWidth'] ?? PHP_INT_MAX) > $width) {
                        $fail($check, 'viewport mismatch or horizontal overflow: ' . json_encode($metrics));
                    }
                    if (($contrast['ratio'] ?? 0) < 4.5) {
                        $fail($check, 'text contrast below 4.5:1: ' . json_encode($contrast));
                    }
                    if (($metrics['unresolved'] ?? ['?']) !== [] || ($metrics['borderStyle'] ?? '') !== 'solid') {
                        $fail($check, 'theme variables did not resolve: ' . json_encode([$metrics['unresolved'] ?? null, $metrics['borderStyle'] ?? null]));
                    }
                    if (($metrics['frames'] ?? 0) !== 2 || ($metrics['inlineStyles'] ?? -1) !== 0 || ($metrics['roleGrid'] ?? -1) !== 0) {
                        $fail($check, 'UI Live frames, strict-CSP markup or native table semantics failed: ' . json_encode($metrics));
                    }
                    if (($metrics['xssElement'] ?? true) !== false || ($metrics['unsafeLinks'] ?? 1) !== 0 || ($metrics['duplicateIds'] ?? ['?']) !== []) {
                        $fail($check, 'hostile values became markup, unsafe URLs or duplicate ids: ' . json_encode($metrics));
                    }
                    $prefix = $tenant === 'alpha' ? '1' : '2';
                    $ids = is_array($metrics['ids'] ?? null) ? $metrics['ids'] : [];
                    if (($metrics['tenantText'] ?? '') !== 'Tenant ' . $tenant || $ids === [] || array_filter($ids, static fn (mixed $id): bool => !is_string($id) || $id[0] !== $prefix) !== []) {
                        $fail($check, 'records from another tenant or no records were rendered: ' . json_encode($ids));
                    }
                    $notesLocale = $locale === 'pt-BR' ? 'en-US' : 'pt-BR';
                    $expectedMainSearch = $locale === 'pt-BR' ? 'Buscar Synthetic tenant records' : 'Search Synthetic tenant records';
                    $expectedMainSize = $locale === 'pt-BR' ? 'Linhas por página' : 'Rows per page';
                    $expectedNotesSearch = $notesLocale === 'pt-BR' ? 'Buscar Synthetic tenant notes' : 'Search Synthetic tenant notes';
                    $expectedNotesSize = $notesLocale === 'pt-BR' ? 'Linhas por página' : 'Rows per page';
                    if (($metrics['documentLocale'] ?? '') !== $locale
                        || ($metrics['gridSearchLabel'] ?? '') !== $expectedMainSearch
                        || ($metrics['gridPageSizeLabel'] ?? '') !== $expectedMainSize
                        || ($metrics['notesSearchLabel'] ?? '') !== $expectedNotesSearch
                        || ($metrics['notesPageSizeLabel'] ?? '') !== $expectedNotesSize
                    ) {
                        $fail($check, 'locale-specific labels were mixed between concurrent grids: ' . json_encode($metrics));
                    }
                    foreach ($tools->problems() as $problem) {
                        $fail($check, ($problem['kind'] ?? 'browser') . ' ' . ($problem['text'] ?? ''));
                    }
                    if ($width === 390 && $tokens === 'none') {
                        $shot = $tools->call('Page.captureScreenshot', ['format' => 'png', 'captureBeyondViewport' => true]);
                        $decodedShot = is_string($shot['data'] ?? null) ? base64_decode($shot['data'], true) : false;
                        $screenshot = 'default-tokens-' . $locale . '-' . $tenant . '-' . $theme . '-390.png';
                        if (is_string($decodedShot) && file_put_contents($output . '/' . $screenshot, $decodedShot) !== false) {
                            $report['screenshots'][] = $screenshot;
                        }
                    }
                }
            }
        }
        }
    }

    // 2. Keyboard: every control reached by Tab shows a visible focus indicator, in normal and forced colors.
    $tools->call('Emulation.setDeviceMetricsOverride', ['width' => 1280, 'height' => 900, 'deviceScaleFactor' => 1, 'mobile' => false]);
    // A headless window may lack OS focus, in which case :focus never matches; emulate a focused page.
    $tools->call('Emulation.setFocusEmulationEnabled', ['enabled' => true]);
    $keyboardModes = [
        'light' => [['name' => 'prefers-color-scheme', 'value' => 'light']],
        'dark' => [['name' => 'prefers-color-scheme', 'value' => 'dark']],
        'forced colors' => [['name' => 'prefers-color-scheme', 'value' => 'light'], ['name' => 'forced-colors', 'value' => 'active']],
    ];
    foreach ($keyboardModes as $mode => $features) {
        $tools->call('Emulation.setEmulatedMedia', ['media' => 'screen', 'features' => $features]);
        $tools->navigate($url . '?tenant=alpha&theme=light');
        $stops = [];
        for ($i = 0; $i < 60; $i++) {
            $tools->press('Tab');
            $stop = $tools->evaluate("(() => { const el = document.activeElement; if (!el || !el.closest('.gt-datagrid')) return null; const s = getComputedStyle(el); return {tag: el.tagName, name: el.name || el.textContent.trim().slice(0, 20), focusVisible: el.matches(':focus-visible'), outline: s.outlineStyle + ' ' + s.outlineWidth + ' ' + s.outlineColor, visible: el.matches(':focus-visible') && s.outlineStyle !== 'none' && parseFloat(s.outlineWidth) >= 2}; })()");
            if (is_array($stop)) {
                $stops[] = $stop;
            }
        }
        $invisible = array_values(array_filter($stops, static fn (array $stop): bool => ($stop['visible'] ?? false) !== true));
        $tags = array_unique(array_map(static fn (array $stop): string => (string) ($stop['tag'] ?? ''), $stops));
        if (count($stops) < 20 || $invisible !== [] || array_diff(['INPUT', 'SELECT', 'BUTTON', 'A'], $tags) !== []) {
            $fail('keyboard focus (' . $mode . ')', 'focus stops without a visible indicator or missing control types: ' . json_encode(['stops' => count($stops), 'invisible' => array_slice($invisible, 0, 3), 'invisibleCount' => count($invisible), 'tags' => array_values($tags), 'hasFocus' => $tools->evaluate('document.hasFocus()'), 'tokens' => $tools->evaluate("(() => { const s = getComputedStyle(document.querySelector('.gt-datagrid')); return ['--gt-datagrid-focus', '--gt-datagrid-text', '--gt-color-focus'].map((n) => n + '=' + s.getPropertyValue(n)).join(' '); })()")]));
        } else {
            $pass('keyboard focus (' . $mode . ')', ['stops' => count($stops), 'types' => array_values($tags)]);
        }
    }

    // 3. Reduced motion is honoured by the component's own stylesheet.
    $tools->call('Emulation.setEmulatedMedia', ['media' => 'screen', 'features' => [['name' => 'prefers-reduced-motion', 'value' => 'reduce']]]);
    $tools->navigate($url . '?tenant=alpha&theme=light');
    $motion = $tools->evaluate("(() => { const s = getComputedStyle(document.querySelector('.gt-datagrid__button')); return {matches: matchMedia('(prefers-reduced-motion: reduce)').matches, transition: s.transitionDuration, animation: s.animationDuration}; })()");
    if (!is_array($motion) || ($motion['matches'] ?? false) !== true || !in_array($motion['transition'] ?? '', ['0s', '1e-05s'], true)) {
        $fail('reduced motion', json_encode($motion) ?: 'no data');
    } else {
        $pass('reduced motion', $motion);
    }
    $tools->call('Emulation.setEmulatedMedia', ['media' => 'screen', 'features' => []]);

    // 4. Without JavaScript: native GET filtering keeps its state, native POST actions are revalidated.
    $tools->scripts(false);
    $tools->navigate($url . '?tenant=alpha&theme=light&locale=pt-BR');
    $tools->evaluate("(() => { const select = document.querySelector('select[name=\"gtg_browser-grid_f_state\"]'); select.value = 'paused'; select.form.requestSubmit(); return true; })()");
    $waitForLoad($tools);
    $filtered = $tools->evaluate("({url: location.search, selected: document.querySelector('select[name=\"gtg_browser-grid_f_state\"]').value, states: [...document.querySelectorAll('#grid-alpha tbody td[data-label=State]')].map((td) => td.textContent.trim()), search: document.querySelector('#gtg-search-browser-grid')?.getAttribute('aria-label'), pageSize: document.querySelector('label[for=\"gtg-size-browser-grid\"]')?.textContent.trim()})");
    if (!is_array($filtered) || ($filtered['selected'] ?? '') !== 'paused' || !is_array($filtered['states'] ?? null) || $filtered['states'] === [] || array_unique($filtered['states']) !== ['paused'] || !str_contains((string) ($filtered['url'] ?? ''), 'locale=pt-BR') || ($filtered['search'] ?? '') !== 'Buscar Synthetic tenant records' || ($filtered['pageSize'] ?? '') !== 'Linhas por página') {
        $fail('no-JS filter', json_encode($filtered) ?: 'no data');
    } else {
        $pass('no-JS GET filter keeps its selected state and Brazilian Portuguese UI', $filtered);
    }
    $tools->navigate($url . '?tenant=alpha&theme=light&locale=pt-BR');
    $tools->evaluate("document.querySelector('#grid-alpha .gt-datagrid__page-list a[aria-label=\"Página 2\"]')?.click(); true");
    $waitForLoad($tools);
    $page = $tools->evaluate("({url: location.search, current: document.querySelector('#grid-alpha [aria-current=page]')?.textContent.trim(), next: document.querySelector('#grid-alpha .gt-datagrid__page-list a[aria-label=\"Próxima página\"]')?.textContent.trim()})");
    if (!is_array($page) || ($page['current'] ?? '') !== '2' || ($page['next'] ?? '') !== 'Próxima' || !str_contains((string) ($page['url'] ?? ''), 'locale=pt-BR')) {
        $fail('no-JS localized pagination', json_encode($page) ?: 'no data');
    } else {
        $pass('no-JS pagination preserves locale and translated accessible labels', $page);
    }
    $tools->navigate($url . '?tenant=alpha&theme=light&locale=pt-BR');
    $tools->evaluate("(() => { const input = document.querySelector('#gtg-search-browser-grid'); input.value = 'Mia'; input.form.requestSubmit(); return true; })()");
    $waitForLoad($tools);
    $search = $tools->evaluate("({url: location.search, rows: [...document.querySelectorAll('#grid-alpha tbody td[data-label=Name]')].map((td) => td.textContent.trim()), label: document.querySelector('#gtg-search-browser-grid')?.getAttribute('aria-label')})");
    if (!is_array($search) || ($search['rows'] ?? []) !== ['Mia Example alpha'] || ($search['label'] ?? '') !== 'Buscar Synthetic tenant records' || !str_contains((string) ($search['url'] ?? ''), 'locale=pt-BR')) {
        $fail('no-JS localized search', json_encode($search) ?: 'no data');
    } else {
        $pass('no-JS search preserves locale and translated accessible label', $search);
    }
    $tools->navigate($url . '?tenant=alpha&theme=light&gtg_browser-grid_page=2');
    $tools->evaluate("document.querySelector('#grid-alpha form.gt-datagrid__row-action button').click(); true");
    $waitForLoad($tools);
    $opened = $tools->evaluate("document.querySelector('#action-result')?.textContent.trim()");
    if ($opened !== 'opened 104') {
        $fail('no-JS row action on page 2', 'expected "opened 104", got ' . json_encode($opened));
    } else {
        $pass('no-JS row action on page 2 uses the posted grid state', $opened);
    }
    $forgeries = [
        'record from another page' => "f.querySelector('[name=\"gtg_browser-grid_record_id\"]').value = '101';",
        'destructive action without confirmation' => "f = [...document.querySelectorAll('#grid-alpha form.gt-datagrid__row-action')].find((x) => x.querySelector('[name=\"gtg_browser-grid_action\"]').value === 'archive'); f.querySelector('[name=\"gtg_browser-grid_confirmed\"]').remove();",
        'action hidden for the record' => "f = [...document.querySelectorAll('#grid-alpha form.gt-datagrid__row-action')].find((x) => x.querySelector('[name=\"gtg_browser-grid_action\"]').value === 'archive'); f.querySelector('[name=\"gtg_browser-grid_confirmed\"]').checked = true; f.querySelector('[name=\"gtg_browser-grid_record_id\"]').value = '105';",
        'tampered CSRF token' => "f.querySelector('[name=\"csrf_token\"]').value = 'forged';",
    ];
    foreach ($forgeries as $name => $mutation) {
        $tools->navigate($url . '?tenant=alpha&theme=light&gtg_browser-grid_page=2');
        $tools->evaluate("(() => { let f = document.querySelector('#grid-alpha form.gt-datagrid__row-action'); " . $mutation . " f.noValidate = true; f.requestSubmit(); return true; })()");
        $waitForLoad($tools);
        $body = $tools->evaluate('document.body.innerText');
        if (!is_string($body) || !str_starts_with($body, 'Rejected:')) {
            $fail('no-JS forged POST: ' . $name, 'the server did not reject it: ' . json_encode($body));
        } else {
            $pass('no-JS forged POST rejected: ' . $name, trim($body));
        }
    }
    $tools->navigate($url . '?tenant=alpha&theme=light');
    $tools->evaluate("(() => { const boxes = document.querySelectorAll('#grid-alpha input[type=checkbox][name^=\"gtg_browser-grid_select_\"]'); boxes[0].checked = true; boxes[2].checked = true; document.querySelector('#gtg-bulk-browser-grid').requestSubmit(); return true; })()");
    $waitForLoad($tools);
    $bulk = $tools->evaluate("document.querySelector('#action-result')?.textContent.trim()");
    if ($bulk !== 'paused 2') {
        $fail('no-JS bulk action', 'expected "paused 2", got ' . json_encode($bulk));
    } else {
        $pass('no-JS bulk action', $bulk);
    }
    $tools->scripts(true);

    // 5. UI Live: one request per activation, cancellation of stale responses, history, focus and grid isolation.
    $tools->navigate($url . '?tenant=alpha&theme=light');
    $tools->evaluate(<<<'JS'
(() => {
  window.__seen = [];
  const frame = document.querySelector('#grid-alpha');
  new MutationObserver(() => {
    const current = frame.querySelector('[aria-current=page]')?.textContent.trim();
    if (current) window.__seen.push(current);
  }).observe(frame, { childList: true, subtree: true, attributes: true });
  window.__notes = document.querySelector('#notes-alpha').innerHTML;
  const link = (page, delay) => { const a = [...frame.querySelectorAll('.gt-datagrid__page-list a')].find((x) => x.textContent.trim() === String(page)); const u = new URL(a.href); u.searchParams.set('delay', String(delay)); a.href = u.pathname + u.search; return a; };
  const slow = link(2, 1200);
  const fast = link(4, 0);
  slow.click();
  setTimeout(() => fast.click(), 100);
  return true;
})()
JS);
    $settled = $waitFor($tools, "document.querySelector('#grid-alpha [aria-current=page]')?.textContent.trim() === '4'", 8.0);
    usleep(1_600_000);
    $live = $tools->evaluate("({current: document.querySelector('#grid-alpha [aria-current=page]')?.textContent.trim(), seen: window.__seen, url: location.search, notesUnchanged: document.querySelector('#notes-alpha').innerHTML === window.__notes, fetches: performance.getEntriesByType('resource').filter((e) => e.initiatorType === 'fetch').length})");
    if (!$settled || !is_array($live) || ($live['current'] ?? '') !== '4' || in_array('2', is_array($live['seen'] ?? null) ? $live['seen'] : ['2'], true) || ($live['notesUnchanged'] ?? false) !== true || !str_contains((string) ($live['url'] ?? ''), 'gtg_browser-grid_page=4')) {
        $fail('UI Live stale response', 'a cancelled response was applied, the other grid changed or history was not advanced: ' . json_encode($live));
    } else {
        $pass('UI Live discards the stale slower response and leaves the other grid untouched', $live);
    }
    $before = $tools->evaluate("performance.getEntriesByType('resource').filter((e) => e.initiatorType === 'fetch').length");
    $tools->evaluate("[...document.querySelectorAll('#grid-alpha .gt-datagrid__page-list a')].find((x) => x.textContent.trim() === '3').click(); true");
    $waitFor($tools, "document.querySelector('#grid-alpha [aria-current=page]')?.textContent.trim() === '3'");
    usleep(400_000);
    $after = $tools->evaluate("performance.getEntriesByType('resource').filter((e) => e.initiatorType === 'fetch').length");
    if (!is_int($before) || !is_int($after) || $after - $before !== 1) {
        $fail('UI Live listeners', 'one activation after several updates did not issue exactly one request: ' . json_encode([$before, $after]));
    } else {
        $pass('UI Live issues exactly one request per activation after repeated updates', ['before' => $before, 'after' => $after]);
    }
    $tools->evaluate('history.back(); true');
    $back = $waitFor($tools, "document.querySelector('#grid-alpha [aria-current=page]')?.textContent.trim() === '4' && location.search.includes('gtg_browser-grid_page=4')", 8.0);
    if (!$back) {
        $fail('UI Live history', 'Back did not restore page 4: ' . json_encode($tools->evaluate('location.search')));
    } else {
        $pass('UI Live history Back restores the previous grid state');
    }
    // Rapid search changes: only the last submitted value wins.
    $tools->evaluate(<<<'JS'
(() => {
  const input = document.querySelector('#gtg-search-browser-grid');
  for (const value of ['Noah', 'Mia', 'Liam']) { input.value = value; input.form.requestSubmit(); }
  return true;
})()
JS);
    $searched = $waitFor($tools, "[...document.querySelectorAll('#grid-alpha tbody td[data-label=Name]')].map((td) => td.textContent.trim()).join('|') === 'Liam Example alpha'", 8.0);
    if (!$searched) {
        $fail('UI Live rapid search', json_encode($tools->evaluate("[...document.querySelectorAll('#grid-alpha tbody td[data-label=Name]')].map((td) => td.textContent.trim())")) ?: 'no data');
    } else {
        $pass('UI Live rapid search applies only the last value');
    }
    // Keyboard activation of a sort link keeps focus inside the updated frame.
    $tools->navigate($url . '?tenant=alpha&theme=light');
    $tools->evaluate("document.querySelector('#grid-alpha th a').focus(); true");
    $tools->press('Enter');
    $sorted = $waitFor($tools, "document.querySelector('#grid-alpha th[aria-sort]')?.getAttribute('aria-sort') === 'ascending'");
    usleep(200_000);
    $focus = $tools->evaluate("({inFrame: document.querySelector('#grid-alpha').contains(document.activeElement), tag: document.activeElement.tagName, text: document.activeElement.textContent.trim().slice(0, 30)})");
    if (!$sorted || !is_array($focus) || ($focus['inFrame'] ?? false) !== true) {
        $fail('UI Live focus', json_encode($focus) ?: 'no data');
    } else {
        $pass('UI Live keyboard sort keeps focus in the grid frame', $focus);
    }
    // The second grid keeps the first grid's state in its own links.
    $tools->navigate($url . '?tenant=alpha&theme=light&gtg_browser-grid_page=3');
    $tools->evaluate("[...document.querySelectorAll('#notes-alpha .gt-datagrid__page-list a')].find((x) => x.textContent.trim() === '2').click(); true");
    $isolated = $waitFor($tools, "document.querySelector('#notes-alpha [aria-current=page]')?.textContent.trim() === '2'");
    $state = $tools->evaluate("({url: location.search, main: document.querySelector('#grid-alpha [aria-current=page]')?.textContent.trim()})");
    if (!$isolated || !is_array($state) || ($state['main'] ?? '') !== '3' || !str_contains((string) ($state['url'] ?? ''), 'gtg_browser-grid_page=3') || !str_contains((string) ($state['url'] ?? ''), 'gtg_browser-notes_page=2')) {
        $fail('multiple grids', json_encode($state) ?: 'no data');
    } else {
        $pass('two grids on one page keep independent state', $state);
    }
    foreach ($tools->problems() as $problem) {
        $fail('CSP/runtime', ($problem['kind'] ?? 'browser') . ' ' . ($problem['text'] ?? ''));
    }
} catch (Throwable $exception) {
    $fail('browser harness', $exception->getMessage());
} finally {
    if ($chrome instanceof Chrome) {
        try {
            $chrome->close();
        } catch (Throwable $exception) {
            $fail('Chrome cleanup', $exception->getMessage());
        }
    }
    if (is_resource($server)) {
        proc_terminate($server);
        proc_close($server);
    }
    file_put_contents($output . '/report.json', json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
}
if ($report['failures'] !== []) {
    fwrite(STDERR, implode("\n", $report['failures']) . "\n");
    exit(1);
}
printf("Chrome %s passed %d layout cases and %d additional browser checks. Report: %s\n", $report['browser'] ?? 'unknown', count($report['matrix']), count($report['checks']), $output . '/report.json');
