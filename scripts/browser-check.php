<?php

declare(strict_types=1);

use GouveaTech\DataGrid\Tests\Support\Browser\Chrome;
$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';
$output = $root . '/build/browser';
$profiles = $output . '/profiles';
if (!is_dir($profiles) && !mkdir($profiles, 0700, true) && !is_dir($profiles)) {
    throw new RuntimeException('Cannot create the isolated Chrome profile directory.');
}
if (!is_dir($output) && !mkdir($output, 0700, true) && !is_dir($output)) {
    throw new RuntimeException('Cannot create the browser evidence directory.');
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
$server = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . $port, $root . '/examples/browser-router.php'], [0 => ['file', $null, 'r'], 1 => ['file', $null, 'w'], 2 => ['file', $serverLog, 'w']], $pipes, $root);
if (!is_resource($server)) {
    throw new RuntimeException('Cannot start the isolated PHP browser fixture.');
}
$chrome = null;
$report = ['browser' => null, 'matrix' => [], 'checks' => [], 'screenshots' => [], 'failures' => []];
$fail = static function (string $check, string $message) use (&$report): void {
    $report['failures'][] = $check . ': ' . $message;
};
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
    $widths = [320, 390, 768, 1024, 1280, 1440, 1920];
    foreach (['alpha', 'beta'] as $tenant) {
        foreach (['light', 'dark'] as $theme) {
            foreach ($widths as $width) {
                $check = $tenant . '/' . $theme . '/' . $width;
                $tools->call('Emulation.setDeviceMetricsOverride', ['width' => $width, 'height' => 900, 'deviceScaleFactor' => 1, 'mobile' => false]);
                $tools->call('Emulation.setEmulatedMedia', ['media' => 'screen', 'features' => [['name' => 'prefers-color-scheme', 'value' => $theme]]]);
                $tools->scripts(true);
                $tools->navigate($url . '?tenant=' . $tenant . '&theme=' . $theme);
                $metrics = $tools->evaluate(<<<'JS'
(() => {
  const root = document.documentElement;
  const grid = document.querySelector('.gt-datagrid');
  const link = document.querySelector('.gt-datagrid a');
  const rgb = (value) => (value.match(/[\d.]+/g) || []).slice(0, 3).map(Number);
  const luminance = (color) => {
    const [r, g, b] = color.map((channel) => channel / 255).map((channel) => channel <= .04045 ? channel / 12.92 : ((channel + .055) / 1.055) ** 2.4);
    return .2126 * r + .7152 * g + .0722 * b;
  };
  const ratio = (a, b) => { const first = luminance(rgb(a)); const second = luminance(rgb(b)); return (Math.max(first, second) + .05) / (Math.min(first, second) + .05); };
  const style = getComputedStyle(grid);
  const linkStyle = getComputedStyle(link);
  return {
    width: innerWidth,
    scrollWidth: root.scrollWidth,
    gridWidth: Math.round(grid.getBoundingClientRect().width),
    gridColor: style.color,
    gridBackground: style.backgroundColor,
    linkColor: linkStyle.color,
    textContrast: ratio(style.color, style.backgroundColor),
    linkContrast: ratio(linkStyle.color, style.backgroundColor),
    frame: Boolean(document.querySelector('[data-gt-frame]')),
    tenantText: document.querySelector('#tenant-marker')?.textContent.trim() || '',
    tableRows: document.querySelectorAll('.gt-datagrid tbody tr').length,
    inlineStyleCount: document.querySelectorAll('[style]').length
  };
})()
JS);
                if (!is_array($metrics)) {
                    $fail($check, 'Chrome did not return layout metrics.');
                    continue;
                }
                $report['matrix'][] = ['tenant' => $tenant, 'theme' => $theme, 'width' => $width, 'metrics' => $metrics];
                if (($metrics['width'] ?? 0) !== $width || ($metrics['scrollWidth'] ?? PHP_INT_MAX) > $width) {
                    $fail($check, 'viewport mismatch or horizontal overflow: ' . json_encode($metrics));
                }
                if (($metrics['textContrast'] ?? 0) < 4.5 || ($metrics['linkContrast'] ?? 0) < 4.5) {
                    $fail($check, 'text or link contrast is below 4.5: ' . json_encode($metrics));
                }
                if (($metrics['frame'] ?? false) !== true || ($metrics['inlineStyleCount'] ?? -1) !== 0) {
                    $fail($check, 'UI Live frame or strict CSP markup invariant failed.');
                }
                if (($metrics['tenantText'] ?? '') !== 'Tenant ' . $tenant || ($metrics['tableRows'] ?? 0) < 1) {
                    $fail($check, 'synthetic tenant records were not rendered.');
                }
                $problems = $tools->problems();
                if ($problems !== []) {
                    foreach ($problems as $problem) {
                        $fail($check, ($problem['kind'] ?? 'browser') . ' ' . ($problem['text'] ?? ''));
                    }
                }
                if ($width === 390) {
                    $shot = $tools->call('Page.captureScreenshot', ['format' => 'png', 'captureBeyondViewport' => true]);
                    if (is_string($shot['data'] ?? null)) {
                        $screenshot = $tenant . '-' . $theme . '-390.png';
                        $decodedShot = base64_decode($shot['data'], true);
                        if (is_string($decodedShot) && file_put_contents($output . '/' . $screenshot, $decodedShot) !== false) {
                            $report['screenshots'][] = $screenshot;
                        }
                    }
                }
            }
        }
    }

    // Real DevTools keyboard input: focus visibility and tab order.
    $tools->call('Emulation.setDeviceMetricsOverride', ['width' => 1280, 'height' => 900, 'deviceScaleFactor' => 1, 'mobile' => false]);
    $tools->navigate($url . '?tenant=alpha&theme=light');
    $tools->press('Tab');
    $keyboard = $tools->evaluate("(() => ({id: document.activeElement.id, outline: getComputedStyle(document.activeElement).outlineWidth, visible: document.activeElement.matches(':focus-visible')}))()");
    if (!is_array($keyboard) || ($keyboard['id'] ?? '') !== 'gtg-search-browser-grid' || ($keyboard['visible'] ?? false) !== true) {
        $fail('keyboard focus', 'Tab did not reach the labelled search control with a visible focus indicator.');
    } else {
        $report['checks'][] = ['name' => 'keyboard focus', 'status' => 'passed'];
    }
    $tools->press('Tab');
    $nextFocus = $tools->evaluate("document.activeElement.tagName");
    if (!is_string($nextFocus) || $nextFocus === 'BODY') {
        $fail('keyboard tab order', 'Tab did not move to the next control.');
    } else {
        $report['checks'][] = ['name' => 'keyboard tab order', 'status' => 'passed'];
    }

    // The core grid remains native HTML when page scripts are disabled.
    $tools->scripts(false);
    $tools->navigate($url . '?tenant=beta&theme=dark');
    $withoutScripts = $tools->evaluate("({formMethods:[...document.querySelectorAll('.gt-datagrid form')].map((form)=>form.method), frame:!!document.querySelector('[data-gt-frame]'), rows:document.querySelectorAll('.gt-datagrid tbody tr').length})");
    if (!is_array($withoutScripts) || !in_array('get', $withoutScripts['formMethods'] ?? [], true) || !in_array('post', $withoutScripts['formMethods'] ?? [], true) || ($withoutScripts['rows'] ?? 0) < 1) {
        $fail('no JavaScript', 'Native GET navigation, POST action form or rendered rows are missing.');
    } else {
        $report['checks'][] = ['name' => 'no JavaScript fallback', 'status' => 'passed'];
    }

    // Reduced motion and forced-colors media are evaluated by Chrome itself.
    $tools->scripts(true);
    $tools->navigate($url . '?tenant=alpha&theme=light');
    $tools->call('Emulation.setEmulatedMedia', ['media' => 'screen', 'features' => [['name' => 'prefers-reduced-motion', 'value' => 'reduce']]]);
    $reduced = $tools->evaluate("matchMedia('(prefers-reduced-motion: reduce)').matches");
    if ($reduced !== true) {
        $fail('reduced motion', 'Chrome did not apply the reduced-motion emulation.');
    } else {
        $report['checks'][] = ['name' => 'reduced motion', 'status' => 'passed'];
    }
    $tools->call('Emulation.setEmulatedMedia', ['media' => 'screen', 'features' => [['name' => 'forced-colors', 'value' => 'active']]]);
    $forced = $tools->evaluate("matchMedia('(forced-colors: active)').matches");
    if ($forced !== true) {
        $fail('forced colors', 'Chrome did not apply forced-colors emulation.');
    } else {
        $report['checks'][] = ['name' => 'forced colors', 'status' => 'passed'];
    }

    // UI Live must fetch the new state and replace the grid frame in place.
    $tools->call('Emulation.setEmulatedMedia', ['media' => 'screen', 'features' => []]);
    $tools->navigate($url . '?tenant=alpha&theme=light');
    $tools->evaluate("document.querySelector('.gt-datagrid__table th a')?.click(); true");
    $live = $tools->evaluate(<<<'JS'
new Promise((resolve) => {
  const read = () => ({
    sort: document.querySelector('.gt-datagrid__table th[aria-sort]')?.getAttribute('aria-sort'),
    frame: !!document.querySelector('#grid-alpha[data-gt-frame]'),
    content: document.querySelector('.gt-datagrid')?.textContent.includes('Ava Synthetic')
  });
  const observer = new MutationObserver(() => {
    const state = read();
    if (state.sort === 'ascending') finish(state);
  });
  const finish = (state) => {
    observer.disconnect();
    clearTimeout(timeout);
    resolve(state);
  };
  observer.observe(document.body, {childList: true, subtree: true, attributes: true});
  const timeout = setTimeout(() => finish(read()), 5000);
  const initial = read();
  if (initial.sort === 'ascending') finish(initial);
})
JS);
    if (!is_array($live) || ($live['sort'] ?? null) !== 'ascending' || ($live['frame'] ?? false) !== true || ($live['content'] ?? false) !== true) {
        $fail('UI Live partial update', 'The sort link did not update the rendered frame.');
    } else {
        $report['checks'][] = ['name' => 'UI Live partial update', 'status' => 'passed'];
    }
    $problems = $tools->problems();
    if ($problems !== []) {
        foreach ($problems as $problem) {
            $fail('CSP/runtime', ($problem['kind'] ?? 'browser') . ' ' . ($problem['text'] ?? ''));
        }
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
