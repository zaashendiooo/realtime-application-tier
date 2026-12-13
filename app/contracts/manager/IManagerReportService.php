<?php

declare(strict_types=1);

interface IManagerReportService
{
    public function getDashboardData(): array;

    public function getReportByType(string $type, ?string $startDate, ?string $endDate): array;
}
