<?php

declare(strict_types=1);

/**
 * Service Layer untuk transaksi kasir:
 * - Server-side pagination 500.000+ data dengan filter terindeks
 * - Kalkulasi harga/total/kembalian di sisi server (anti manipulasi client)
 * - Transaksi atomik PDO dengan lock stok SELECT ... FOR UPDATE
 * - Mapping DTO Transaksi & DetailItem
 */
class TransaksiService
{
    private const STATUS_MAP = [
        'menunggu' => 'Menunggu',
        'diproses' => 'Diproses',
        'siap diambil' => 'Siap Diambil',
        'selesai' => 'Selesai',
        'dibatalkan' => 'Dibatalkan',
    ];

    private TransaksiDao $transaksiDao;
    private DetailTransaksiDao $detailDao;
    private MenuDao $menuDao;
    private MetodePembayaranDao $metodeDao;
    private UserDao $userDao;

    public function __construct(
        ?TransaksiDao $transaksiDao = null,
        ?DetailTransaksiDao $detailDao = null,
        ?MenuDao $menuDao = null,
        ?MetodePembayaranDao $metodeDao = null,
        ?UserDao $userDao = null
    ) {
        $this->transaksiDao = $transaksiDao ?? new TransaksiDao();
        $this->detailDao = $detailDao ?? new DetailTransaksiDao();
        $this->menuDao = $menuDao ?? new MenuDao();
        $this->metodeDao = $metodeDao ?? new MetodePembayaranDao();
        $this->userDao = $userDao ?? new UserDao();
    }

    /**
     * Mengambil riwayat transaksi terpaginasi beserta detailItems per transaksi.
     *
     * @param array<string, mixed> $query
     * @return array{data: array<int, array<string, mixed>>, pagination: array<string, mixed>}
     */
    public function getPaginated(array $query): array
    {
        $page = max(1, (int) ($query['page'] ?? ($query['currentPage'] ?? 1)));
        $limit = min(
            Config::$MAX_PAGE_LIMIT,
            max(1, (int) ($query['limit'] ?? ($query['pageSize'] ?? Config::$DEFAULT_PAGE_LIMIT)))
        );

        $noNota = trim((string) (
            $query['q']
            ?? ($query['search']
                ?? ($query['no_nota']
                    ?? ($query['noNota']
                        ?? ($query['kode_transaksi'] ?? ''))))
        ));
        $metodeRaw = trim((string) ($query['metode'] ?? ($query['metodePembayaran'] ?? ($query['metode_pembayaran'] ?? ''))));
        $dari = $this->normalizeDateFilterInput(trim((string) ($query['dari'] ?? ($query['startDate'] ?? ''))));
        $sampai = $this->normalizeDateFilterInput(trim((string) ($query['sampai'] ?? ($query['endDate'] ?? ''))));

        if ($dari !== '' && !$this->isValidDateFilter($dari)) {
            throw new \InvalidArgumentException('Format parameter tanggal "dari" tidak valid (gunakan YYYY-MM-DD).', 422);
        }

        if ($sampai !== '' && !$this->isValidDateFilter($sampai)) {
            throw new \InvalidArgumentException('Format parameter tanggal "sampai" tidak valid (gunakan YYYY-MM-DD).', 422);
        }

        $daoFilters = [
            'no_nota' => $noNota,
            'search' => $noNota,
            'dari' => $dari,
            'sampai' => $sampai,
        ];

        if ($metodeRaw !== '' && !in_array(strtolower($metodeRaw), ['semua', 'all'], true)) {
            $metodeId = $this->resolveMetodeFilterId($metodeRaw);
            if ($metodeId === null) {
                return [
                    'data' => $this->buildPageData([], $page, $limit, 0),
                    'pagination' => $this->buildPaginationMeta($page, $limit, 0),
                ];
            }
            $daoFilters['metode_pembayaran_id'] = $metodeId;
        }

        $totalRows = $this->transaksiDao->countFiltered($daoFilters);
        $rows = $totalRows > 0 ? $this->transaksiDao->findPaginated($page, $limit, $daoFilters) : [];

        $txIds = array_map(static fn(array $row): int => (int) $row['id'], $rows);
        $detailsByTxId = $this->detailDao->findByTransactionIds($txIds);

        $mapped = [];
        foreach ($rows as $row) {
            $txId = (int) $row['id'];
            $mapped[] = $this->mapTransaksiDto($row, $detailsByTxId[$txId] ?? []);
        }

        return [
            'data' => $this->buildPageData($mapped, $page, $limit, $totalRows),
            'pagination' => $this->buildPaginationMeta($page, $limit, $totalRows),
        ];
    }

