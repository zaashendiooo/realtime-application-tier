<?php

declare(strict_types=1);

/**
 * Controller untuk ringkasan dashboard Manager.
 */
class DashboardController extends BaseManagerController
{
    private IManagerReportService $reportService;

    public function __construct(?IManagerReportService $reportService = null)
    {
        $this->reportService = $reportService ?? new ManagerReportService();
    }

    public function index(): void
    {
        $this->handleAction(function (): void {
            $data = $this->reportService->getDashboardData();
            $this->success($data, 'Ringkasan dashboard manager berhasil dimuat.');
        });
    }
}
