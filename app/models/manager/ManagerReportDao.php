<?php
declare(strict_types=1);

class ManagerReportDao extends BaseManagerDao implements IManagerDashboardRepository, IManagerReportRepository
{
    public function getTodayKpiSummary(): array
    {
        $sql = "SELECT
                    COALESCE(SUM(total_harga), 0) AS omzet_hari_ini,
                    COUNT(*) AS trx_hari_ini,
                    COALESCE(AVG(total_harga), 0) AS rata_rata_order_hari_ini
                FROM transactions
                WHERE DATE(tanggal_transaksi) = CURDATE()
                  AND status_pesanan != :status_batal";

        return $this->fetchOne($sql, [':status_batal' => self::STATUS_DIBATALKAN]) ?? [];
    }

    public function getTodayTopMenu(): ?array
    {
        $sql = "SELECT
                    td.nama_menu_snapshot,
                    COALESCE(SUM(td.qty), 0) AS total_qty
                FROM transaction_details td
                INNER JOIN transactions t ON t.id = td.transaction_id
                WHERE DATE(t.tanggal_transaksi) = CURDATE()
                  AND t.status_pesanan != :status_batal
                GROUP BY td.nama_menu_snapshot
                ORDER BY total_qty DESC, td.nama_menu_snapshot ASC
                LIMIT 1";

        return $this->fetchOne($sql, [':status_batal' => self::STATUS_DIBATALKAN]);
    }

    public function getLast7DaysSales(): array
    {
        $sql = "SELECT
                    DATE(tanggal_transaksi) AS tanggal,
                    COUNT(*) AS jumlah_transaksi,
                    COALESCE(SUM(total_harga), 0) AS omzet
                FROM transactions
                WHERE DATE(tanggal_transaksi) >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
                  AND DATE(tanggal_transaksi) <= CURDATE()
                  AND status_pesanan != :status_batal
                GROUP BY DATE(tanggal_transaksi)
                ORDER BY tanggal ASC";

        return $this->fetchAll($sql, [':status_batal' => self::STATUS_DIBATALKAN]);
    }

    public function getRecentTransactions(int $limit = 8): array
    {
        $safeLimit = $this->sanitizeLimit($limit);

        $sql = "SELECT t.kode_transaksi, t.nama_pelanggan, t.total_item, t.total_harga,
                       t.status_pesanan, t.tanggal_transaksi, mp.nama_metode, u.nama_lengkap AS nama_kasir
                FROM transactions t
                INNER JOIN metode_pembayaran mp ON mp.id = t.metode_pembayaran_id
                INNER JOIN users u ON u.id = t.user_id
                ORDER BY t.tanggal_transaksi DESC, t.id DESC
                LIMIT {$safeLimit}";

        return $this->fetchAll($sql);
    }

    public function getDashboardSummary(): array
    {
        return [
            'summary' => $this->getTodayKpiSummary(),
            'topMenu' => $this->getTodayTopMenu(),
            'daily' => $this->getLast7DaysSales(),
            'recent' => $this->getRecentTransactions(8),
        ];
    }

    public function getLaporanTransaksi(string $startDate, string $endDate): array
    {
        $sql = "SELECT t.id, t.kode_transaksi, DATE_FORMAT(t.tanggal_transaksi, '%Y-%m-%d %H:%i:%s') AS tanggal_transaksi,
                       t.nama_pelanggan, u.nama_lengkap AS nama_kasir, mp.nama_metode AS metode_pembayaran,
                       t.total_item, t.total_harga, t.jumlah_bayar, t.kembalian, t.status_pesanan
                FROM transactions t
                INNER JOIN users u ON u.id = t.user_id
                INNER JOIN metode_pembayaran mp ON mp.id = t.metode_pembayaran_id
                WHERE DATE(t.tanggal_transaksi) BETWEEN :start AND :end
                ORDER BY t.tanggal_transaksi DESC, t.id DESC";
        return $this->fetchAll($sql, [':start' => $startDate, ':end' => $endDate]);
    }

    public function getLaporanHarian(string $startDate, string $endDate): array
    {
        $sql = "SELECT DATE(t.tanggal_transaksi) AS tanggal,
                       COUNT(t.id) AS jumlah_transaksi, COALESCE(SUM(t.total_item), 0) AS total_item_terjual,
                       COALESCE(SUM(CASE WHEN mp.nama_metode = 'Tunai' THEN t.total_harga ELSE 0 END), 0) AS total_tunai,
                       COALESCE(SUM(CASE WHEN mp.nama_metode = 'QRIS' THEN t.total_harga ELSE 0 END), 0) AS total_qris,
                       COALESCE(SUM(t.total_harga), 0) AS total_omzet
                FROM transactions t
                INNER JOIN metode_pembayaran mp ON mp.id = t.metode_pembayaran_id
                WHERE DATE(t.tanggal_transaksi) BETWEEN :start AND :end AND t.status_pesanan != 'dibatalkan'
                GROUP BY DATE(t.tanggal_transaksi)
                ORDER BY DATE(t.tanggal_transaksi) DESC";
        return $this->fetchAll($sql, [':start' => $startDate, ':end' => $endDate]);
    }

    public function getLaporanMenuTerlaris(string $startDate, string $endDate): array
    {
        $sql = "SELECT m.kode_menu, td.nama_menu_snapshot AS nama_menu, k.nama_kategori AS kategori,
                       COALESCE(SUM(td.qty), 0) AS total_qty, COALESCE(AVG(td.harga_satuan), 0) AS harga_rata_rata,
                       COALESCE(SUM(td.subtotal), 0) AS total_pendapatan
                FROM transaction_details td
                INNER JOIN transactions t ON t.id = td.transaction_id
                INNER JOIN menus m ON m.id = td.menu_id
                INNER JOIN kategori k ON k.id = m.kategori_id
                WHERE DATE(t.tanggal_transaksi) BETWEEN :start AND :end AND t.status_pesanan != 'dibatalkan'
                GROUP BY m.kode_menu, td.nama_menu_snapshot, k.nama_kategori
                ORDER BY total_qty DESC, total_pendapatan DESC";
        return $this->fetchAll($sql, [':start' => $startDate, ':end' => $endDate]);
    }

    public function getLaporanKasirMetode(string $startDate, string $endDate): array
    {
        $sql = "SELECT u.nama_lengkap AS nama_kasir, u.username, mp.nama_metode AS metode_pembayaran,
                       COUNT(t.id) AS jumlah_transaksi, COALESCE(SUM(t.total_item), 0) AS total_cup_terjual,
                       COALESCE(SUM(t.total_harga), 0) AS total_omzet
                FROM transactions t
                INNER JOIN users u ON u.id = t.user_id
                INNER JOIN metode_pembayaran mp ON mp.id = t.metode_pembayaran_id
                WHERE DATE(t.tanggal_transaksi) BETWEEN :start AND :end AND t.status_pesanan != 'dibatalkan'
                GROUP BY u.id, u.nama_lengkap, u.username, mp.id, mp.nama_metode
                ORDER BY total_omzet DESC";
        return $this->fetchAll($sql, [':start' => $startDate, ':end' => $endDate]);
    }
}
