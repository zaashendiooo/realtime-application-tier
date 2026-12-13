<?php
declare(strict_types=1);

class LaporanController extends Controller
{
    private IManagerReportService $reportService;

    public function __construct(?IManagerReportService $reportService = null)
    {
        $this->reportService = $reportService ?? new ManagerReportService();
    }

    public function index(): void
    {
        $jenis = isset($_GET['jenis']) ? (string) $_GET['jenis'] : 'transaksi';
        $start = isset($_GET['start']) ? (string) $_GET['start'] : '2026-01-01';
        $end = isset($_GET['end']) ? (string) $_GET['end'] : date('Y-m-d');

        $report = $this->reportService->getReportByType($jenis, $start, $end);
        $this->success($report, 'Data laporan berhasil dimuat.');
    }
}
