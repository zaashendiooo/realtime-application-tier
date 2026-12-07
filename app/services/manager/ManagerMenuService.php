<?php
declare(strict_types=1);

class ManagerMenuService
{
    private ManagerMenuDao $menuDao;

    public function __construct(?ManagerMenuDao $menuDao = null)
    {
        $this->menuDao = $menuDao ?? new ManagerMenuDao();
    }

    public function getAll(?string $kategori = null, ?string $keyword = null): array
    {
        $rows = $this->menuDao->findAll($kategori, $keyword);
        return array_map(fn(array $r): array => $this->mapDto($r), $rows);
    }

    public function create(array $payload): array
    {
        $clean = $this->validate($payload, null);
        $newId = $this->menuDao->insert($clean);
        $created = $this->menuDao->findById($newId);
        RealtimeNotifier::notify('MENU_UPDATED', ['action' => 'created', 'menuId' => $newId]);
        return $this->mapDto($created ?? []);
    }

    public function update(int $id, array $payload): array
    {
        if ($id <= 0 || $this->menuDao->findById($id) === null) {
            throw new \RuntimeException('Menu tidak ditemukan.', 404);
        }
        $clean = $this->validate($payload, $id);
        $this->menuDao->update($id, $clean);
        $updated = $this->menuDao->findById($id);
        RealtimeNotifier::notify('MENU_UPDATED', ['action' => 'updated', 'menuId' => $id]);
        return $this->mapDto($updated ?? []);
    }

    public function delete(int $id): void
    {
        if ($id <= 0 || $this->menuDao->findById($id) === null) {
            throw new \RuntimeException('Menu tidak ditemukan.', 404);
        }
        if ($this->menuDao->hasTransactionHistory($id)) {
            throw new \RuntimeException('Menu tidak dapat dihapus karena sudah tercatat pada riwayat transaksi.', 409);
        }
        $this->menuDao->delete($id);
        RealtimeNotifier::notify('MENU_UPDATED', ['action' => 'deleted', 'menuId' => $id]);
    }

    private function validate(array $payload, ?int $excludeId): array
    {
        $nama = trim((string) ($payload['namaMenu'] ?? $payload['nama_menu'] ?? ''));
        if ($nama === '') {
            throw new \InvalidArgumentException('Nama menu wajib diisi.', 400);
        }
        $kategoriId = (int) ($payload['idKategori'] ?? $payload['kategori_id'] ?? 1);
        if ($kategoriId <= 0) {
            throw new \InvalidArgumentException('Kategori menu tidak valid.', 400);
        }
        $kode = strtoupper(trim((string) ($payload['kodeMenu'] ?? $payload['kode_menu'] ?? '')));
        if ($kode === '') {
            $kode = $this->menuDao->generateNextKode($kategoriId);
        }
        if ($this->menuDao->existsKode($kode, $excludeId)) {
            throw new \InvalidArgumentException("Kode menu '{$kode}' sudah digunakan menu lain.", 409);
        }
        $harga = (float) ($payload['hargaRegular'] ?? $payload['harga'] ?? 0);
        if ($harga <= 0) {
            throw new \InvalidArgumentException('Harga reguler harus lebih dari Rp 0.', 400);
        }
        $hargaLarge = (float) ($payload['hargaLarge'] ?? $payload['harga_large'] ?? 0);
        if ($kategoriId === 4) {
            $hargaLarge = 0;
        }
        $activeRaw = $payload['active'] ?? $payload['tersedia'] ?? true;
        $tersedia = filter_var($activeRaw, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
        $deskripsi = trim((string) ($payload['deskripsi'] ?? ''));

        return [
            'kode_menu' => $kode, 'kategori_id' => $kategoriId, 'nama_menu' => $nama,
            'harga' => $harga, 'harga_large' => $hargaLarge, 'tersedia' => $tersedia, 'deskripsi' => $deskripsi,
        ];
    }

    private function mapDto(array $row): array
    {
        return [
            'id' => (string) ($row['id'] ?? ''),
            'kodeMenu' => (string) ($row['kode_menu'] ?? ''),
            'idKategori' => (int) ($row['kategori_id'] ?? 1),
            'kategori' => (string) ($row['nama_kategori'] ?? 'Coffee'),
            'minuman' => ((int) ($row['is_minuman'] ?? 1)) === 1,
            'namaMenu' => (string) ($row['nama_menu'] ?? ''),
            'hargaRegular' => (int) round((float) ($row['harga'] ?? 0)),
            'hargaLarge' => (int) round((float) ($row['harga_large'] ?? 0)),
            'stok' => (int) ($row['stok'] ?? 0),
            'active' => ((int) ($row['tersedia'] ?? 1)) === 1,
            'deskripsi' => (string) ($row['deskripsi'] ?? ''),
        ];
    }
}
