<?php

declare(strict_types=1);

/**
 * Kontrak repository untuk data ringkasan Dashboard Manager.
 */
interface IManagerDashboardRepository
{
    /**
     * Mengambil ringkasan KPI transaksi sah khusus hari ini (CURDATE()).
     *
     * @return array<string, mixed>
     */
    public function getTodayKpiSummary(): array;

    /**
     * Mengambil menu terlaris khusus hari ini (CURDATE()).
     *
     * @return array<string, mixed>|null
     */
    public function getTodayTopMenu(): ?array;

    /**
     * Mengambil agregasi penjualan harian untuk 7 hari terakhir (H-6 s/d H-0).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getLast7DaysSales(): array;

    /**
     * Mengambil daftar transaksi terbaru.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getRecentTransactions(int $limit = 8): array;

    /**
     * Mengambil seluruh data mentah dashboard dalam satu paket.
     *
     * @return array<string, mixed>
     */
    public function getDashboardSummary(): array;
}
