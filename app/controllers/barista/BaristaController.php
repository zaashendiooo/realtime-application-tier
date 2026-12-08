<?php

declare(strict_types=1);

/**
 * REST Controller Modul Barista:
 * - GET /api/barista/antrean
 * - PUT/POST /api/barista/antrean/{id}/status
 * - GET /api/barista/stok
 * - PUT/POST /api/barista/stok/{id}
 */
class BaristaController extends Controller
{
    private BaristaService $baristaService;

    public function __construct(?BaristaService $baristaService = null)
    {
        $this->baristaService = $baristaService ?? new BaristaService();
    }

    /**
     * GET /api/barista/antrean?status=...
     */
    public function antrean(): void
    {
        $this->requireBaristaOrManagerRole();
        $status = isset($_GET['status']) ? (string) $_GET['status'] : null;
        $data = $this->baristaService->getAntreanHariIni($status);
        $this->success($data, 'Daftar antrean barista hari ini berhasil diambil.');
    }

    /**
     * PUT/POST /api/barista/antrean/{id}/status
     */
    public function updateStatusPesanan(int|string $id): void
    {
        $this->requireBaristaOrManagerRole();
        $payload = $this->getJsonInput();
        $updated = $this->baristaService->updateStatusPesanan($id, $payload);
        $this->success($updated, 'Status pesanan berhasil diperbarui.');
    }

    /**
     * GET /api/barista/stok?kategori=...&q=...
     */
    public function stok(): void
    {
        $this->requireBaristaOrManagerRole();
        $kategori = isset($_GET['kategori']) ? (string) $_GET['kategori'] : null;
        $keyword = isset($_GET['q']) ? (string) $_GET['q'] : null;
        $menus = $this->baristaService->getDaftarStok($kategori, $keyword);
        $this->success($menus, 'Daftar stok menu berhasil diambil.');
    }

    /**
     * PUT/POST /api/barista/stok/{id}
     */
    public function updateStok(int|string $id): void
    {
        $this->requireBaristaOrManagerRole();
        if (!ctype_digit((string) $id)) {
            $this->error('ID menu tidak valid.', 400);
            return;
        }
        $payload = $this->getJsonInput();
        $updated = $this->baristaService->updateMenuStok((int) $id, $payload);
        $this->success($updated, 'Stok & ketersediaan menu berhasil diperbarui.');
    }

    private function requireBaristaOrManagerRole(): void
    {
        $rawRole = $_SERVER['HTTP_X_USER_ROLE'] ?? ($_GET['role'] ?? '');
        $role = strtolower(trim((string) $rawRole));

        if (!in_array($role, ['barista', 'manager'], true)) {
            throw new \RuntimeException(
                'Akses ditolak. Endpoint modul Barista hanya dapat diakses oleh role barista atau manager.',
                403
            );
        }
    }
}
