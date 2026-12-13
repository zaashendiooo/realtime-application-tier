<?php

declare(strict_types=1);

interface ReportStrategyInterface
{
    public function supports(string $type): bool;

    public function generate(string $startDate, string $endDate): array;
}
