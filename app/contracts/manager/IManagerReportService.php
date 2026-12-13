<?php

declare(strict_types=1);

/**
 * Kontrak service untuk Dashboard dan Laporan Manager.
 */
interface IManagerReportService
{
    /**
     * Menyusun payload data Dashboard Manager.
     *
     * @return array<string, mixed>
     */
    public function getDashboardData(): array;

    /**
     * Menyusun payload laporan berdasarkan jenis dan rentang tanggal.
     *
     * @return array<string, mixed>
     */
    public function getReportByType(string $type, ?string $startDate, ?string $endDate): array;
}
