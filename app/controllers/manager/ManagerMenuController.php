<?php
declare(strict_types=1);

class ManagerMenuController extends Controller
{
    private ManagerMenuService $menuService;

    public function __construct(?ManagerMenuService $menuService = null)
    {
        $this->menuService = $menuService ?? new ManagerMenuService();
    }

    public function index(): void
    {
        $kategori = isset($_GET['kategori']) ? (string) $_GET['kategori'] : null;
        $keyword = isset($_GET['q']) ? (string) $_GET['q'] : null;
        $menus = $this->menuService->getAll($kategori, $keyword);
        $this->success($menus, 'Data master menu berhasil diambil.');
    }

    public function store(): void
    {
        $payload = $this->getJsonInput();
        $created = $this->menuService->create($payload);
        $this->success($created, 'Menu baru berhasil ditambahkan.', 201);
    }

    public function update(int|string $id): void
    {
        if (!ctype_digit((string) $id)) {
            $this->error('ID menu tidak valid.', 400);
            return;
        }
        $payload = $this->getJsonInput();
        $updated = $this->menuService->update((int) $id, $payload);
        $this->success($updated, 'Data menu berhasil diperbarui.');
    }

    public function destroy(int|string $id): void
    {
        if (!ctype_digit((string) $id)) {
            $this->error('ID menu tidak valid.', 400);
            return;
        }
        $this->menuService->delete((int) $id);
        $this->success(null, 'Menu berhasil dihapus.');
    }
}