    /**
     * Mengambil 1 transaksi beserta detailItems berdasarkan ID atau kode_transaksi.
     *
     * @return array<string, mixed>
     */
    public function getByIdOrKode(int|string $idOrKode): array
    {
        $row = $this->transaksiDao->findByIdOrKode($idOrKode);
        if ($row === null) {
            throw new \RuntimeException('Transaksi tidak ditemukan.', 404);
        }

        $details = $this->detailDao->findByTransactionId((int) $row['id']);
        return $this->mapTransaksiDto($row, $details);
    }

    /**
     * Menyimpan transaksi baru secara atomik (lock stok, hitung ulang harga, insert header + detail, potong stok).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function create(array $payload): array
    {
        $rawItems = $payload['detailItems']
            ?? $payload['items']
            ?? $payload['detail_items']
            ?? $payload['details']
            ?? null;

        if (!is_array($rawItems) || empty($rawItems)) {
            throw new \InvalidArgumentException('Daftar item pesanan (detailItems) wajib diisi dan tidak boleh kosong.', 422);
        }

        $parsedItems = $this->parseRequestedItems($rawItems);
        $metodeRow = $this->resolveActiveMetode($payload);
        $userId = $this->resolveUserId($payload);

        $namaPelanggan = $this->normalizeNamaPelanggan(
            $payload['namaPelanggan'] ?? ($payload['nama_pelanggan'] ?? null)
        );

        $catatanRaw = $payload['catatan'] ?? null;
        $catatan = ($catatanRaw !== null && trim((string) $catatanRaw) !== '') ? trim((string) $catatanRaw) : null;

        $rawStatus = trim((string) ($payload['statusPesanan'] ?? ($payload['status_pesanan'] ?? ($payload['status'] ?? ''))));
        $statusPesanan = ($rawStatus === '' || strcasecmp($rawStatus, 'Diproses') === 0)
            ? 'Menunggu'
            : $this->normalizeStatus($rawStatus);

        $rawBayar = $payload['jumlahBayar']
            ?? $payload['jumlah_bayar']
            ?? $payload['uangDiterima']
            ?? $payload['uang_diterima']
            ?? $payload['uangBayar']
            ?? $payload['uang_bayar']
            ?? $payload['bayar']
            ?? $payload['nominalBayar']
            ?? null;

        $explicitKode = trim((string) ($payload['kodeTransaksi'] ?? ($payload['kode_transaksi'] ?? '')));
        $clientNoNota = trim((string) ($payload['noNota'] ?? ($payload['no_nota'] ?? '')));

        $this->transaksiDao->beginTransaction();

        try {
            $lockedMenus = $this->menuDao->findByIdsForUpdate(array_keys($parsedItems['qtyByMenuId']));
            $computed = $this->validateAndComputeItems($parsedItems['items'], $parsedItems['qtyByMenuId'], $lockedMenus);

            $payment = $this->validateAndComputePayment(
                (string) $metodeRow['nama_metode'],
                $computed['totalHarga'],
                $rawBayar
            );

            if ($explicitKode !== '') {
                if ($this->transaksiDao->existsByKode($explicitKode)) {
                    throw new \RuntimeException("Kode transaksi '{$explicitKode}' sudah digunakan.", 409);
                }
                $kodeTransaksi = $explicitKode;
            } elseif ($clientNoNota !== '' && !$this->transaksiDao->existsByKode($clientNoNota)) {
                $kodeTransaksi = $clientNoNota;
            } else {
                $kodeTransaksi = $this->transaksiDao->generateKodeTransaksi();
            }

            $txId = $this->transaksiDao->insert([
                'kode_transaksi' => $kodeTransaksi,
                'user_id' => $userId,
                'metode_pembayaran_id' => (int) $metodeRow['id'],
                'nama_pelanggan' => $namaPelanggan,
                'total_item' => $computed['totalItem'],
                'total_harga' => $computed['totalHarga'],
                'jumlah_bayar' => $payment['jumlahBayar'],
                'kembalian' => $payment['kembalian'],
                'status_pesanan' => $statusPesanan,
                'catatan' => $catatan,
                'tanggal_transaksi' => date('Y-m-d H:i:s'),
            ]);

            $this->detailDao->insertBatch($txId, $computed['details']);

            if (strcasecmp($statusPesanan, 'Dibatalkan') !== 0) {
                foreach ($parsedItems['qtyByMenuId'] as $menuId => $qty) {
                    if (!$this->menuDao->deductStock($menuId, $qty)) {
                        throw new \RuntimeException("Gagal mengurangi stok menu ID {$menuId}.", 409);
                    }
                }
            }

            $this->transaksiDao->commit();
        } catch (\Throwable $e) {
            if ($this->transaksiDao->inTransaction()) {
                $this->transaksiDao->rollBack();
            }
            throw $e;
        }

        $created = $this->getByIdOrKode($txId);
        RealtimeNotifier::notify('TRANSAKSI_BARU', $created);

        return $created;
    }

    /**
     * Memperbarui transaksi secara atomik (header dan/atau daftar item beserta penyesuaian stok).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function update(int|string $idOrKode, array $payload): array
    {
        $existing = $this->transaksiDao->findByIdOrKode($idOrKode);
        if ($existing === null) {
            throw new \RuntimeException('Transaksi tidak ditemukan.', 404);
        }

        $txId = (int) $existing['id'];
        $oldStatus = (string) $existing['status_pesanan'];
        $existingDetails = $this->detailDao->findByTransactionId($txId);

        $hasNewItems = array_key_exists('detailItems', $payload)
            || array_key_exists('items', $payload)
            || array_key_exists('detail_items', $payload)
            || array_key_exists('details', $payload);

        $rawItems = $payload['detailItems']
            ?? $payload['items']
            ?? $payload['detail_items']
            ?? $payload['details']
            ?? null;

        if ($hasNewItems && (!is_array($rawItems) || empty($rawItems))) {
            throw new \InvalidArgumentException('Daftar item pesanan (detailItems) tidak boleh kosong saat pembaruan item.', 422);
        }

        $hasStatusOverride = array_key_exists('statusPesanan', $payload)
            || array_key_exists('status_pesanan', $payload)
            || array_key_exists('status', $payload);

        $newStatus = $hasStatusOverride
            ? $this->normalizeStatus((string) ($payload['statusPesanan'] ?? ($payload['status_pesanan'] ?? $payload['status'])))
            : $oldStatus;

        $hasMetodeOverride = array_key_exists('metodePembayaranId', $payload)
            || array_key_exists('metode_pembayaran_id', $payload)
            || array_key_exists('metodePembayaran', $payload)
            || array_key_exists('metode_pembayaran', $payload)
            || array_key_exists('metode', $payload);

        $metodeRow = $hasMetodeOverride
            ? $this->resolveActiveMetode($payload)
            : $this->metodeDao->findById((int) $existing['metode_pembayaran_id']);

        if ($metodeRow === null) {
            throw new \InvalidArgumentException('Metode pembayaran tidak ditemukan.', 422);
        }

        $namaPelanggan = (array_key_exists('namaPelanggan', $payload) || array_key_exists('nama_pelanggan', $payload))
            ? $this->normalizeNamaPelanggan($payload['namaPelanggan'] ?? $payload['nama_pelanggan'])
            : $this->normalizeNamaPelanggan($existing['nama_pelanggan'] ?? null);

        if (array_key_exists('catatan', $payload)) {
            $catatanVal = $payload['catatan'];
            $catatan = ($catatanVal !== null && trim((string) $catatanVal) !== '') ? trim((string) $catatanVal) : null;
        } else {
            $catatan = $existing['catatan'];
        }

        $hasBayarOverride = array_key_exists('jumlahBayar', $payload)
            || array_key_exists('jumlah_bayar', $payload)
            || array_key_exists('uangDiterima', $payload)
            || array_key_exists('uang_diterima', $payload)
            || array_key_exists('uangBayar', $payload)
            || array_key_exists('uang_bayar', $payload)
            || array_key_exists('bayar', $payload)
            || array_key_exists('nominalBayar', $payload);

        $rawBayar = $hasBayarOverride
            ? ($payload['jumlahBayar']
                ?? $payload['jumlah_bayar']
                ?? $payload['uangDiterima']
                ?? $payload['uang_diterima']
                ?? $payload['uangBayar']
                ?? $payload['uang_bayar']
                ?? $payload['bayar']
                ?? $payload['nominalBayar'])
            : (float) $existing['jumlah_bayar'];

        $oldQtyByMenu = [];
        foreach ($existingDetails as $d) {
            $mId = (int) $d['menu_id'];
            $oldQtyByMenu[$mId] = ($oldQtyByMenu[$mId] ?? 0) + (int) $d['qty'];
        }

        $wasCanceled = strcasecmp($oldStatus, 'Dibatalkan') === 0;
        $willCancel = strcasecmp($newStatus, 'Dibatalkan') === 0;

        $this->transaksiDao->beginTransaction();

        try {
            if ($hasNewItems) {
                $parsedItems = $this->parseRequestedItems($rawItems);
                $allMenuIds = array_unique(array_merge(array_keys($oldQtyByMenu), array_keys($parsedItems['qtyByMenuId'])));
                $lockedMenus = $this->menuDao->findByIdsForUpdate($allMenuIds);

                if (!$wasCanceled) {
                    foreach ($oldQtyByMenu as $mId => $qty) {
                        $this->menuDao->restoreStock($mId, $qty);
                    }
                    $lockedMenus = $this->menuDao->findByIdsForUpdate($allMenuIds);
                }

                $computed = $this->validateAndComputeItems($parsedItems['items'], $parsedItems['qtyByMenuId'], $lockedMenus);
                $totalItem = $computed['totalItem'];
                $totalHarga = $computed['totalHarga'];

                $this->detailDao->deleteByTransactionId($txId);
                $this->detailDao->insertBatch($txId, $computed['details']);

                if (!$willCancel) {
                    foreach ($parsedItems['qtyByMenuId'] as $mId => $qty) {
                        if (!$this->menuDao->deductStock($mId, $qty)) {
                            throw new \RuntimeException("Gagal mengurangi stok menu ID {$mId}.", 409);
                        }
                    }
                }
            } else {
                $totalItem = (int) $existing['total_item'];
                $totalHarga = (float) $existing['total_harga'];

                if (!$wasCanceled && $willCancel) {
                    $this->menuDao->findByIdsForUpdate(array_keys($oldQtyByMenu));
                    foreach ($oldQtyByMenu as $mId => $qty) {
                        $this->menuDao->restoreStock($mId, $qty);
                    }
                } elseif ($wasCanceled && !$willCancel) {
                    $lockedMenus = $this->menuDao->findByIdsForUpdate(array_keys($oldQtyByMenu));
                    foreach ($oldQtyByMenu as $mId => $qty) {
                        if (!isset($lockedMenus[$mId]) || (int) $lockedMenus[$mId]['stok'] < $qty) {
                            $nama = $lockedMenus[$mId]['nama_menu'] ?? "ID {$mId}";
                            throw new \RuntimeException("Stok menu '{$nama}' tidak mencukupi untuk mengaktifkan kembali transaksi.", 409);
                        }
                        if (!$this->menuDao->deductStock($mId, $qty)) {
                            throw new \RuntimeException("Gagal mengurangi stok menu ID {$mId}.", 409);
                        }
                    }
                }
            }

            if (strtoupper((string) $metodeRow['nama_metode']) === 'QRIS' && $hasMetodeOverride && !$hasBayarOverride) {
                $rawBayar = $totalHarga;
            }

            $payment = $this->validateAndComputePayment(
                (string) $metodeRow['nama_metode'],
                $totalHarga,
                $rawBayar
            );

            $this->transaksiDao->update($txId, [
                'metode_pembayaran_id' => (int) $metodeRow['id'],
                'nama_pelanggan' => $namaPelanggan,
                'total_item' => $totalItem,
                'total_harga' => $totalHarga,
                'jumlah_bayar' => $payment['jumlahBayar'],
                'kembalian' => $payment['kembalian'],
                'status_pesanan' => $newStatus,
                'catatan' => $catatan,
            ]);

            $this->transaksiDao->commit();
        } catch (\Throwable $e) {
            if ($this->transaksiDao->inTransaction()) {
                $this->transaksiDao->rollBack();
            }
            throw $e;
        }

        $updated = $this->getByIdOrKode($txId);
        RealtimeNotifier::notify('TRANSAKSI_DIPERBARUI', $updated);

        return $updated;
    }

    /**
     * Menghapus transaksi secara atomik dan mengembalikan stok menu jika status sebelumnya aktif.
     *
     * @return array<string, mixed>
     */
    public function delete(int|string $idOrKode): array
    {
        $existing = $this->transaksiDao->findByIdOrKode($idOrKode);
        if ($existing === null) {
            throw new \RuntimeException('Transaksi tidak ditemukan.', 404);
        }

        $txId = (int) $existing['id'];
        $details = $this->detailDao->findByTransactionId($txId);

        $qtyByMenu = [];
        foreach ($details as $d) {
            $mId = (int) $d['menu_id'];
            $qtyByMenu[$mId] = ($qtyByMenu[$mId] ?? 0) + (int) $d['qty'];
        }

        $this->transaksiDao->beginTransaction();

        try {
            if (strcasecmp((string) $existing['status_pesanan'], 'Dibatalkan') !== 0 && !empty($qtyByMenu)) {
                $this->menuDao->findByIdsForUpdate(array_keys($qtyByMenu));
                foreach ($qtyByMenu as $mId => $qty) {
                    $this->menuDao->restoreStock($mId, $qty);
                }
            }

            $this->detailDao->deleteByTransactionId($txId);
            $this->transaksiDao->delete($txId);

            $this->transaksiDao->commit();
        } catch (\Throwable $e) {
            if ($this->transaksiDao->inTransaction()) {
                $this->transaksiDao->rollBack();
            }
            throw $e;
        }

        $kodeTransaksi = (string) $existing['kode_transaksi'];
        $deleted = [
            'id' => $txId,
            'kodeTransaksi' => $kodeTransaksi,
            'kode_transaksi' => $kodeTransaksi,
            'noNota' => $kodeTransaksi,
            'deleted' => true,
        ];

        RealtimeNotifier::notify('TRANSAKSI_DIHAPUS', $deleted);

        return $deleted;
    }

