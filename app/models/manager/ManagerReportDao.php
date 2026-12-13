<?php

declare(strict_types=1);

/**
 * DAO untuk ringkasan dashboard dan 4 jenis laporan penjualan pada modul Manager.
 */
class ManagerReportDao extends BaseManagerDao implements IManagerDashboardRepository, IManagerReportRepository
{
    public function getDashboardSummary(): array
    {
        $summary = $this->fetchOne(
            "SELECT
                COALESCE(SUM(CASE WHEN DATE(tanggal_transaksi) = CURDATE() AND status_pesanan != 'dibatalkan' THEN total_harga ELSE 0 END), 0) AS omzet_hari_ini,
                COALESCE(COUNT(CASE WHEN DATE(tanggal_transaksi) = CURDATE() AND status_pesanan != 'dibatalkan' THEN 1 END), 0) AS trx_hari_ini,
                COALESCE(SUM(CASE WHEN status_pesanan != 'dibatalkan' THEN total_harga ELSE 0 END), 0) AS total_omzet_keseluruhan,
                COALESCE(COUNT(CASE WHEN status_pesanan != 'dibatalkan' THEN 1 END), 0) AS total_trx_keseluruhan
             FROM transactions"
        );

        $topMenu = $this->fetchOne(
            "SELECT td.nama_menu_snapshot, SUM(td.qty) AS total_qty
             FROM transaction_details td
             INNER JOIN transactions t ON t.id = td.transaction_id
             WHERE t.status_pesanan != 'dibatalkan'
             GROUP BY td.nama_menu_snapshot
             ORDER BY total_qty DESC
             LIMIT 1"
        );

        $hourly = $this->fetchAll(
            "SELECT HOUR(tanggal_transaksi) AS jam, COUNT(*) AS jumlah_transaksi, COALESCE(SUM(total_harga), 0) AS omzet
             FROM transactions
             WHERE status_pesanan != 'dibatalkan'
             GROUP BY HOUR(tanggal_transaksi)
             ORDER BY jam ASC"
        );

        $recent = $this->fetchAll(
            "SELECT t.kode_transaksi, t.nama_pelanggan, t.total_item, t.total_harga,
                    t.status_pesanan, t.tanggal_transaksi, mp.nama_metode, u.nama_lengkap AS nama_kasir
             FROM transactions t
             INNER JOIN metode_pembayaran mp ON mp.id = t.metode_pembayaran_id
             INNER JOIN users u ON u.id = t.user_id
             ORDER BY t.tanggal_transaksi DESC, t.id DESC
             LIMIT 8"
        );

        return ['summary' => $summary ?: [], 'topMenu' => $topMenu, 'hourly' => $hourly, 'recent' => $recent];
    }

    public function getLaporanTransaksi(string $startDate, string $endDate): array
    {
        $start = $this->sanitizeDate($startDate, '2026-01-01');
        $end = $this->sanitizeDate($endDate, date('Y-m-d'));

        $sql = "SELECT t.id, t.kode_transaksi, DATE_FORMAT(t.tanggal_transaksi, '%Y-%m-%d %H:%i:%s') AS tanggal_transaksi,
                       t.nama_pelanggan, u.nama_lengkap AS nama_kasir, mp.nama_metode AS metode_pembayaran,
                       t.total_item, t.total_harga, t.jumlah_bayar, t.kembalian, t.status_pesanan
                FROM transactions t
                INNER JOIN users u ON u.id = t.user_id
                INNER JOIN metode_pembayaran mp ON mp.id = t.metode_pembayaran_id
                WHERE DATE(t.tanggal_transaksi) BETWEEN :start AND :end
                ORDER BY t.tanggal_transaksi DESC, t.id DESC";
        return $this->fetchAll($sql, [':start' => $start, ':end' => $end]);
    }

    public function getLaporanHarian(string $startDate, string $endDate): array
    {
        $start = $this->sanitizeDate($startDate, '2026-01-01');
        $end = $this->sanitizeDate($endDate, date('Y-m-d'));

        $sql = "SELECT
                DATE(t.tanggal_transaksi) AS tanggal,
                COUNT(DISTINCT t.id) AS jumlah_transaksi,
                COALESCE(SUM(t.total_item), 0) AS total_item_terjual,
                COALESCE(SUM(CASE WHEN LOWER(mp.nama_metode) = 'tunai' THEN t.total_harga ELSE 0 END), 0) AS total_tunai,
                COALESCE(SUM(CASE WHEN LOWER(mp.nama_metode) = 'qris' THEN t.total_harga ELSE 0 END), 0) AS total_qris,
                COALESCE(SUM(t.total_harga), 0) AS total_omzet
            FROM transactions t
            INNER JOIN metode_pembayaran mp ON mp.id = t.metode_pembayaran_id
            WHERE DATE(t.tanggal_transaksi) BETWEEN :start_date AND :end_date
              AND LOWER(t.status_pesanan) <> 'batal'
            GROUP BY DATE(t.tanggal_transaksi)
            ORDER BY DATE(t.tanggal_transaksi) DESC";

        return $this->fetchAll($sql, [
            ':start_date' => $start,
            ':end_date'   => $end,
        ]);
    }

    public function getLaporanMenuTerlaris(string $startDate, string $endDate): array
    {
        $start = $this->sanitizeDate($startDate, '2026-01-01');
        $end = $this->sanitizeDate($endDate, date('Y-m-d'));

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
        return $this->fetchAll($sql, [':start' => $start, ':end' => $end]);
    }

    public function getLaporanKasirMetode(string $startDate, string $endDate): array
    {
        $start = $this->sanitizeDate($startDate, '2026-01-01');
        $end = $this->sanitizeDate($endDate, date('Y-m-d'));

        $sql = "SELECT u.nama_lengkap AS nama_kasir, u.username, mp.nama_metode AS metode_pembayaran,
                       COUNT(t.id) AS jumlah_transaksi, COALESCE(SUM(t.total_item), 0) AS total_cup_terjual,
                       COALESCE(SUM(t.total_harga), 0) AS total_omzet
                FROM transactions t
                INNER JOIN users u ON u.id = t.user_id
                INNER JOIN metode_pembayaran mp ON mp.id = t.metode_pembayaran_id
                WHERE DATE(t.tanggal_transaksi) BETWEEN :start AND :end AND t.status_pesanan != 'dibatalkan'
                GROUP BY u.id, u.nama_lengkap, u.username, mp.id, mp.nama_metode
                ORDER BY total_omzet DESC";
        return $this->fetchAll($sql, [':start' => $start, ':end' => $end]);
    }
}
