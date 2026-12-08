<?php

declare(strict_types=1);

/**
 * Service Layer Modul Barista:
 * - Mengelola antrean pesanan harian (Menunggu, Diproses, Siap Diambil, Selesai)
 * - Validasi transisi status pesanan & broadcast event ORDER_STATUS_UPDATED
 * - Mengelola stok & ketersediaan menu serta broadcast event MENU_STOCK_UPDATED
 */
class BaristaService
{
    private const STATUS_MAP = [
        'menunggu' => 'Menunggu',
        'diproses' => 'Diproses',
        'siap diambil' => 'Siap Diambil',
        'selesai' => 'Selesai',
    ];

    private const ALLOWED_TRANSITIONS = [
        'Menunggu' => ['Diproses'],
        'Diproses' => ['Siap Diambil'],
        'Siap Diambil' => ['Selesai'],
        'Selesai' => [],
        'Dibatalkan' => [],
    ];

    private BaristaDao $baristaDao;
    private DetailTransaksiDao $detailDao;

    public function __construct(
        ?BaristaDao $baristaDao = null,
        ?DetailTransaksiDao $detailDao = null
    ) {
        $this->baristaDao = $baristaDao ?? new BaristaDao();
        $this->detailDao = $detailDao ?? new DetailTransaksiDao();
    }

    /**
     * Mengambil antrean pesanan hari ini (aktif FIFO & selesai terbaru dulu) beserta ringkasan status.
     *
     * @return array{
     *     activeOrders: array<int, array<string, mixed>>,
     *     completedOrders: array<int, array<string, mixed>>,
     *     summary: array{menunggu: int, diproses: int, siapDiambil: int, selesaiHariIni: int, totalAktif: int}
     * }
     */
    public function getAntreanHariIni(?string $statusFilter = null): array
    {
        $normalizedFilter = null;
        if ($statusFilter !== null && trim($statusFilter) !== '' && !in_array(strtolower(trim($statusFilter)), ['all', 'semua'], true)) {
            $normalizedFilter = $this->normalizeStatus($statusFilter);
        }

        $today = date('Y-m-d');
        $rows = $this->baristaDao->findAntreanByDateRange(
            $today . ' 00:00:00',
            $today . ' 23:59:59',
            $normalizedFilter
        );

        $txIds = array_map(static fn(array $row): int => (int) $row['id'], $rows);
        $detailsByTxId = $this->detailDao->findByTransactionIds($txIds);

        $activeOrders = [];
        $completedOrders = [];
        $summary = [
            'menunggu' => 0,
            'diproses' => 0,
            'siapDiambil' => 0,
            'selesaiHariIni' => 0,
            'totalAktif' => 0,
        ];

        foreach ($rows as $row) {
            $txId = (int) $row['id'];
            $dto = $this->mapOrderDto($row, $detailsByTxId[$txId] ?? []);
            $status = (string) $dto['status_pesanan'];

            if (strcasecmp($status, 'Selesai') === 0) {
                $summary['selesaiHariIni']++;
                $completedOrders[] = $dto;
            } elseif (strcasecmp($status, 'Dibatalkan') !== 0) {
                if (strcasecmp($status, 'Menunggu') === 0) {
                    $summary['menunggu']++;
                } elseif (strcasecmp($status, 'Siap Diambil') === 0) {
                    $summary['siapDiambil']++;
                } else {
                    $summary['diproses']++;
                }
                $summary['totalAktif']++;
                $activeOrders[] = $dto;
            }
        }

        usort($completedOrders, static function (array $a, array $b): int {
            $timeCmp = strcmp((string) ($b['updated_at'] ?? ''), (string) ($a['updated_at'] ?? ''));
            if ($timeCmp !== 0) {
                return $timeCmp;
            }
            return ((int) ($b['id'] ?? 0)) <=> ((int) ($a['id'] ?? 0));
        });

        return [
            'activeOrders' => $activeOrders,
            'completedOrders' => $completedOrders,
            'summary' => $summary,
        ];
    }

