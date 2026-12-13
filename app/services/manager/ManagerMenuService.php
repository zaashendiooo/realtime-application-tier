<?php

declare(strict_types=1);

/**
 * Service untuk logika bisnis master menu modul Manager.
 */
class ManagerMenuService extends BaseManagerService implements IManagerMenuService
{
    private IManagerMenuRepository $menuRepository;

    public function __construct(?IManagerMenuRepository $menuRepository = null, ?callable $notifier = null)
    {
        parent::__construct($notifier);
        $this->menuRepository = $menuRepository ?? new ManagerMenuDao();
    }

    public function getAll(?string $kategori = null, ?string $keyword = null): array
    {
        $rows = $this->menuRepository->findAll($kategori, $keyword);
        return array_map(fn(array $r): array => $this->mapDto($r), $rows);
    }

    public function create(array $payload): array
    {
        $clean = $this->validate($payload, null);
        $newId = $this->menuRepository->insert($clean);
        $created = $this->menuRepository->findById($newId);
        $this->notifyRealtime('MENU_UPDATED', ['action' => 'created', 'menuId' => $newId]);
        return $this->mapDto($created ?? []);
    }

    public function update(int $id, array $payload): array
    {
        if ($id <= 0) {
            throw new \RuntimeException('Menu tidak ditemukan.', 404);
        }
        $this->ensureFound($this->menuRepository->findById($id), 'Menu tidak ditemukan.');

        $clean = $this->validate($payload, $id);
        $this->menuRepository->update($id, $clean);
        $updated = $this->menuRepository->findById($id);
        $this->notifyRealtime('MENU_UPDATED', ['action' => 'updated', 'menuId' => $id]);
        return $this->mapDto($updated ?? []);
    }

    public function delete(int $id): void
    {
        if ($id <= 0) {
            throw new \RuntimeException('Menu tidak ditemukan.', 404);
        }
        $this->ensureFound($this->menuRepository->findById($id), 'Menu tidak ditemukan.');

        if ($this->menuRepository->hasTransactionHistory($id)) {
            throw new \RuntimeException('Menu tidak dapat dihapus karena sudah tercatat pada riwayat transaksi.', 409);
        }
        $this->menuRepository->delete($id);
        $this->notifyRealtime('MENU_UPDATED', ['action' => 'deleted', 'menuId' => $id]);
    }

    private function validate(array $payload, ?int $excludeId): array
    {
        $nama = $this->requireNonEmptyString($payload, ['namaMenu', 'nama_menu'], 'Nama menu wajib diisi.');
        $kategoriId = (int) ($payload['idKategori'] ?? $payload['kategori_id'] ?? 1);
        if ($kategoriId <= 0) {
            throw new \InvalidArgumentException('Kategori menu tidak valid.', 400);
        }

        $kode = strtoupper(trim((string) ($payload['kodeMenu'] ?? $payload['kode_menu'] ?? '')));
        if ($kode === '') {
            $kode = $this->menuRepository->generateNextKode($kategoriId);
        }
        if ($this->menuRepository->existsKode($kode, $excludeId)) {
            throw new \InvalidArgumentException("Kode menu '{$kode}' sudah digunakan menu lain.", 409);
        }

        $harga = $this->requirePositiveFloat($payload, ['hargaRegular', 'harga'], 'Harga reguler harus lebih dari Rp 0.');
        $hargaLarge = (float) ($payload['hargaLarge'] ?? $payload['harga_large'] ?? 0);
        if ($kategoriId === 4) {
            $hargaLarge = 0;
        }

        $tersedia = $this->parseBooleanFlag($payload, ['active', 'tersedia'], true);
        $deskripsi = trim((string) ($payload['deskripsi'] ?? ''));

        return [
            'kode_menu' => $kode,
            'kategori_id' => $kategoriId,
            'nama_menu' => $nama,
            'harga' => $harga,
            'harga_large' => $hargaLarge,
            'tersedia' => $tersedia,
            'deskripsi' => $deskripsi,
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
