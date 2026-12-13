<?php

declare(strict_types=1);

/**
 * Kontrak repository untuk data laporan periodik Manager.
 */
interface IManagerReportRepository
{
    /**
     * Mengambil rincian transaksi pada rentang tanggal tertentu.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getLaporanTransaksi(string $startDate, string $endDate): array;

    /**
     * Mengambil rekapitulasi omzet harian pada rentang tanggal tertentu.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getLaporanHarian(string $startDate, string $endDate): array;

    /**
     * Mengambil laporan penjualan per menu dan kategori.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getLaporanMenuTerlaris(string $startDate, string $endDate): array;

    /**
     * Mengambil laporan performa kasir dan metode pembayaran.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getLaporanKasirMetode(string $startDate, string $endDate): array;
}