    /**
     * Memvalidasi struktur array item dari request JSON (mendukung menuId maupun kodeMenu)
     * dan mengagregasi qty per menuId.
     *
     * @param array<int, mixed> $rawItems
     * @return array{items: array<int, array{menuId: int, qty: int, ukuran: string, suhu: string, catatanItem: ?string}>, qtyByMenuId: array<int, int>}
     */
    private function parseRequestedItems(array $rawItems): array
    {
        $kodesToResolve = [];
        foreach ($rawItems as $item) {
            if (is_array($item)) {
                $hasId = (int) ($item['menuId'] ?? ($item['menu_id'] ?? ($item['idMenu'] ?? ($item['id_menu'] ?? ($item['menu']['id'] ?? ($item['menuItem']['id'] ?? 0))))));
                $kode = trim((string) ($item['kodeMenu'] ?? ($item['kode_menu'] ?? '')));
                if ($hasId <= 0 && $kode !== '') {
                    $kodesToResolve[] = $kode;
                }
            }
        }

        $kodeToIdMap = !empty($kodesToResolve) ? $this->menuDao->findIdsByKodes($kodesToResolve) : [];

        $items = [];
        $qtyByMenuId = [];

        foreach ($rawItems as $idx => $item) {
            if (!is_array($item)) {
                throw new \InvalidArgumentException("Format item ke-{$idx} tidak valid.", 422);
            }

            $menuId = (int) (
                $item['menuId']
                ?? ($item['menu_id']
                    ?? ($item['idMenu']
                        ?? ($item['id_menu']
                            ?? ($item['menu']['id']
                                ?? ($item['menuItem']['id'] ?? 0)))))
            );

            if ($menuId <= 0) {
                $kode = strtoupper(trim((string) ($item['kodeMenu'] ?? ($item['kode_menu'] ?? ''))));
                if ($kode !== '' && isset($kodeToIdMap[$kode])) {
                    $menuId = $kodeToIdMap[$kode];
                }
            }

            $qty = (int) ($item['qty'] ?? ($item['jumlah'] ?? ($item['kuantitas'] ?? ($item['quantity'] ?? 0))));
            $ukuranRaw = trim((string) ($item['ukuran'] ?? 'Regular'));
            $ukuran = $ukuranRaw !== '' ? $ukuranRaw : 'Regular';
            $suhuRaw = trim((string) ($item['suhu'] ?? 'Ice'));
            $suhu = $suhuRaw !== '' ? $suhuRaw : 'Ice';
            $catatanItemRaw = $item['catatanItem'] ?? ($item['catatan_item'] ?? ($item['catatan'] ?? null));
            $catatanItem = ($catatanItemRaw !== null && trim((string) $catatanItemRaw) !== '')
                ? trim((string) $catatanItemRaw)
                : null;

            if ($menuId <= 0) {
                throw new \InvalidArgumentException('Setiap item wajib memiliki menuId atau kodeMenu yang valid.', 422);
            }

            if ($qty <= 0) {
                throw new \InvalidArgumentException("Kuantitas (qty) untuk menu ID {$menuId} harus lebih dari 0.", 422);
            }

            $items[] = [
                'menuId' => $menuId,
                'qty' => $qty,
                'ukuran' => $ukuran,
                'suhu' => $suhu,
                'catatanItem' => $catatanItem,
            ];
            $qtyByMenuId[$menuId] = ($qtyByMenuId[$menuId] ?? 0) + $qty;
        }

        return [
            'items' => $items,
            'qtyByMenuId' => $qtyByMenuId,
        ];
    }

