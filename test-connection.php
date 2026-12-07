<?php

declare(strict_types=1);

/**
 * Skrip diagnostik koneksi MySQL PDO dan ringkasan jumlah baris seluruh tabel `compos_db`.
 * Dapat dijalankan via CLI (`php test-connection.php`) atau browser.
 */

require_once __DIR__ . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'Config.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'Database.php';

$isCli = PHP_SAPI === 'cli';
$tables = [
    'role',
    'users',
    'kategori',
    'metode_pembayaran',
    'menus',
    'transactions',
    'transaction_details',
];

$result = [
    'success' => false,
    'app' => Config::$APP_NAME,
    'database' => [
        'host' => Config::$DB_HOST,
        'port' => Config::$DB_PORT,
        'name' => Config::$DB_NAME,
        'user' => Config::$DB_USER,
        'charset' => Config::$DB_CHARSET,
    ],
    'mysqlVersion' => null,
    'tables' => [],
    'error' => null,
];

try {
    $pdo = Database::getInstance()->getConnection();
    $result['mysqlVersion'] = (string) $pdo->query('SELECT VERSION()')->fetchColumn();

    foreach ($tables as $table) {
        $stmt = $pdo->query("SELECT COUNT(*) FROM `{$table}`");
        $result['tables'][$table] = (int) $stmt->fetchColumn();
    }

    $result['success'] = true;
} catch (\Throwable $e) {
    $result['error'] = $e->getMessage();
}

if ($isCli) {
    echo "=== ComPOS Database Connection Diagnostics ===\n";
    echo "Host     : " . Config::$DB_HOST . ":" . Config::$DB_PORT . "\n";
    echo "Database : " . Config::$DB_NAME . "\n";
    echo "User     : " . Config::$DB_USER . "\n";

    if ($result['success']) {
        echo "Status   : TERHUBUNG (MySQL " . $result['mysqlVersion'] . ")\n\n";
        echo "Ringkasan Baris Tabel:\n";
        foreach ($result['tables'] as $table => $count) {
            echo sprintf("  - %-22s : %s baris\n", $table, number_format($count));
        }
        exit(0);
    }

    fwrite(STDERR, "Status   : GAGAL\n");
    fwrite(STDERR, "Error    : " . $result['error'] . "\n");
    fwrite(STDERR, "Saran    : Pastikan MySQL aktif dan database/compos_db.sql sudah di-import.\n");
    exit(1);
}

header('Content-Type: application/json; charset=utf-8');
http_response_code($result['success'] ? 200 : 500);
echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
