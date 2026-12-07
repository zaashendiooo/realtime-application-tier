<?php

declare(strict_types=1);

/**
 * Skrip pengujian otomatis endpoint Auth, Menu, Kategori, Metode Pembayaran, dan Transaksi.
 *
 * Penggunaan:
 *   php test-kasir-api.php
 *   php test-kasir-api.php --base-url=http://127.0.0.1:8000
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Skrip ini dijalankan via CLI.\n";
    exit(1);
}

$options = getopt('', ['base-url::']);
$customBaseUrl = isset($options['base-url']) ? rtrim((string) $options['base-url'], '/') : null;

$serverProc = null;
$baseUrl = $customBaseUrl ?? 'http://127.0.0.1:18080';

if ($customBaseUrl === null) {
    $cmd = sprintf(
        'php -S 127.0.0.1:18080 -t %s %s',
        escapeshellarg(__DIR__ . DIRECTORY_SEPARATOR . 'public'),
        escapeshellarg(__DIR__ . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'router.php')
    );

    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];

    $serverProc = proc_open($cmd, $descriptors, $pipes, __DIR__);
    if (!is_resource($serverProc)) {
        fwrite(STDERR, "[ERROR] Gagal menjalankan PHP built-in server untuk pengujian.\n");
        exit(1);
    }

    // Tunggu server siap menerima koneksi
    $ready = false;
    for ($i = 0; $i < 25; $i++) {
        usleep(100000);
        $sock = @fsockopen('127.0.0.1', 18080, $errno, $errstr, 0.5);
        if ($sock !== false) {
            fclose($sock);
            $ready = true;
            break;
        }
    }

    if (!$ready) {
        proc_terminate($serverProc);
        fwrite(STDERR, "[ERROR] Built-in PHP server tidak merespons di 127.0.0.1:18080.\n");
        exit(1);
    }
}

$passed = 0;
$failed = 0;

/**
 * Mengirim HTTP request JSON ke endpoint target.
 *
 * @return array{status: int, body: array<string, mixed>, raw: string, timeMs: float}
 */
function httpRequest(string $method, string $url, ?array $payload = null): array
{
    $start = microtime(true);

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Accept: application/json',
        ]);

        if ($payload !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload, JSON_UNESCAPED_UNICODE));
        }

        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            throw new \RuntimeException("HTTP request gagal: {$err}");
        }
    } else {
        $opts = [
            'http' => [
                'method' => $method,
                'header' => "Content-Type: application/json\r\nAccept: application/json\r\n",
                'ignore_errors' => true,
                'timeout' => 15,
            ],
        ];

        if ($payload !== null) {
            $opts['http']['content'] = json_encode($payload, JSON_UNESCAPED_UNICODE);
        }

        $raw = file_get_contents($url, false, stream_context_create($opts));
        $status = 0;
        if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
            $status = (int) $m[1];
        }
        if ($raw === false) {
            throw new \RuntimeException("HTTP request gagal ke {$url}");
        }
    }

    $decoded = json_decode($raw, true);
    return [
        'status' => $status,
        'body' => is_array($decoded) ? $decoded : [],
        'raw' => $raw,
        'timeMs' => round((microtime(true) - $start) * 1000, 2),
    ];
}

function assertTest(string $label, bool $condition, string $detail = ''): void
{
    global $passed, $failed;

    if ($condition) {
        $passed++;
        echo "[PASS] {$label}" . ($detail !== '' ? " ({$detail})" : '') . "\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}" . ($detail !== '' ? " -> {$detail}" : '') . "\n";
    }
}

echo "=== Pengujian Endpoint ComPOS Kasir API ===\n";
echo "Base URL: {$baseUrl}\n\n";

