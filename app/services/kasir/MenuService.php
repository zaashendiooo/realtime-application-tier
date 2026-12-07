<?php

declare(strict_types=1);

/**
 * Service Layer untuk katalog menu, kategori, dan metode pembayaran kasir.
 */
class MenuService
{
    private MenuDao $menuDao;
    private KategoriDao $kategoriDao;
    private MetodePembayaranDao $metodeDao;

    public function __construct(
        ?MenuDao $menuDao = null,
        ?KategoriDao $kategoriDao = null,
        ?MetodePembayaranDao $metodeDao = null
    ) {
        $this->menuDao = $menuDao ?? new MenuDao();
        $this->kategoriDao = $kategoriDao ?? new KategoriDao();
        $this->metodeDao = $metodeDao ?? new MetodePembayaranDao();
    }

    /**
     * Mengambil daftar menu beserta filter opsional kategori dan keyword.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getAllMenus(?string $kategori = null, ?string $keyword = null): array
    {
        $rows = $this->menuDao->findAll($kategori, $keyword);
        return array_map(fn(array $row): array => $this->mapMenuDto($row), $rows);
    }

    /**
     * Mengambil detail 1 menu berdasarkan ID.
     *
     * @return array<string, mixed>
     */
    public function getMenuById(int $id): array
    {
        if ($id <= 0) {
            throw new \InvalidArgumentException('ID menu tidak valid.', 400);
        }

        $row = $this->menuDao->findById($id);
        if ($row === null) {
            throw new \RuntimeException('Menu tidak ditemukan.', 404);
        }

        return $this->mapMenuDto($row);
    }

    /**
     * Mengambil seluruh kategori menu.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getAllKategori(): array
    {
        $rows = $this->kategoriDao->findAll();

        return array_map(static function (array $row): array {
            return [
                'id' => (int) $row['id'],
                'nama' => (string) $row['nama_kategori'],
                'namaKategori' => (string) $row['nama_kategori'],
                'nama_kategori' => (string) $row['nama_kategori'],
                'deskripsi' => $row['deskripsi'] !== null ? (string) $row['deskripsi'] : null,
            ];
        }, $rows);
    }

    /**
     * Mengambil seluruh metode pembayaran aktif (Tunai, QRIS).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getAllMetodePembayaran(): array
    {
        $rows = $this->metodeDao->findAll(true);

        return array_map(static function (array $row): array {
            return [
                'id' => (int) $row['id'],
                'nama' => (string) $row['nama_metode'],
                'namaMetode' => (string) $row['nama_metode'],
                'nama_metode' => (string) $row['nama_metode'],
                'aktif' => (int) $row['is_active'] === 1,
            ];
        }, $rows);
    }

    /**
     * Memetakan baris menu menjadi DTO MenuItem.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function mapMenuDto(array $row): array
    {
        $hargaRegular = (int) round((float) $row['harga']);
        $hargaLarge = (int) round((float) ($row['harga_large'] ?? 0));

        return [
            'id' => (string) $row['id'],
            'kodeMenu' => (string) $row['kode_menu'],
            'kode_menu' => (string) $row['kode_menu'],
            'idKategori' => (int) $row['kategori_id'],
            'kategoriId' => (int) $row['kategori_id'],
            'kategori_id' => (int) $row['kategori_id'],
            'kategori' => (string) $row['nama_kategori'],
            'minuman' => ((int) ($row['is_minuman'] ?? 1)) === 1,
            'nama' => (string) $row['nama_menu'],
            'namaMenu' => (string) $row['nama_menu'],
            'nama_menu' => (string) $row['nama_menu'],
            'harga' => $hargaRegular,
            'hargaRegular' => $hargaRegular,
            'hargaLarge' => $hargaLarge,
            'stok' => (int) $row['stok'],
            'active' => (int) $row['tersedia'] === 1,
            'tersedia' => (int) $row['tersedia'] === 1,
            'deskripsi' => $row['deskripsi'] !== null ? (string) $row['deskripsi'] : '',
        ];
    }
}
