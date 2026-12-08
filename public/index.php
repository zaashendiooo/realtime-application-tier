<?php

declare(strict_types=1);

ini_set('display_errors', '0');
date_default_timezone_set('Asia/Jakarta');

define('ROOT_PATH', dirname(__DIR__));
define('APP_PATH', ROOT_PATH . DIRECTORY_SEPARATOR . 'app');

// Header CORS & JSON default untuk komunikasi Desktop Client Java Swing / HTTP Client
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With, X-HTTP-Method-Override, X-User-Role, X-User-Id');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

/**
 * Autoloader dinamis berbasis pemindaian rekursif folder app/.
 * Mendukung penambahan file baru di app/models/{barista,manager}/,
 * app/services/{barista,manager}/, dan app/controllers/{barista,manager}/ tanpa edit ulang.
 */
spl_autoload_register(static function (string $className): void {
    static $classMap = null;

    if ($classMap === null) {
        $classMap = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(APP_PATH, FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if ($file instanceof SplFileInfo && $file->isFile() && strtolower($file->getExtension()) === 'php') {
                $baseName = $file->getBasename('.php');
                $classMap[$baseName] = $file->getPathname();
            }
        }
    }

    $shortName = $className;
    if (str_contains($className, '\\')) {
        $parts = explode('\\', $className);
        $shortName = end($parts);
    }

    if (isset($classMap[$shortName]) && is_file($classMap[$shortName])) {
        require_once $classMap[$shortName];
    }
});

// Muat Config sejak awal agar seluruh layer dan error handler mengetahui flag DEBUG_MODE
require_once APP_PATH . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'Config.php';

// Konversi PHP warning/notice menjadi ErrorException agar tertangani rapi sebagai JSON
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }

    throw new \ErrorException($message, 500, $severity, $file, $line);
});

// Global JSON Exception Handler
set_exception_handler(static function (\Throwable $e): void {
    $rawCode = (int) $e->getCode();
    $httpStatus = ($rawCode >= 400 && $rawCode <= 599) ? $rawCode : 500;

    if ($e instanceof \PDOException && $httpStatus === 500) {
        $message = Config::$DEBUG_MODE
            ? 'Kesalahan database: ' . $e->getMessage()
            : 'Terjadi kesalahan pada server database.';
    } else {
        $message = $e->getMessage() !== '' ? $e->getMessage() : 'Terjadi kesalahan internal server.';
    }

    $payload = [
        'success' => false,
        'status' => 'error',
        'message' => $message,
    ];

    if (Config::$DEBUG_MODE && $httpStatus >= 500) {
        $payload['debug'] = [
            'exception' => get_class($e),
            'detail' => $e->getMessage(),
            'file' => basename($e->getFile()),
            'line' => $e->getLine(),
        ];
    }

    if (!headers_sent()) {
        http_response_code($httpStatus);
        header('Content-Type: application/json; charset=utf-8');
    }

    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
});

$app = new App();
$app->run();