    /**
     * Memvalidasi ketersediaan & stok menu terkunci lalu menghitung ulang subtotal serta total dari DB.
     *
     * @param array<int, array{menuId: int, qty: int, ukuran: string, suhu: string, catatanItem: ?string}> $items
     * @param array<int, int> $qtyByMenuId
     * @param array<int, array<string, mixed>> $lockedMenus
     * @return array{details: array<int, array<string, mixed>>, totalItem: int, totalHarga: float}
     */
    private function validateAndComputeItems(array $items, array $qtyByMenuId, array $lockedMenus): array
    {
        foreach ($qtyByMenuId as $menuId => $requiredQty) {
            if (!isset($lockedMenus[$menuId])) {
                throw new \InvalidArgumentException("Menu dengan ID {$menuId} tidak ditemukan.", 422);
            }

            $menu = $lockedMenus[$menuId];
            if ((int) $menu['tersedia'] !== 1) {
                throw new \RuntimeException("Menu '{$menu['nama_menu']}' sedang tidak tersedia.", 409);
            }

            $stokSaatIni = (int) $menu['stok'];
            if ($stokSaatIni < $requiredQty) {
                throw new \RuntimeException(
                    "Stok menu '{$menu['nama_menu']}' tidak mencukupi (tersisa: {$stokSaatIni}, diminta: {$requiredQty}).",
                    409
                );
            }
        }

        $details = [];
        $totalItem = 0;
        $totalHarga = 0.0;

        foreach ($items as $item) {
            $menu = $lockedMenus[$item['menuId']];
            $isMinuman = ((int) ($menu['is_minuman'] ?? 1)) === 1;
            $hargaLarge = (float) ($menu['harga_large'] ?? 0);

            if (!$isMinuman) {
                $ukuran = 'Standard';
                $suhu = '-';
                $hargaSatuan = (float) $menu['harga'];
            } elseif (strcasecmp($item['ukuran'], 'Large') === 0 && $hargaLarge > 0.0) {
                $ukuran = 'Large';
                $suhu = $item['suhu'] === '-' ? 'Ice' : $item['suhu'];
                $hargaSatuan = $hargaLarge;
            } else {
                $ukuran = 'Regular';
                $suhu = $item['suhu'] === '-' ? 'Ice' : $item['suhu'];
                $hargaSatuan = (float) $menu['harga'];
            }

            $qty = $item['qty'];
            $subtotal = $hargaSatuan * $qty;

            $totalItem += $qty;
            $totalHarga += $subtotal;

            $details[] = [
                'menu_id' => (int) $menu['id'],
                'nama_menu_snapshot' => (string) $menu['nama_menu'],
                'ukuran' => $ukuran,
                'suhu' => $suhu,
                'harga_satuan' => $hargaSatuan,
                'qty' => $qty,
                'subtotal' => $subtotal,
                'catatan_item' => $item['catatanItem'],
            ];
        }

        return [
            'details' => $details,
            'totalItem' => $totalItem,
            'totalHarga' => $totalHarga,
        ];
    }

