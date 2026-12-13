<?php

declare(strict_types=1);

/**
 * Strategi laporan rekapitulasi omzet harian.
 */
class HarianReportStrategy implements ReportStrategyInterface
{
    private IManagerReportRepository $repository;

    public function __construct(?IManagerReportRepository $repository = null)
    {
        $this->repository = $repository ?? new ManagerReportDao();
    }

    public function supports(string $type): bool
    {
        return in_array(strtolower(trim($type)), ['harian', 'daily'], true);
    }

    public function generate(string $startDate, string $endDate): array
    {
        return [
            'jenis' => 'LAPORAN_HARIAN',
            'judul' => 'Laporan Rekapitulasi Omzet Harian',
            'periode' => "{$startDate} s/d {$endDate}",
            'columns' => ['Tanggal', 'Jml Transaksi', 'Item Terjual', 'Tunai (Rp)', 'QRIS (Rp)', 'Total Omzet (Rp)'],
            'rows' => $this->repository->getLaporanHarian($startDate, $endDate),
        ];
    }
}
