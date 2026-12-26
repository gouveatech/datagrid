<?php

declare(strict_types=1);

// Proves that a consumer resolved DataGrid from Packagist at the expected tag commit.
// Usage: php verify-install.php <dir> <version> <sha> <minimal|suite>
[$script, $dir, $version, $sha, $mode] = $argv + [null, null, null, null, null];
$lock = json_decode((string) file_get_contents($dir . '/composer.lock'), true, 64, JSON_THROW_ON_ERROR);
$packages = array_merge($lock['packages'] ?? [], $lock['packages-dev'] ?? []);
$datagrid = null;
foreach ($packages as $package) {
    if (($package['name'] ?? null) === 'gouveatech/datagrid') {
        $datagrid = $package;
    }
}
$failures = [];
if (!is_array($datagrid)) {
    $failures[] = 'gouveatech/datagrid is not locked';
} else {
    if (($datagrid['version'] ?? null) !== 'v' . $version) {
        $failures[] = 'version ' . json_encode($datagrid['version'] ?? null);
    }
    if (($datagrid['source']['reference'] ?? null) !== $sha || ($datagrid['dist']['reference'] ?? null) !== $sha) {
        $failures[] = 'source/dist reference';
    }
    if (($datagrid['source']['url'] ?? null) !== 'https://github.com/gouveatech/datagrid.git' || !str_starts_with((string) ($datagrid['dist']['url'] ?? ''), 'https://api.github.com/repos/gouveatech/datagrid/zipball/')) {
        $failures[] = 'source or dist is not the canonical GitHub repository';
    }
    if (isset($datagrid['transport-options']) || ($datagrid['dist']['type'] ?? null) !== 'zip') {
        $failures[] = 'unexpected local transport';
    }
}
foreach ($packages as $package) {
    if (str_starts_with((string) ($package['version'] ?? ''), 'dev-') || ($package['dist']['type'] ?? '') === 'path') {
        $failures[] = 'unstable or path package ' . $package['name'];
    }
}
if ($mode === 'minimal') {
    $names = array_map(static fn (array $package): string => (string) $package['name'], $lock['packages'] ?? []);
    sort($names);
    if ($names !== ['gouveatech/datagrid', 'gouveatech/datalayer', 'gouveatech/design-system', 'gouveatech/ui'] || ($lock['packages-dev'] ?? []) !== []) {
        $failures[] = 'minimal consumer has unexpected packages: ' . implode(', ', $names);
    }
}
if ($failures !== []) {
    fwrite(STDERR, 'Install verification failed: ' . implode('; ', $failures) . "\n");
    exit(1);
}
printf("gouveatech/datagrid %s from Packagist, source=dist=%s, %d packages\n", $datagrid['version'], $sha, count($packages));
