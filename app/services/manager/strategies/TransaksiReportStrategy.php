<?php

declare(strict_types=1);

/**
 * Strategi laporan rincian transaksi penjualan.
 */
class TransaksiReportStrategy implements ReportStrategyInterface
{
    private IManagerReportRepository $repository;

    public function __construct(?IManagerReportRepository $repository = null)
    {
        $this->repository = $repository ?? new ManagerReportDao();
    }

    public function supports(string $type): bool
    {
        return in_array(strtolower(trim($type)), ['transaksi', 'transactions', ''], true);
    }

    public function generate(string $startDate, string $endDate): array
    {
        return [
            'jenis' => 'LAPORAN_TRANSAKSI',
            'judul' => 'Laporan Rincian Transaksi Penjualan',
            'periode' => "{$startDate} s/d {$endDate}",
            'columns' => ['Kode Transaksi', 'Waktu', 'Pelanggan', 'Kasir', 'Metode', 'Item', 'Total (Rp)', 'Status'],
            'rows' => $this->repository->getLaporanTransaksi($startDate, $endDate),
        ];
    }
}