try {
    // 1. Health Check
    $res = httpRequest('GET', "{$baseUrl}/api");
    assertTest('GET /api health check', $res['status'] === 200 && ($res['body']['success'] ?? false) === true, "{$res['timeMs']}ms");

    // 2. Auth Login (kasir, barista, manager + invalid password)
    foreach ([['kasir', 'kasir123'], ['barista', 'barista123'], ['manager', 'manager123']] as [$u, $p]) {
        $loginRes = httpRequest('POST', "{$baseUrl}/api/auth/login", ['username' => $u, 'password' => $p]);
        $ok = $loginRes['status'] === 200
            && ($loginRes['body']['success'] ?? false) === true
            && (($loginRes['body']['data']['role'] ?? '') === strtoupper($u));
        assertTest("POST /api/auth/login ({$u})", $ok, "HTTP {$loginRes['status']}");
    }

    $badLogin = httpRequest('POST', "{$baseUrl}/api/auth/login", ['username' => 'kasir', 'password' => 'salah']);
    assertTest('POST /api/auth/login invalid password -> 401', $badLogin['status'] === 401, "HTTP {$badLogin['status']}");

    // 3. Kategori & Metode Pembayaran
    $katRes = httpRequest('GET', "{$baseUrl}/api/kategori");
    assertTest('GET /api/kategori (4 kategori)', $katRes['status'] === 200 && count($katRes['body']['data'] ?? []) === 4);

    $metodeRes = httpRequest('GET', "{$baseUrl}/api/metode-pembayaran");
    assertTest('GET /api/metode-pembayaran (2 metode)', $metodeRes['status'] === 200 && count($metodeRes['body']['data'] ?? []) === 2);

    // 4. Menu + Filter + Detail
    $menuAll = httpRequest('GET', "{$baseUrl}/api/menu");
    assertTest('GET /api/menu (12 menu)', $menuAll['status'] === 200 && count($menuAll['body']['data'] ?? []) === 12);

    $menuCoffee = httpRequest('GET', "{$baseUrl}/api/menu?kategori=Coffee&q=Mantan");
    assertTest('GET /api/menu?kategori=Coffee&q=Mantan', $menuCoffee['status'] === 200 && count($menuCoffee['body']['data'] ?? []) === 1);

    $menuOne = httpRequest('GET', "{$baseUrl}/api/menu/1");
    $initialStock = (int) ($menuOne['body']['data']['stok'] ?? 0);
    assertTest('GET /api/menu/1', $menuOne['status'] === 200 && $initialStock > 0, "stok awal: {$initialStock}");

    // 5. POST /api/transaksi (Validasi bayar kurang -> 422, stok kurang -> 409, sukses Tunai -> 201)
    $kurangBayar = httpRequest('POST', "{$baseUrl}/api/transaksi", [
        'userId' => 1,
        'metodePembayaran' => 'Tunai',
        'jumlahBayar' => 5000,
        'detailItems' => [['menuId' => 1, 'qty' => 1]],
    ]);
    assertTest('POST /api/transaksi bayar kurang -> 422', $kurangBayar['status'] === 422, "HTTP {$kurangBayar['status']}");

    $stokLebih = httpRequest('POST', "{$baseUrl}/api/transaksi", [
        'userId' => 1,
        'metodePembayaran' => 'QRIS',
        'detailItems' => [['menuId' => 1, 'qty' => $initialStock + 100]],
    ]);
    assertTest('POST /api/transaksi stok tidak cukup -> 409', $stokLebih['status'] === 409, "HTTP {$stokLebih['status']}");

    $createTx = httpRequest('POST', "{$baseUrl}/api/transaksi", [
        'userId' => 1,
        'metodePembayaran' => 'Tunai',
        'namaPelanggan' => 'Integration Test',
        'uangDiterima' => 100000,
        'catatan' => 'Pengujian otomatis',
        'detailItems' => [
            ['kodeMenu' => 'KK-CF-001', 'ukuran' => 'Regular', 'suhu' => 'Ice', 'qty' => 2, 'catatan' => 'Less ice'],
            ['kodeMenu' => 'KK-FD-001', 'ukuran' => 'Standard', 'suhu' => '-', 'qty' => 1],
        ],
    ]);
    $createdId = (int) ($createTx['body']['data']['id'] ?? 0);
    $createdKode = (string) ($createTx['body']['data']['kodeTransaksi'] ?? '');
    $createdTotal = (int) ($createTx['body']['data']['totalBayar'] ?? 0);
    $createdChange = (int) ($createTx['body']['data']['kembalian'] ?? -1);
    assertTest(
        'POST /api/transaksi Tunai atomik (2x18k + 1x9k = 45k, kembalian 55k)',
        $createTx['status'] === 201 && $createdId > 0 && $createdTotal === 45000 && $createdChange === 55000,
        "ID {$createdId}, {$createdKode}"
    );

    // Pastikan stok berkurang 2
    $menuAfterCreate = httpRequest('GET', "{$baseUrl}/api/menu/1");
    $stockAfterCreate = (int) ($menuAfterCreate['body']['data']['stok'] ?? -1);
    assertTest('Stok menu #1 berkurang atomik (-2)', $stockAfterCreate === ($initialStock - 2), "{$initialStock} -> {$stockAfterCreate}");

    // 6. GET /api/transaksi (Pagination + Filter, format ApiResponse<TransaksiPageResponse>)
    $listTx = httpRequest('GET', "{$baseUrl}/api/transaksi?page=1&limit=15");
    $pageData = $listTx['body']['data'] ?? [];
    $hasPageStructure = isset($pageData['items'], $pageData['totalItems'], $pageData['currentPage'], $pageData['totalPages'], $pageData['pageSize']);
    $firstHasDetails = isset($pageData['items'][0]['detailItems']);
    assertTest(
        'GET /api/transaksi?page=1&limit=15 (TransaksiPageResponse)',
        $listTx['status'] === 200 && $hasPageStructure && $firstHasDetails,
        "{$listTx['timeMs']}ms, totalItems=" . ($pageData['totalItems'] ?? 0)
    );

    if ($createdKode !== '') {
        $filterNota = httpRequest('GET', "{$baseUrl}/api/transaksi?no_nota=" . urlencode($createdKode));
        assertTest(
            'GET /api/transaksi?no_nota= filter',
            $filterNota['status'] === 200 && count($filterNota['body']['data']['items'] ?? []) >= 1,
            "{$filterNota['timeMs']}ms"
        );
    }

    // 7. GET /api/transaksi/{id} (by ID dan by Kode)
    if ($createdId > 0) {
        $getById = httpRequest('GET', "{$baseUrl}/api/transaksi/{$createdId}");
        assertTest('GET /api/transaksi/{id} by ID', $getById['status'] === 200 && count($getById['body']['data']['detailItems'] ?? []) === 2);

        $getByKode = httpRequest('GET', "{$baseUrl}/api/transaksi/{$createdKode}");
        assertTest('GET /api/transaksi/{kode}', $getByKode['status'] === 200 && ((int) ($getByKode['body']['data']['id'] ?? 0)) === $createdId);

        // 8. PUT /api/transaksi/{id}
        $updateTx = httpRequest('PUT', "{$baseUrl}/api/transaksi/{$createdId}", [
            'namaPelanggan' => 'Integration Test Updated',
            'statusPesanan' => 'Selesai',
            'catatan' => 'Updated via test',
        ]);
        assertTest(
            'PUT /api/transaksi/{id}',
            $updateTx['status'] === 200 && ($updateTx['body']['data']['statusPesanan'] ?? '') === 'Selesai'
        );

        // 9. DELETE /api/transaksi/{id} + verifikasi stok kembali
        $deleteTx = httpRequest('DELETE', "{$baseUrl}/api/transaksi/{$createdId}");
        assertTest('DELETE /api/transaksi/{id}', $deleteTx['status'] === 200 && ($deleteTx['body']['data']['deleted'] ?? false) === true);

        $menuAfterDelete = httpRequest('GET', "{$baseUrl}/api/menu/1");
        $stockAfterDelete = (int) ($menuAfterDelete['body']['data']['stok'] ?? -1);
        assertTest('Stok menu #1 pulih setelah DELETE (+2)', $stockAfterDelete === $initialStock, "{$stockAfterCreate} -> {$stockAfterDelete}");
    }
} catch (\Throwable $e) {
    $failed++;
    fwrite(STDERR, "[ERROR] " . $e->getMessage() . "\n");
} finally {
    if ($serverProc !== null) {
        proc_terminate($serverProc);
        proc_close($serverProc);
    }
}

echo "\n=== Ringkasan Pengujian ===\n";
echo "Lulus : {$passed}\n";
echo "Gagal : {$failed}\n";

exit($failed === 0 ? 0 : 1);
