<?php

declare(strict_types=1);

/**
 * Controller HTTP untuk master kategori menu.
 */
class KategoriController extends Controller
{
    private MenuService $menuService;

    public function __construct(?MenuService $menuService = null)
    {
        $this->menuService = $menuService ?? new MenuService();
    }

    /**
     * GET /api/kategori
     */
    public function index(): void
    {
        $kategori = $this->menuService->getAllKategori();
        $this->success($kategori, 'Daftar kategori berhasil diambil');
    }
}
