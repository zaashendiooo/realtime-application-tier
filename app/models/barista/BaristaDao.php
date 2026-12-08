<?php

declare(strict_types=1);

/**
 * DAO untuk Modul Barista:
 * - Mengambil daftar antrean pesanan harian (FIFO) dan pesanan selesai hari ini
 * - Memperbarui status_pesanan transaksi
 * - Mengambil dan memperbarui stok serta ketersediaan (tersedia) menu
 */
class BaristaDao extends Model
{
    private const ORDER_SELECT = 'SELECT
                    t.id,
                    t.kode_transaksi,
                    t.user_id,
                    u.nama_lengkap AS nama_kasir,
                    u.username AS username_kasir,
                    t.metode_pembayaran_id,
                    mp.nama_metode,
                    t.nama_pelanggan,
                    t.total_item,
                    t.total_harga,
                    t.jumlah_bayar,
                    t.kembalian,
                    t.status_pesanan,
                    t.catatan,
                    t.tanggal_transaksi,
                    t.created_at,
                    t.updated_at
                FROM transactions t
                INNER JOIN metode_pembayaran mp ON mp.id = t.metode_pembayaran_id
                LEFT JOIN users u ON u.id = t.user_id';

    private const MENU_STOK_SELECT = 'SELECT
                    m.id,
                    m.kode_menu,
                    m.kategori_id,
                    k.nama_kategori,
                    k.is_minuman,
                    m.nama_menu,
                    m.harga,
                    m.harga_large,
                    m.stok,
                    m.tersedia,
                    m.deskripsi,
                    m.updated_at
                FROM menus m
                INNER JOIN kategori k ON k.id = m.kategori_id';

    /**
     * Mengambil daftar antrean pesanan dalam rentang tanggal (SARGable, urut FIFO terlama dulu).
     *
     * @return array<int, array<string, mixed>>
     */
    public function findAntreanByDateRange(
        string $startDateTime,
        string $endDateTime,
        ?string $statusFilter = null
    ): array {
        $conditions = [
            't.tanggal_transaksi >= :start_dt',
            't.tanggal_transaksi <= :end_dt',
        ];
        $params = [
            ':start_dt' => $startDateTime,
            ':end_dt' => $endDateTime,
        ];

        $statusClean = $statusFilter !== null ? trim($statusFilter) : '';
        if ($statusClean !== '' && !in_array(strtolower($statusClean), ['all', 'semua'], true)) {
            $conditions[] = 't.status_pesanan = :status_pesanan';
            $params[':status_pesanan'] = $statusClean;
        } else {
            $conditions[] = "t.status_pesanan <> 'Dibatalkan'";
        }

        $whereSql = 'WHERE ' . implode(' AND ', $conditions);
        $sql = self::ORDER_SELECT . " {$whereSql} ORDER BY t.tanggal_transaksi ASC, t.id ASC";

        return $this->fetchAll($sql, $params);
    }

    /**
     * Mengambil 1 pesanan berdasarkan ID transaksi atau kode_transaksi.
     *
     * @return array<string, mixed>|null
     */
    public function findOrderByIdOrKode(int|string $idOrKode): ?array
    {
        if (is_int($idOrKode) || ctype_digit((string) $idOrKode)) {
            $byId = $this->fetchOne(
                self::ORDER_SELECT . ' WHERE t.id = :id LIMIT 1',
                [':id' => (int) $idOrKode]
            );
            if ($byId !== null) {
                return $byId;
            }
        }

        return $this->fetchOne(
            self::ORDER_SELECT . ' WHERE t.kode_transaksi = :kode LIMIT 1',
            [':kode' => trim((string) $idOrKode)]
        );
    }

    /**
     * Memperbarui status_pesanan dan updated_at pada tabel transactions.
     */
    public function updateOrderStatus(int $id, string $statusPesanan): bool
    {
        $sql = 'UPDATE transactions
                SET status_pesanan = :status_pesanan,
                    updated_at = NOW()
                WHERE id = :id';

        $stmt = $this->executeQuery($sql, [
            ':status_pesanan' => $statusPesanan,
            ':id' => $id,
        ]);

        return $stmt->rowCount() >= 0;
    }

    /**
     * Mengambil seluruh daftar menu beserta stok & status ketersediaan dengan filter opsional.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findAllMenuStok(?string $kategori = null, ?string $keyword = null): array
    {
        $conditions = [];
        $params = [];

        if ($kategori !== null) {
            $kategoriClean = trim($kategori);
            if ($kategoriClean !== '' && !in_array(strtolower($kategoriClean), ['semua', 'all'], true)) {
                if (ctype_digit($kategoriClean)) {
                    $conditions[] = 'm.kategori_id = :kat_id';
                    $params[':kat_id'] = (int) $kategoriClean;
                } else {
                    $conditions[] = 'LOWER(k.nama_kategori) = LOWER(:kat_nama)';
                    $params[':kat_nama'] = $kategoriClean;
                }
            }
        }

        if ($keyword !== null) {
            $keywordClean = trim($keyword);
            if ($keywordClean !== '') {
                $like = '%' . $keywordClean . '%';
                $conditions[] = '(m.nama_menu LIKE :kw_nama OR m.kode_menu LIKE :kw_kode OR k.nama_kategori LIKE :kw_kat)';
                $params[':kw_nama'] = $like;
                $params[':kw_kode'] = $like;
                $params[':kw_kat'] = $like;
            }
        }

        $whereSql = !empty($conditions) ? 'WHERE ' . implode(' AND ', $conditions) : '';
        $sql = self::MENU_STOK_SELECT . " {$whereSql} ORDER BY m.kategori_id ASC, m.id ASC";

        return $this->fetchAll($sql, $params);
    }

    /**
     * Mengambil 1 menu stok berdasarkan ID.
     *
     * @return array<string, mixed>|null
     */
    public function findMenuStokById(int $id): ?array
    {
        return $this->fetchOne(
            self::MENU_STOK_SELECT . ' WHERE m.id = :id LIMIT 1',
            [':id' => $id]
        );
    }

    /**
     * Memperbarui jumlah stok dan status tersedia pada tabel menus.
     */
    public function updateMenuStok(int $id, int $stok, int $tersedia): bool
    {
        $sql = 'UPDATE menus
                SET stok = :stok,
                    tersedia = :tersedia,
                    updated_at = NOW()
                WHERE id = :id';

        $stmt = $this->executeQuery($sql, [
            ':stok' => $stok,
            ':tersedia' => $tersedia,
            ':id' => $id,
        ]);

        return $stmt->rowCount() >= 0;
    }
}