    /**
     * Menormalisasi nama pelanggan (default 'Pelanggan Umum', maksimal 100 karakter sesuai skema DB).
     */
    private function normalizeNamaPelanggan(mixed $raw): string
    {
        $val = trim((string) ($raw ?? ''));
        if ($val === '') {
            return 'Pelanggan Umum';
        }

        return function_exists('mb_substr') ? mb_substr($val, 0, 100) : substr($val, 0, 100);
    }

    /**
     * Menormalisasi status pesanan agar konsisten dengan label UI Java Swing & DB.
     */
    private function normalizeStatus(string $rawStatus): string
    {
        $key = strtolower(trim($rawStatus));
        if (isset(self::STATUS_MAP[$key])) {
            return self::STATUS_MAP[$key];
        }

        throw new \InvalidArgumentException('Status pesanan tidak valid.', 422);
    }

    /**
     * Memvalidasi nominal pembayaran sesuai metode (Tunai / QRIS) dan menghitung kembalian.
     *
     * @return array{jumlahBayar: float, kembalian: float}
     */
    private function validateAndComputePayment(string $namaMetode, float $totalHarga, mixed $rawBayar): array
    {
        $metodeUpper = strtoupper(trim($namaMetode));

        if ($metodeUpper === 'QRIS') {
            $jumlahBayar = ($rawBayar === null || $rawBayar === '' || (float) $rawBayar == 0.0)
                ? $totalHarga
                : (float) $rawBayar;

            if ($jumlahBayar < $totalHarga) {
                throw new \InvalidArgumentException(
                    'Nominal pembayaran QRIS (Rp ' . number_format($jumlahBayar, 0, ',', '.')
                    . ') kurang dari total harga (Rp ' . number_format($totalHarga, 0, ',', '.') . ').',
                    422
                );
            }

            return [
                'jumlahBayar' => $jumlahBayar,
                'kembalian' => $jumlahBayar - $totalHarga,
            ];
        }

        if ($rawBayar === null || $rawBayar === '' || !is_numeric($rawBayar)) {
            throw new \InvalidArgumentException('Jumlah bayar (jumlahBayar) wajib diisi untuk metode Tunai.', 422);
        }

        $jumlahBayar = (float) $rawBayar;
        if ($jumlahBayar < $totalHarga) {
            throw new \InvalidArgumentException(
                'Jumlah bayar Tunai (Rp ' . number_format($jumlahBayar, 0, ',', '.')
                . ') kurang dari total harga (Rp ' . number_format($totalHarga, 0, ',', '.') . ').',
                422
            );
        }

        return [
            'jumlahBayar' => $jumlahBayar,
            'kembalian' => $jumlahBayar - $totalHarga,
        ];
    }

