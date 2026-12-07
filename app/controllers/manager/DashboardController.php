<?php
declare(strict_types=1);

class DashboardController extends Controller
{
    private ManagerReportService $reportService;

    public function __construct(?ManagerReportService $reportService = null)
    {
        $this->reportService = $reportService ?? new ManagerReportService();
    }

    public function index(): void
    {
        $data = $this->reportService->getDashboardData();
        $this->success($data, 'Ringkasan dashboard manager berhasil dimuat.');
    }
}
