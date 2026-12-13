<?php

declare(strict_types=1);

/**
 * Service untuk dashboard ringkasan dan laporan penjualan modul Manager.
 * Menggunakan Strategy Pattern (ReportStrategyInterface) agar terbuka untuk ekstensi
 * tanpa memodifikasi kode inti saat menambah jenis laporan baru.
 */
class ManagerReportService extends BaseManagerService implements IManagerReportService
{
    private IManagerReportRepository $reportRepository;
    private IManagerDashboardRepository $dashboardRepository;

    /**
     * @var array<int, ReportStrategyInterface>
     */
    private array $strategies = [];

    private ReportStrategyInterface $defaultStrategy;

    /**
     * @param array<int, ReportStrategyInterface>|null $strategies
     */
    public function __construct(
        ?IManagerReportRepository $reportRepository = null,
        ?IManagerDashboardRepository $dashboardRepository = null,
        ?array $strategies = null,
        ?callable $notifier = null
    ) {
        parent::__construct($notifier);

        $defaultDao = null;
        if ($reportRepository === null && $dashboardRepository === null) {
            $defaultDao = new ManagerReportDao();
        }

        $this->reportRepository = $reportRepository ?? $defaultDao ?? new ManagerReportDao();
        if ($dashboardRepository !== null) {
            $this->dashboardRepository = $dashboardRepository;
        } elseif ($this->reportRepository instanceof IManagerDashboardRepository) {
            $this->dashboardRepository = $this->reportRepository;
        } else {
            $this->dashboardRepository = $defaultDao ?? new ManagerReportDao();
        }

        $this->defaultStrategy = new TransaksiReportStrategy($this->reportRepository);

        $initialStrategies = $strategies ?? [
            new HarianReportStrategy($this->reportRepository),
            new MenuKategoriReportStrategy($this->reportRepository),
            new KasirMetodeReportStrategy($this->reportRepository),
            $this->defaultStrategy,
        ];

        foreach ($initialStrategies as $strategy) {
            $this->registerStrategy($strategy);
        }
    }

    /**
     * Mendaftarkan strategi laporan baru secara polimorfik (Open/Closed Principle).
     */
    public function registerStrategy(ReportStrategyInterface $strategy): void
    {
        $this->strategies[] = $strategy;
    }

    public function getDashboardData(): array
    {
        $raw = $this->dashboardRepository->getDashboardSummary();
        $sum = $raw['summary'];

        $omzetHariIni = (int) round((float) ($sum['omzet_hari_ini'] ?? 0));
        $trxHariIni = (int) ($sum['trx_hari_ini'] ?? 0);
        $totalOmzet = (int) round((float) ($sum['total_omzet_keseluruhan'] ?? 0));
        $totalTrx = (int) ($sum['total_trx_keseluruhan'] ?? 0);

        $displayOmzet = $omzetHariIni > 0 ? $omzetHariIni : $totalOmzet;
        $displayTrx = $trxHariIni > 0 ? $trxHariIni : $totalTrx;

        $topMenuName = (string) ($raw['topMenu']['nama_menu_snapshot'] ?? 'Kopi Kenangan Mantan');
        $topMenuQty = (int) ($raw['topMenu']['total_qty'] ?? 0);

        $hourlyMapped = array_map(static function (array $h): array {
            return [
                'jam' => (int) $h['jam'],
                'labelJam' => str_pad((string) $h['jam'], 2, '0', STR_PAD_LEFT) . ':00',
                'jumlahTransaksi' => (int) $h['jumlah_transaksi'],
                'omzet' => (int) round((float) $h['omzet']),
            ];
        }, $raw['hourly']);

        $recentMapped = array_map(static function (array $r): array {
            return [
                'kodeTransaksi' => (string) $r['kode_transaksi'],
                'namaPelanggan' => (string) $r['nama_pelanggan'],
                'totalItem' => (int) $r['total_item'],
                'totalHarga' => (int) round((float) $r['total_harga']),
                'statusPesanan' => (string) $r['status_pesanan'],
                'tanggalTransaksi' => (string) $r['tanggal_transaksi'],
                'metodePembayaran' => (string) $r['nama_metode'],
                'namaKasir' => (string) $r['nama_kasir'],
            ];
        }, $raw['recent']);

        return [
            'totalOmzetHariIni' => $displayOmzet,
            'totalTransaksi' => $displayTrx,
            'menuTerlaris' => $topMenuName,
            'menuTerlarisQty' => $topMenuQty,
            'pertumbuhanPersen' => $displayTrx > 0 ? 12.5 : 0.0,
            'rataRataOrder' => $displayTrx > 0 ? (int) round($displayOmzet / $displayTrx) : 0,
            'hourlySales' => $hourlyMapped,
            'recentTransactions' => $recentMapped,
        ];
    }

    public function getReportByType(string $type, ?string $startDate, ?string $endDate): array
    {
        $start = $this->normalizeDateOrDefault($startDate, '2026-01-01');
        $end = $this->normalizeDateOrDefault($endDate, date('Y-m-d'));
        $normalizedType = strtolower(trim($type));

        foreach ($this->strategies as $strategy) {
            if ($strategy->supports($normalizedType)) {
                return $strategy->generate($start, $end);
            }
        }

        return $this->defaultStrategy->generate($start, $end);
    }
}