    /**
     * Memvalidasi transisi status pesanan, menyimpan ke database, dan mem-broadcast ORDER_STATUS_UPDATED.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function updateStatusPesanan(int|string $idOrKode, array $payload): array
    {
        $rawStatus = trim((string) (
            $payload['status_pesanan']
            ?? $payload['statusPesanan']
            ?? $payload['status']
            ?? ''
        ));

        if ($rawStatus === '') {
            throw new \InvalidArgumentException('Field status_pesanan wajib diisi.', 422);
        }

        $targetStatus = $this->normalizeStatus($rawStatus);

        $existing = $this->baristaDao->findOrderByIdOrKode($idOrKode);
        if ($existing === null) {
            throw new \RuntimeException('Pesanan tidak ditemukan.', 404);
        }

        $txId = (int) $existing['id'];
        $currentStatus = (string) ($existing['status_pesanan'] ?? 'Menunggu');

        if (strcasecmp($currentStatus, $targetStatus) === 0) {
            $details = $this->detailDao->findByTransactionId($txId);
            return $this->mapOrderDto($existing, $details);
        }

        $allowedNext = self::ALLOWED_TRANSITIONS[$currentStatus] ?? [];
        if (!in_array($targetStatus, $allowedNext, true)) {
            throw new \InvalidArgumentException(
                "Transisi status dari '{$currentStatus}' ke '{$targetStatus}' tidak diizinkan.",
                422
            );
        }

        $this->baristaDao->updateOrderStatus($txId, $targetStatus);

        $updatedRow = $this->baristaDao->findOrderByIdOrKode($txId);
        $details = $this->detailDao->findByTransactionId($txId);
        $dto = $this->mapOrderDto($updatedRow ?? $existing, $details);

        RealtimeNotifier::notify('ORDER_STATUS_UPDATED', $dto);

        return $dto;
    }

    /**
     * Mengambil daftar seluruh menu beserta stok & status tersedia.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getDaftarStok(?string $kategori = null, ?string $keyword = null): array
    {
        $rows = $this->baristaDao->findAllMenuStok($kategori, $keyword);
        return array_map(fn(array $row): array => $this->mapMenuStokDto($row), $rows);
    }

    /**
     * Memperbarui stok dan/atau status tersedia menu lalu mem-broadcast MENU_STOCK_UPDATED.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function updateMenuStok(int $menuId, array $payload): array
    {
        if ($menuId <= 0) {
            throw new \InvalidArgumentException('ID menu tidak valid.', 400);
        }

        $existing = $this->baristaDao->findMenuStokById($menuId);
        if ($existing === null) {
            throw new \RuntimeException('Menu tidak ditemukan.', 404);
        }

        $currentStok = (int) $existing['stok'];
        $currentTersedia = (int) $existing['tersedia'];

        $hasStok = array_key_exists('stok', $payload) && $payload['stok'] !== null && $payload['stok'] !== '';
        if ($hasStok) {
            $rawStok = $payload['stok'];
            if (is_bool($rawStok) || !is_numeric($rawStok) || (float) $rawStok != (int) $rawStok) {
                throw new \InvalidArgumentException('Nilai stok harus berupa bilangan bulat.', 422);
            }
            $newStok = (int) $rawStok;
            if ($newStok < 0) {
                throw new \InvalidArgumentException('Stok menu tidak boleh kurang dari 0.', 422);
            }
        } else {
            $newStok = $currentStok;
        }

        $hasTersedia = array_key_exists('tersedia', $payload) || array_key_exists('active', $payload);
        if ($hasTersedia) {
            $rawTersedia = array_key_exists('tersedia', $payload) ? $payload['tersedia'] : $payload['active'];
            $requestedTersedia = $this->parseBooleanFlag($rawTersedia) ? 1 : 0;

            if ($requestedTersedia === 1 && $newStok <= 0) {
                throw new \InvalidArgumentException(
                    'Stok menu masih 0. Tambahkan stok terlebih dahulu sebelum menandai menu Tersedia.',
                    422
                );
            }
            $newTersedia = $newStok <= 0 ? 0 : $requestedTersedia;
        } else {
            if ($newStok <= 0) {
                $newTersedia = 0;
            } elseif ($currentStok === 0 && $newStok > 0) {
                $newTersedia = 1;
            } else {
                $newTersedia = $currentTersedia;
            }
        }

        $this->baristaDao->updateMenuStok($menuId, $newStok, $newTersedia);

        $updated = $this->baristaDao->findMenuStokById($menuId);
        $dto = $this->mapMenuStokDto($updated ?? $existing);

        RealtimeNotifier::notify('MENU_STOCK_UPDATED', $dto);

        return $dto;
    }

    private function normalizeStatus(string $rawStatus): string
    {
        $key = strtolower(trim($rawStatus));
        if (isset(self::STATUS_MAP[$key])) {
            return self::STATUS_MAP[$key];
        }

        throw new \InvalidArgumentException(
            "Status pesanan '{$rawStatus}' tidak valid. Gunakan: Menunggu, Diproses, Siap Diambil, atau Selesai.",
            422
        );
    }

    private function parseBooleanFlag(mixed $raw): bool
    {
        if (is_bool($raw)) {
            return $raw;
        }
        if (is_int($raw) || is_float($raw)) {
            return (int) $raw === 1;
        }
        if (is_string($raw)) {
            $trimmed = strtolower(trim($raw));
            if (in_array($trimmed, ['1', 'true', 'yes', 'on', 'tersedia', 'aktif'], true)) {
                return true;
            }
            if (in_array($trimmed, ['0', 'false', 'no', 'off', 'habis', 'nonaktif'], true)) {
                return false;
            }
        }
        return filter_var($raw, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * @param array<string, mixed> $row
     * @param array<int, array<string, mixed>> $details
     * @return array<string, mixed>
     */
    private function mapOrderDto(array $row, array $details): array
    {
        $detailItems = [];
        $summaryParts = [];

        foreach ($details as $d) {
            $hargaSatuan = (int) round((float) $d['harga_satuan']);
            $qty = (int) $d['qty'];
            $subtotal = (int) round((float) $d['subtotal']);
            $catatanItem = $d['catatan_item'] !== null ? (string) $d['catatan_item'] : '';
            $namaMenu = (string) $d['nama_menu_snapshot'];
            $ukuran = (string) ($d['ukuran'] ?? 'Regular');
            $suhu = (string) ($d['suhu'] ?? 'Ice');

            $varian = ($suhu !== '' && $suhu !== '-') ? "{$ukuran} - {$suhu}" : $ukuran;
            $summaryParts[] = "{$qty}x {$namaMenu} ({$varian})";

            $detailItems[] = [
                'id' => (int) $d['id'],
                'transactionId' => (int) $d['transaction_id'],
                'menuId' => (int) $d['menu_id'],
                'kodeMenu' => $d['kode_menu'] !== null ? (string) $d['kode_menu'] : '',
                'nama' => $namaMenu,
                'namaMenu' => $namaMenu,
                'nama_menu_snapshot' => $namaMenu,
                'ukuran' => $ukuran,
                'suhu' => $suhu,
                'hargaSatuan' => $hargaSatuan,
                'qty' => $qty,
                'subtotal' => $subtotal,
                'catatan' => $catatanItem,
                'catatanItem' => $catatanItem,
                'catatan_item' => $catatanItem,
            ];
        }

        $txId = (int) $row['id'];
        $kodeTransaksi = (string) $row['kode_transaksi'];
        $statusPesanan = (string) $row['status_pesanan'];
        $tanggalTransaksi = (string) $row['tanggal_transaksi'];
        $isoWaktu = str_replace(' ', 'T', trim($tanggalTransaksi));
        $waktuMasuk = strlen($tanggalTransaksi) >= 16 ? substr($tanggalTransaksi, 11, 5) . ' WIB' : $tanggalTransaksi;
        $updatedAtRaw = (string) ($row['updated_at'] ?? $tanggalTransaksi);
        $updatedAtIso = str_replace(' ', 'T', trim($updatedAtRaw));

        $namaPelangganRaw = trim((string) ($row['nama_pelanggan'] ?? ''));
        $namaPelanggan = $namaPelangganRaw !== '' ? $namaPelangganRaw : 'Pelanggan Umum';
        $namaKasir = $row['nama_kasir'] !== null ? (string) $row['nama_kasir'] : 'Kasir';
        $usernameKasir = $row['username_kasir'] !== null ? (string) $row['username_kasir'] : 'kasir';
        $namaMetode = (string) $row['nama_metode'];
        $totalHarga = (int) round((float) $row['total_harga']);
        $catatan = $row['catatan'] !== null && trim((string) $row['catatan']) !== ''
            ? trim((string) $row['catatan'])
            : null;

        return [
            'id' => $txId,
            'transaction_id' => $txId,
            'transactionId' => $txId,
            'kode_transaksi' => $kodeTransaksi,
            'kodeTransaksi' => $kodeTransaksi,
            'noNota' => $kodeTransaksi,
            'nama_pelanggan' => $namaPelanggan,
            'namaPelanggan' => $namaPelanggan,
            'namaKasir' => $namaKasir,
            'usernameKasir' => $usernameKasir,
            'metodePembayaran' => $namaMetode,
            'total_item' => (int) $row['total_item'],
            'totalItem' => (int) $row['total_item'],
            'total_harga' => $totalHarga,
            'totalHarga' => $totalHarga,
            'totalBayar' => $totalHarga,
            'status_pesanan' => $statusPesanan,
            'statusPesanan' => $statusPesanan,
            'status' => $statusPesanan,
            'statusPembuatan' => $statusPesanan,
            'catatan' => $catatan,
            'tanggal_transaksi' => $tanggalTransaksi,
            'tanggalTransaksi' => $tanggalTransaksi,
            'waktu' => $isoWaktu,
            'waktuMasuk' => $waktuMasuk,
            'updated_at' => $updatedAtRaw,
            'updatedAt' => $updatedAtIso,
            'ringkasanItem' => implode(', ', $summaryParts),
            'detailItems' => $detailItems,
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function mapMenuStokDto(array $row): array
    {
        $menuId = (int) $row['id'];
        $hargaRegular = (int) round((float) $row['harga']);
        $hargaLarge = (int) round((float) ($row['harga_large'] ?? 0));
        $stok = (int) $row['stok'];
        $tersediaInt = (int) $row['tersedia'];
        $updatedAtRaw = (string) ($row['updated_at'] ?? '');

        return [
            'id' => (string) $menuId,
            'menu_id' => $menuId,
            'menuId' => $menuId,
            'kode_menu' => (string) $row['kode_menu'],
            'kodeMenu' => (string) $row['kode_menu'],
            'idKategori' => (int) $row['kategori_id'],
            'kategori_id' => (int) $row['kategori_id'],
            'kategori' => (string) $row['nama_kategori'],
            'nama_kategori' => (string) $row['nama_kategori'],
            'minuman' => ((int) ($row['is_minuman'] ?? 1)) === 1,
            'nama_menu' => (string) $row['nama_menu'],
            'namaMenu' => (string) $row['nama_menu'],
            'harga' => $hargaRegular,
            'hargaRegular' => $hargaRegular,
            'harga_large' => $hargaLarge,
            'hargaLarge' => $hargaLarge,
            'stok' => $stok,
            'tersedia' => $tersediaInt,
            'active' => $tersediaInt === 1,
            'deskripsi' => $row['deskripsi'] !== null ? (string) $row['deskripsi'] : '',
            'updated_at' => $updatedAtRaw,
            'updatedAt' => $updatedAtRaw !== '' ? str_replace(' ', 'T', trim($updatedAtRaw)) : '',
        ];
    }
}
