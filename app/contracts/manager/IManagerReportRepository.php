<?php

declare(strict_types=1);

interface IManagerReportRepository
{
    public function getLaporanTransaksi(string $startDate, string $endDate): array;

    public function getLaporanHarian(string $startDate, string $endDate): array;

    public function getLaporanMenuTerlaris(string $startDate, string $endDate): array;

    public function getLaporanKasirMetode(string $startDate, string $endDate): array;
}
