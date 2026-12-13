<?php
declare(strict_types=1);

class ManagerReportService extends BaseManagerService implements IManagerReportService
{
    private IManagerDashboardRepository $dashboardRepository;
    private IManagerReportRepository $reportRepository;

    public function __construct(
        ?IManagerDashboardRepository $dashboardRepository = null,
        ?IManagerReportRepository $reportRepository = null
    ) {
        if ($dashboardRepository === null && $reportRepository === null) {
            $dao = new ManagerReportDao();
            $this->dashboardRepository = $dao;
            $this->reportRepository = $dao;
            return;
        }

        $this->dashboardRepository = $dashboardRepository ?? new ManagerReportDao();
        if ($reportRepository !== null) {
            $this->reportRepository = $reportRepository;
        } elseif ($dashboardRepository instanceof IManagerReportRepository) {
            $this->reportRepository = $dashboardRepository;
        } else {
            $this->reportRepository = new ManagerReportDao();
        }
    }

    public function getDashboardData(): array
    {
        $raw = $this->dashboardRepository->getDashboardSummary();
        $sum = $raw['summary'] ?? [];

        $omzetHariIni = $this->toIntAmount($sum['omzet_hari_ini'] ?? 0);
        $trxHariIni = (int) ($sum['trx_hari_ini'] ?? 0);
        $rataRataOrder = $trxHariIni > 0
            ? $this->toIntAmount($sum['rata_rata_order_hari_ini'] ?? ($omzetHariIni / $trxHariIni))
            : 0;

        $topMenuName = trim((string) ($raw['topMenu']['nama_menu_snapshot'] ?? ''));
        $menuTerlaris = $topMenuName !== '' ? $topMenuName : '-';
        $menuTerlarisQty = (int) ($raw['topMenu']['total_qty'] ?? 0);

        $dailySales = $this->buildLast7DaysSeries($raw['daily'] ?? []);

        $omzetKemarin = $dailySales[5]['omzet'] ?? 0;
        $omzetHariIniChart = $dailySales[6]['omzet'] ?? 0;
        if ($omzetKemarin > 0) {
            $pertumbuhanPersen = round((($omzetHariIniChart - $omzetKemarin) / $omzetKemarin) * 100, 1);
        } elseif ($omzetHariIniChart > 0) {
            $pertumbuhanPersen = 100.0;
        } else {
            $pertumbuhanPersen = 0.0;
        }

        $recentMapped = array_map(function (array $r): array {
            return [
                'kodeTransaksi' => (string) ($r['kode_transaksi'] ?? ''),
                'namaPelanggan' => (string) ($r['nama_pelanggan'] ?? ''),
                'totalItem' => (int) ($r['total_item'] ?? 0),
                'totalHarga' => $this->toIntAmount($r['total_harga'] ?? 0),
                'statusPesanan' => (string) ($r['status_pesanan'] ?? ''),
                'tanggalTransaksi' => (string) ($r['tanggal_transaksi'] ?? ''),
                'metodePembayaran' => (string) ($r['nama_metode'] ?? ''),
                'namaKasir' => (string) ($r['nama_kasir'] ?? ''),
            ];
        }, $raw['recent'] ?? []);

        return [
            'totalOmzetHariIni' => $omzetHariIni,
            'totalTransaksi' => $trxHariIni,
            'menuTerlaris' => $menuTerlaris,
            'menuTerlarisQty' => $menuTerlarisQty,
            'pertumbuhanPersen' => $pertumbuhanPersen,
            'rataRataOrder' => $rataRataOrder,
            'dailySales' => $dailySales,
            'hourlySales' => $dailySales,
            'recentTransactions' => $recentMapped,
        ];
    }

