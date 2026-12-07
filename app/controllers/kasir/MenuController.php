<?php

declare(strict_types=1);

/**
 * Controller HTTP untuk katalog menu Kopi Kenangan.
 */
class MenuController extends Controller
{
    private MenuService $menuService;

    public function __construct(?MenuService $menuService = null)
    {
        $this->menuService = $menuService ?? new MenuService();
    }

    /**
     * GET /api/menu?kategori=...&q=...
     */
    public function index(): void
    {
        $kategori = isset($_GET['kategori']) ? (string) $_GET['kategori'] : null;
        $keyword = isset($_GET['q'])
            ? (string) $_GET['q']
            : (isset($_GET['search']) ? (string) $_GET['search'] : null);

        $menus = $this->menuService->getAllMenus($kategori, $keyword);
        $this->success($menus, 'Daftar menu berhasil diambil');
    }

    /**
     * GET /api/menu/{id}
     */
    public function show(int|string $id): void
    {
        if (!ctype_digit((string) $id)) {
            $this->error('Parameter ID menu harus berupa angka.', 400);
            return;
        }

        $menu = $this->menuService->getMenuById((int) $id);
        $this->success($menu, 'Detail menu berhasil diambil');
    }
}