    /**
     * Menentukan metode pembayaran aktif dari payload ID atau nama metode.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function resolveActiveMetode(array $payload): array
    {
        $rawMetode = $payload['metodePembayaranId']
            ?? $payload['metode_pembayaran_id']
            ?? $payload['metodePembayaran']
            ?? $payload['metode_pembayaran']
            ?? $payload['metode']
            ?? null;

        if ($rawMetode === null || trim((string) $rawMetode) === '') {
            throw new \InvalidArgumentException('Metode pembayaran (Tunai/QRIS) wajib dipilih.', 422);
        }

        $row = (is_int($rawMetode) || ctype_digit((string) $rawMetode))
            ? $this->metodeDao->findById((int) $rawMetode)
            : $this->metodeDao->findByNama((string) $rawMetode);

        if ($row === null || (int) $row['is_active'] !== 1) {
            throw new \InvalidArgumentException('Metode pembayaran tidak ditemukan atau nonaktif.', 422);
        }

        return $row;
    }

    /**
     * Menentukan user_id kasir dari payload (aman terhadap default int = 0 dari Gson Java).
     *
     * @param array<string, mixed> $payload
     */
    private function resolveUserId(array $payload): int
    {
        $rawUserId = (int) ($payload['userId'] ?? ($payload['user_id'] ?? ($payload['kasirId'] ?? 0)));

        if ($rawUserId > 0) {
            $user = $this->userDao->findById($rawUserId);
            if ($user !== null) {
                return $rawUserId;
            }
            throw new \InvalidArgumentException("User kasir dengan ID {$rawUserId} tidak ditemukan.", 422);
        }

        $username = trim((string) ($payload['usernameKasir'] ?? ($payload['kasir'] ?? '')));
        if ($username !== '') {
            $userByName = $this->userDao->findByUsername($username);
            if ($userByName !== null) {
                return (int) $userByName['id'];
            }
        }

        return 1;
    }

