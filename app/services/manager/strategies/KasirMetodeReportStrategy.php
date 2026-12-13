<?php

declare(strict_types=1);

/**
 * Strategi laporan performa kasir dan metode pembayaran.
 */
class KasirMetodeReportStrategy implements ReportStrategyInterface
{
    private IManagerReportRepository $repository;

    public function __construct(?IManagerReportRepository $repository = null)
    {
        $this->repository = $repository ?? new ManagerReportDao();
    }

    public function supports(string $type): bool
    {
        return in_array(strtolower(trim($type)), ['kasir', 'metode'], true);
    }

    public function generate(string $startDate, string $endDate): array
    {
        return [
            'jenis' => 'LAPORAN_KASIR_METODE',
            'judul' => 'Laporan Performa Kasir & Metode Pembayaran',
            'periode' => "{$startDate} s/d {$endDate}",
            'columns' => ['Nama Kasir', 'Username', 'Metode Bayar', 'Jml Transaksi', 'Total Cup/Item', 'Total Omzet (Rp)'],
            'rows' => $this->repository->getLaporanKasirMetode($startDate, $endDate),
        ];
    }
}
