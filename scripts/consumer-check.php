<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$tempRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gt-datagrid-consumer-' . bin2hex(random_bytes(8));
$server = null;
$removeTree = static function (string $path) use (&$removeTree): void {
    if (is_link($path) || is_file($path)) {
        @unlink($path);
        return;
    }
    if (!is_dir($path)) {
        return;
    }
    foreach (new FilesystemIterator($path, FilesystemIterator::SKIP_DOTS) as $entry) {
        $removeTree($entry->getPathname());
    }
    @rmdir($path);
};
register_shutdown_function(static function () use (&$server, $tempRoot, $removeTree): void {
    if (is_resource($server)) {
        proc_terminate($server);
        proc_close($server);
    }
    $removeTree($tempRoot);
});

if (!class_exists(ZipArchive::class)) {
    throw new RuntimeException('The consumer archive check requires ext-zip.');
}
if (!mkdir($tempRoot, 0700) && !is_dir($tempRoot)) {
    throw new RuntimeException('Cannot create an isolated temporary consumer directory.');
}
$public = $tempRoot . DIRECTORY_SEPARATOR . 'public';
$consumer = $tempRoot . DIRECTORY_SEPARATOR . 'consumer';
mkdir($public, 0700);
mkdir($consumer, 0700);
$archivePath = $public . DIRECTORY_SEPARATOR . 'datagrid.zip';
$headProcess = proc_open(['git', 'rev-parse', '--verify', 'HEAD'], [1 => ['pipe', 'w'], 2 => ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'w']], $headPipes, $root);
if (!is_resource($headProcess)) {
    throw new RuntimeException('Cannot resolve the candidate Git commit.');
}
$gitReference = trim((string) stream_get_contents($headPipes[1]));
fclose($headPipes[1]);
if (proc_close($headProcess) !== 0 || preg_match('/\A[0-9a-f]{40,64}\z/i', $gitReference) !== 1) {
    throw new RuntimeException('The candidate needs a committed Git HEAD before archive homologation.');
}
$archiveProcess = proc_open(['git', 'archive', '--format=zip', '--output=' . $archivePath, 'HEAD'], [1 => ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'w'], 2 => ['pipe', 'w']], $archivePipes, $root);
if (!is_resource($archiveProcess)) {
    throw new RuntimeException('Cannot export the candidate with git archive.');
}
$archiveError = stream_get_contents($archivePipes[2]);
fclose($archivePipes[2]);
if (proc_close($archiveProcess) !== 0) {
    throw new RuntimeException('git archive failed: ' . trim((string) $archiveError));
}
$archiveSha = hash_file('sha256', $archivePath);
$archiveSha1 = hash_file('sha1', $archivePath);
if (!is_string($archiveSha) || !is_string($archiveSha1)) {
    throw new RuntimeException('Cannot hash the candidate archive.');
}
$archiveCheck = new ZipArchive();
if ($archiveCheck->open($archivePath, ZipArchive::CHECKCONS) !== true) {
    throw new RuntimeException('The git archive ZIP failed its structural consistency check.');
}
$archiveEntries = $archiveCheck->numFiles;
$archiveFiles = 0;
for ($index = 0; $index < $archiveEntries; $index++) {
    $entryName = $archiveCheck->getNameIndex($index);
    if (is_string($entryName) && str_ends_with($entryName, '/')) {
        continue;
    }
    $archiveFiles++;
    $stream = is_string($entryName) ? $archiveCheck->getStream($entryName) : false;
    if (!is_resource($stream)) {
        throw new RuntimeException('The git archive contains an unreadable ZIP member.');
    }
    while (!feof($stream)) {
        if (fread($stream, 8192) === false) {
            fclose($stream);
            throw new RuntimeException('The git archive contains a damaged ZIP member.');
        }
    }
    fclose($stream);
}
$archiveCheck->close();

$probe = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
if ($probe === false) {
    throw new RuntimeException('Cannot reserve a loopback port for the Composer archive.');
}
$portName = stream_socket_get_name($probe, false);
fclose($probe);
$port = is_string($portName) ? (int) substr($portName, strrpos($portName, ':') + 1) : 0;
if ($port < 1) {
    throw new RuntimeException('Could not read the temporary HTTP port.');
}
$null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
$server = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $public], [0 => ['file', $null, 'r'], 1 => ['file', $null, 'w'], 2 => ['file', $null, 'w']], $pipes, $tempRoot);
if (!is_resource($server)) {
    throw new RuntimeException('Cannot start the temporary archive server.');
}
$url = 'http://127.0.0.1:' . $port . '/datagrid.zip';
$deadline = microtime(true) + 10;
while (@file_get_contents($url) === false) {
    if (microtime(true) >= $deadline) {
        throw new RuntimeException('Temporary Composer archive server did not start.');
    }
    usleep(100_000);
}