    /**
     * Membangun deret 7 hari lengkap (H-6 s/d H-0) berurutan dengan nilai 0 untuk hari kosong.
     *
     * @param array<int, array<string, mixed>> $dailyRows
     * @return array<int, array<string, mixed>>
     */
    private function buildLast7DaysSeries(array $dailyRows): array
    {
        $dailyByDate = [];
        foreach ($dailyRows as $row) {
            $dateKey = (string) ($row['tanggal'] ?? '');
            if ($dateKey !== '') {
                $dailyByDate[$dateKey] = $row;
            }
        }

        $today = new \DateTimeImmutable('today');
        $series = [];

        for ($offset = 6; $offset >= 0; $offset--) {
            $date = $today->modify("-{$offset} days");
            $dateKey = $date->format('Y-m-d');
            $isoDay = (int) $date->format('N');
            $dayNum = $date->format('d');
            $monthNum = (int) $date->format('n');

            $hariSingkat = $this->formatIndonesianShortDay($isoDay);
            $hariLengkap = $this->formatIndonesianFullDay($isoDay);
            $bulanSingkat = $this->formatIndonesianShortMonth($monthNum);
            $label = "{$hariSingkat}, {$dayNum} {$bulanSingkat}";

            $row = $dailyByDate[$dateKey] ?? null;

            $series[] = [
                'tanggal' => $dateKey,
                'hari' => $hariLengkap,
                'hariSingkat' => $hariSingkat,
                'label' => $label,
                'labelJam' => $label,
                'jumlahTransaksi' => $row !== null ? (int) ($row['jumlah_transaksi'] ?? 0) : 0,
                'omzet' => $row !== null ? $this->toIntAmount($row['omzet'] ?? 0) : 0,
            ];
        }

        return $series;
    }

    public function getReportByType(string $type, ?string $startDate, ?string $endDate): array
    {
        $start = ($startDate !== null && trim($startDate) !== '') ? trim($startDate) : '2026-01-01';
        $end = ($endDate !== null && trim($endDate) !== '') ? trim($endDate) : date('Y-m-d');

        return match (strtolower(trim($type))) {
            'harian', 'daily' => [
                'jenis' => 'LAPORAN_HARIAN',
                'judul' => 'Laporan Rekapitulasi Omzet Harian',
                'periode' => "{$start} s/d {$end}",
                'columns' => ['Tanggal', 'Jml Transaksi', 'Item Terjual', 'Tunai (Rp)', 'QRIS (Rp)', 'Total Omzet (Rp)'],
                'rows' => $this->reportRepository->getLaporanHarian($start, $end),
            ],
            'menu', 'produk' => [
                'jenis' => 'LAPORAN_MENU',
                'judul' => 'Laporan Penjualan per Menu & Kategori',
                'periode' => "{$start} s/d {$end}",
                'columns' => ['Kode Menu', 'Nama Menu', 'Kategori', 'Qty Terjual', 'Harga Satuan (Rp)', 'Total Pendapatan (Rp)'],
                'rows' => $this->reportRepository->getLaporanMenuTerlaris($start, $end),
            ],
            'kasir', 'metode' => [
                'jenis' => 'LAPORAN_KASIR_METODE',
                'judul' => 'Laporan Performa Kasir & Metode Pembayaran',
                'periode' => "{$start} s/d {$end}",
                'columns' => ['Nama Kasir', 'Username', 'Metode Bayar', 'Jml Transaksi', 'Total Cup/Item', 'Total Omzet (Rp)'],
                'rows' => $this->reportRepository->getLaporanKasirMetode($start, $end),
            ],
            default => [
                'jenis' => 'LAPORAN_TRANSAKSI',
                'judul' => 'Laporan Rincian Transaksi Penjualan',
                'periode' => "{$start} s/d {$end}",
                'columns' => ['Kode Transaksi', 'Waktu', 'Pelanggan', 'Kasir', 'Metode', 'Item', 'Total (Rp)', 'Status'],
                'rows' => $this->reportRepository->getLaporanTransaksi($start, $end),
            ],
        };
    }
}
