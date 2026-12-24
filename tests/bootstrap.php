<?php

declare(strict_types=1);

$rootAutoload = dirname(__DIR__) . '/vendor/autoload.php';
if (is_file($rootAutoload)) {
    require $rootAutoload;
} else {
    $workspaceAutoload = dirname(__DIR__, 2) . '/vendor/autoload.php';
    if (is_file($workspaceAutoload)) {
        require $workspaceAutoload;
    }
    spl_autoload_register(static function (string $class): void {
        $prefixes = [
            'GouveaTech\\DataGrid\\' => dirname(__DIR__) . '/src/',
            'GouveaTech\\DataLayer\\' => dirname(__DIR__, 2) . '/datalayer/src/',
            'GouveaTech\\Ui\\' => dirname(__DIR__, 2) . '/ui/src/',
            'GouveaTech\\UiLive\\' => dirname(__DIR__, 2) . '/ui-live/src/',
            'GouveaTech\\Security\\' => dirname(__DIR__, 2) . '/security/src/',
        ];
        foreach ($prefixes as $prefix => $path) {
            if (str_starts_with($class, $prefix)) {
                $file = $path . str_replace('\\', DIRECTORY_SEPARATOR, substr($class, strlen($prefix))) . '.php';
                if (is_file($file)) {
                    require $file;
                }
                return;
            }
        }
    });
}