$manifest = json_decode((string) file_get_contents($root . '/composer.json'), true, 32, JSON_THROW_ON_ERROR);
$package = [
    'name' => $manifest['name'],
    'version' => '0.1.1',
    'type' => $manifest['type'],
    'source' => ['type' => 'git', 'url' => 'https://github.com/gouveatech/datagrid.git', 'reference' => $gitReference],
    'dist' => ['type' => 'zip', 'url' => $url, 'reference' => $gitReference, 'shasum' => $archiveSha1],
    'require' => $manifest['require'],
    'autoload' => $manifest['autoload'],
];
$consumerManifest = [
    'name' => 'gouveatech/datagrid-consumer-check',
    'description' => 'Disposable consumer verification for the DataGrid package archive.',
    'type' => 'project',
    'license' => 'MIT',
    'repositories' => [['type' => 'package', 'package' => $package]],
    'require' => new stdClass(),
    'minimum-stability' => 'stable',
    'prefer-stable' => true,
    'config' => ['allow-plugins' => new stdClass(), 'platform-check' => true, 'secure-http' => false],
];
file_put_contents($consumer . '/composer.json', json_encode($consumerManifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

$configuredComposer = getenv('COMPOSER_BINARY');
$configuredComposer = is_string($configuredComposer) && $configuredComposer !== '' ? $configuredComposer : null;
$composerCommand = ['composer'];
if (PHP_OS_FAMILY === 'Windows') {
    if ($configuredComposer !== null && str_ends_with(strtolower($configuredComposer), '.phar')) {
        $composerCommand = [PHP_BINARY, $configuredComposer];
    } else {
        $composerBatch = $configuredComposer;
    }
    if ($composerCommand === ['composer'] && ($composerBatch === null || !str_ends_with(strtolower($composerBatch), '.bat'))) {
        $lookup = proc_open(['where.exe', 'composer.bat'], [1 => ['pipe', 'w'], 2 => ['file', 'NUL', 'w']], $pipes);
        if (!is_resource($lookup)) {
            throw new RuntimeException('Cannot locate the Windows Composer launcher.');
        }
        $matches = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        if (proc_close($lookup) !== 0 || !is_string($matches)) {
            throw new RuntimeException('The Windows Composer launcher was not found.');
        }
        $composerBatch = trim(strtok($matches, "\r\n") ?: '');
    }
    if ($composerCommand === ['composer']) {
        if (str_ends_with(strtolower((string) $composerBatch), '.bat')) {
            $composerCommand = [PHP_BINARY, dirname((string) $composerBatch) . DIRECTORY_SEPARATOR . 'composer.phar'];
        } elseif ($configuredComposer !== null) {
            $composerCommand = [$configuredComposer];
        } else {
            throw new RuntimeException('Cannot resolve the Windows Composer executable.');
        }
    }
} elseif ($configuredComposer !== null) {
    $composerCommand = [$configuredComposer];
}
$run = static function (array $arguments) use ($composerCommand, $consumer): string {
    $process = proc_open(array_merge($composerCommand, $arguments), [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $consumer);
    if (!is_resource($process)) {
        throw new RuntimeException('Could not start Composer.');
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $status = proc_close($process);
    if ($status !== 0) {
        throw new RuntimeException('Composer command failed (' . $status . '): ' . trim((string) $stdout . "\n" . (string) $stderr));
    }
    return trim((string) $stdout . (is_string($stderr) && $stderr !== '' ? "\n" . $stderr : ''));
};

echo $run(['require', 'gouveatech/datagrid:0.1.1', '--no-interaction', '--prefer-dist', '--no-progress']) . "\n";
echo $run(['validate', '--strict']) . "\n";
echo $run(['audit', '--no-interaction']) . "\n";
echo $run(['dump-autoload', '--classmap-authoritative', '--no-interaction']) . "\n";
$lock = json_decode((string) file_get_contents($consumer . '/composer.lock'), true, 64, JSON_THROW_ON_ERROR);
$resolved = null;
foreach (array_merge($lock['packages'] ?? [], $lock['packages-dev'] ?? []) as $lockedPackage) {
    if (($lockedPackage['name'] ?? null) === 'gouveatech/datagrid') {
        $resolved = $lockedPackage;
        break;
    }
}
if (!is_array($resolved) || ($resolved['version'] ?? null) !== '0.1.1'
    || ($resolved['source']['reference'] ?? null) !== $gitReference
    || ($resolved['dist']['reference'] ?? null) !== $gitReference
    || ($resolved['dist']['shasum'] ?? null) !== $archiveSha1
) {
    throw new RuntimeException('The isolated consumer did not resolve the git archive and matching source/dist reference.');
}
foreach (['phpunit/phpunit', 'phpstan/phpstan', 'gouveatech/i18n', 'gouveatech/ui-live', 'gouveatech/authorization', 'gouveatech/multitenant', 'gouveatech/money', 'gouveatech/security'] as $devPackage) {
    foreach (array_merge($lock['packages'] ?? [], $lock['packages-dev'] ?? []) as $lockedPackage) {
        if (($lockedPackage['name'] ?? null) === $devPackage) {
            throw new RuntimeException('Development-only dependency entered the minimal consumer: ' . $devPackage);
        }
    }
}
file_put_contents($consumer . '/smoke.php', <<<'PHP'
<?php
require __DIR__ . '/vendor/autoload.php';
$definition = (new \GouveaTech\DataGrid\GridBuilder('consumer', 'Consumer smoke'))
    ->locale('pt-BR')
    ->column('name', 'Name', 'name')
    ->build();
$grid = new \GouveaTech\DataGrid\DataGrid($definition, new \GouveaTech\DataGrid\ArrayDataSource([['id' => 1, 'name' => 'Synthetic']]));
$html = (string) $grid->render();
if (!str_contains($html, 'Synthetic') || !str_contains($html, 'Buscar Consumer smoke') || !str_contains($html, 'Linhas por página') || !class_exists(\GouveaTech\DataLayer\Page::class)) {
    throw new RuntimeException('Minimal consumer autoload or render smoke failed.');
}
$legacy = (new \GouveaTech\DataGrid\DataGrid(
    (new \GouveaTech\DataGrid\GridBuilder('legacy', 'Legacy smoke'))->column('name', 'Name', 'name')->build(),
    new \GouveaTech\DataGrid\ArrayDataSource([]),
))->render();
if (!str_contains((string) $legacy, 'Rows per page') || !str_contains((string) $legacy, 'No records match this view.')) {
    throw new RuntimeException('The default English compatibility smoke failed.');
}
echo "minimal Composer consumer OK\n";
PHP);
require $consumer . '/smoke.php';
$installedPackage = $consumer . '/vendor/gouveatech/datagrid';
$expectedPackage = $tempRoot . DIRECTORY_SEPARATOR . 'expected-package';
if (!mkdir($expectedPackage, 0700) && !is_dir($expectedPackage)) {
    throw new RuntimeException('Cannot create the archive integrity comparison directory.');
}
$extract = new ZipArchive();
if ($extract->open($archivePath, ZipArchive::CHECKCONS) !== true || !$extract->extractTo($expectedPackage)) {
    throw new RuntimeException('The candidate archive could not be extracted for integrity comparison.');
}
$extract->close();
$fileHashes = static function (string $directory): array {
    $hashes = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        if ($file instanceof SplFileInfo && $file->isFile()) {
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($directory) + 1));
            $hash = hash_file('sha256', $file->getPathname());
            if (!is_string($hash)) {
                throw new RuntimeException('Cannot hash an extracted candidate file.');
            }
            $hashes[$relative] = $hash;
        }
    }
    ksort($hashes);
    return $hashes;
};
if ($fileHashes($expectedPackage) !== $fileHashes($installedPackage)) {
    throw new RuntimeException('Composer-installed files do not match the verified git archive contents.');
}
if (is_dir($installedPackage . '/tests') || is_dir($installedPackage . '/scripts') || is_dir($installedPackage . '/.github') || is_dir($installedPackage . '/docs/mission')) {
    throw new RuntimeException('Export-ignored development files were present in the consumer installation.');
}
printf("candidate source.reference: %s\ncandidate dist.reference: %s\narchive files: %d\narchive SHA-256: %s\n", $gitReference, $gitReference, $archiveFiles, $archiveSha);
