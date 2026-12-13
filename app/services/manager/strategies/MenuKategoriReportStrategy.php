<?php

declare(strict_types=1);

/**
 * Strategi laporan penjualan per menu dan kategori.
 */
class MenuKategoriReportStrategy implements ReportStrategyInterface
{
    private IManagerReportRepository $repository;

    public function __construct(?IManagerReportRepository $repository = null)
    {
        $this->repository = $repository ?? new ManagerReportDao();
    }

    public function supports(string $type): bool
    {
        return in_array(strtolower(trim($type)), ['menu', 'produk'], true);
    }

    public function generate(string $startDate, string $endDate): array
    {
        return [
            'jenis' => 'LAPORAN_MENU',
            'judul' => 'Laporan Penjualan per Menu & Kategori',
            'periode' => "{$startDate} s/d {$endDate}",
            'columns' => ['Kode Menu', 'Nama Menu', 'Kategori', 'Qty Terjual', 'Harga Satuan (Rp)', 'Total Pendapatan (Rp)'],
            'rows' => $this->repository->getLaporanMenuTerlaris($startDate, $endDate),
        ];
    }
}
