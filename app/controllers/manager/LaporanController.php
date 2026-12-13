<?php

declare(strict_types=1);

/**
 * Controller untuk endpoint laporan penjualan modul Manager.
 */
class LaporanController extends BaseManagerController
{
    private IManagerReportService $reportService;

    public function __construct(?IManagerReportService $reportService = null)
    {
        $this->reportService = $reportService ?? new ManagerReportService();
    }

    public function index(): void
    {
        $this->handleAction(function (): void {
            $jenis = $this->getQueryParam('jenis', 'transaksi') ?? 'transaksi';
            $start = $this->getQueryParam('start', '2026-01-01');
            $end = $this->getQueryParam('end', date('Y-m-d'));

            $report = $this->reportService->getReportByType($jenis, $start, $end);
            $this->success($report, 'Data laporan berhasil dimuat.');
        });
    }
}