    /**
     * Mengubah parameter ?metode=Tunai|QRIS|1|2 menjadi metode_pembayaran_id terindeks.
     */
    private function resolveMetodeFilterId(string $metode): ?int
    {
        if (ctype_digit($metode)) {
            $id = (int) $metode;
            return $id > 0 ? $id : null;
        }

        $row = $this->metodeDao->findByNama($metode);
        return $row !== null ? (int) $row['id'] : null;
    }

    /**
     * Mengubah dd/MM/yyyy menjadi YYYY-MM-DD bila dikirim dalam format tampilan Indonesia.
     */
    private function normalizeDateFilterInput(string $raw): string
    {
        if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $raw, $m) === 1) {
            $dt = \DateTimeImmutable::createFromFormat('d/m/Y', $raw);
            if ($dt !== false && $dt->format('d/m/Y') === $raw) {
                return $dt->format('Y-m-d');
            }
        }
        return $raw;
    }

    /**
     * Memvalidasi format tanggal filter YYYY-MM-DD atau YYYY-MM-DD HH:MM:SS.
     */
    private function isValidDateFilter(string $date): bool
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1) {
            $dt = \DateTimeImmutable::createFromFormat('Y-m-d', $date);
            return $dt !== false && $dt->format('Y-m-d') === $date;
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $date) === 1) {
            $dt = \DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $date);
            return $dt !== false && $dt->format('Y-m-d H:i:s') === $date;
        }

        return false;
    }

    /**
     * Menyusun objek data halaman sesuai DTO TransaksiPageResponse Java Swing.
     *
     * @param array<int, array<string, mixed>> $items
     * @return array<string, mixed>
     */
    private function buildPageData(array $items, int $page, int $limit, int $totalRows): array
    {
        $totalPages = $totalRows > 0 ? (int) ceil($totalRows / $limit) : 1;

        return [
            'items' => $items,
            'totalItems' => $totalRows,
            'currentPage' => $page,
            'totalPages' => $totalPages,
            'pageSize' => $limit,
        ];
    }

    /**
     * Menyusun metadata pagination standar untuk desktop client.
     *
     * @return array<string, mixed>
     */
    private function buildPaginationMeta(int $page, int $limit, int $totalRows): array
    {
        $totalPages = $totalRows > 0 ? (int) ceil($totalRows / $limit) : 1;

        return [
            'page' => $page,
            'currentPage' => $page,
            'limit' => $limit,
            'perPage' => $limit,
            'pageSize' => $limit,
            'total' => $totalRows,
            'totalData' => $totalRows,
            'totalRows' => $totalRows,
            'totalItems' => $totalRows,
            'totalPages' => $totalPages,
            'hasNext' => $page < $totalPages,
            'hasPrev' => $page > 1,
        ];
    }

    /**
     * Memetakan baris transaksi dan rinciannya menjadi DTO Transaksi lengkap.
     *
     * @param array<string, mixed> $row
     * @param array<int, array<string, mixed>> $details
     * @return array<string, mixed>
     */
    private function mapTransaksiDto(array $row, array $details): array
    {
        $detailItems = array_map(static function (array $d): array {
            $hargaSatuan = (int) round((float) $d['harga_satuan']);
            $qty = (int) $d['qty'];
            $subtotal = (int) round((float) $d['subtotal']);
            $catatanItem = $d['catatan_item'] !== null ? (string) $d['catatan_item'] : '';

            return [
                'id' => (int) $d['id'],
                'transactionId' => (int) $d['transaction_id'],
                'menuId' => (int) $d['menu_id'],
                'idMenu' => (int) $d['menu_id'],
                'kodeMenu' => $d['kode_menu'] !== null ? (string) $d['kode_menu'] : '',
                'nama' => (string) $d['nama_menu_snapshot'],
                'namaMenu' => (string) $d['nama_menu_snapshot'],
                'nama_menu_snapshot' => (string) $d['nama_menu_snapshot'],
                'ukuran' => (string) ($d['ukuran'] ?? 'Regular'),
                'suhu' => (string) ($d['suhu'] ?? 'Ice'),
                'harga' => $hargaSatuan,
                'hargaSatuan' => $hargaSatuan,
                'harga_satuan' => $hargaSatuan,
                'qty' => $qty,
                'jumlah' => $qty,
                'subtotal' => $subtotal,
                'catatan' => $catatanItem,
                'catatanItem' => $catatanItem,
                'catatan_item' => $catatanItem,
            ];
        }, $details);

        $tanggalTransaksi = (string) $row['tanggal_transaksi'];
        $isoWaktu = str_replace(' ', 'T', trim($tanggalTransaksi));
        $totalHarga = (int) round((float) $row['total_harga']);
        $jumlahBayar = (int) round((float) $row['jumlah_bayar']);
        $kembalian = (int) round((float) $row['kembalian']);
        $namaKasir = $row['nama_kasir'] !== null ? (string) $row['nama_kasir'] : 'Kasir';
        $namaMetode = (string) $row['nama_metode'];
        $namaPelanggan = $this->normalizeNamaPelanggan($row['nama_pelanggan'] ?? null);

        return [
            'id' => (int) $row['id'],
            'kodeTransaksi' => (string) $row['kode_transaksi'],
            'kode_transaksi' => (string) $row['kode_transaksi'],
            'noNota' => (string) $row['kode_transaksi'],
            'no_nota' => (string) $row['kode_transaksi'],
            'userId' => (int) $row['user_id'],
            'kasir' => $namaKasir,
            'namaKasir' => $namaKasir,
            'usernameKasir' => $row['username_kasir'] !== null ? (string) $row['username_kasir'] : 'kasir',
            'metodePembayaranId' => (int) $row['metode_pembayaran_id'],
            'metode' => $namaMetode,
            'metodePembayaran' => $namaMetode,
            'metode_pembayaran' => $namaMetode,
            'namaMetode' => $namaMetode,
            'namaPelanggan' => $namaPelanggan,
            'nama_pelanggan' => $namaPelanggan,
            'totalItem' => (int) $row['total_item'],
            'total_item' => (int) $row['total_item'],
            'subtotal' => $totalHarga,
            'pajakPb1' => 0,
            'total' => $totalHarga,
            'totalBayar' => $totalHarga,
            'totalHarga' => $totalHarga,
            'total_harga' => $totalHarga,
            'bayar' => $jumlahBayar,
            'uangBayar' => $jumlahBayar,
            'uangDiterima' => $jumlahBayar,
            'jumlahBayar' => $jumlahBayar,
            'jumlah_bayar' => $jumlahBayar,
            'kembalian' => $kembalian,
            'status' => (string) $row['status_pesanan'],
            'statusPesanan' => (string) $row['status_pesanan'],
            'status_pesanan' => (string) $row['status_pesanan'],
            'catatan' => $row['catatan'] !== null ? (string) $row['catatan'] : null,
            'tanggal' => substr($tanggalTransaksi, 0, 10),
            'waktu' => $isoWaktu,
            'tanggalTransaksi' => $tanggalTransaksi,
            'tanggal_transaksi' => $tanggalTransaksi,
            'detailItems' => $detailItems,
        ];
    }
}
