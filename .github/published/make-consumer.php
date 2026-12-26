<?php

declare(strict_types=1);

// Writes the composer.json of a disposable consumer that installs DataGrid from Packagist only (no path repository,
// alias or dev-main). Usage: php make-consumer.php <dir> <minimal|legacy|suite> [<tag composer.json>]
[$script, $dir, $mode] = $argv + [null, null, null];
if (!is_string($dir) || !in_array($mode, ['minimal', 'legacy', 'suite'], true)) {
    fwrite(STDERR, "usage: make-consumer.php <dir> <minimal|legacy|suite> [<tag composer.json>]\n");
    exit(2);
}
$manifest = [
    'name' => 'synthetic/datagrid-public-consumer',
    'type' => 'project',
    'require' => ['gouveatech/datagrid' => $mode === 'legacy' ? '0.1.0' : '0.1.1'],
    'minimum-stability' => 'stable',
    'prefer-stable' => true,
    'config' => ['allow-plugins' => new stdClass(), 'sort-packages' => true],
];
if ($mode === 'suite') {
    $tag = json_decode((string) file_get_contents((string) ($argv[3] ?? '')), true, 32, JSON_THROW_ON_ERROR);
    if (!is_array($tag['require-dev'] ?? null) || $tag['name'] !== 'gouveatech/datagrid') {
        throw new RuntimeException('The tag composer.json is not the DataGrid manifest.');
    }
    $manifest['require-dev'] = $tag['require-dev'];
    $manifest['autoload-dev'] = ['psr-4' => ['GouveaTech\\DataGrid\\Tests\\' => 'tests/']];
}
if (!is_dir($dir) && !mkdir($dir, 0777, true)) {
    throw new RuntimeException('Cannot create the consumer directory.');
}
file_put_contents($dir . '/composer.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
echo "consumer manifest written: {$mode}\n";
