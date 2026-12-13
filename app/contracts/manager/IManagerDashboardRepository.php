<?php

declare(strict_types=1);

interface IManagerDashboardRepository
{
    public function getDashboardSummary(): array;
}
