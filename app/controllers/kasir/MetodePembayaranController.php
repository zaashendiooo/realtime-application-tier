<?php

declare(strict_types=1);

/**
 * Controller HTTP untuk master metode pembayaran (Tunai, QRIS).
 */
class MetodePembayaranController extends Controller
{
    private MenuService $menuService;

    public function __construct(?MenuService $menuService = null)
    {
        $this->menuService = $menuService ?? new MenuService();
    }

    /**
     * GET /api/metode-pembayaran
     */
    public function index(): void
    {
        $metode = $this->menuService->getAllMetodePembayaran();
        $this->success($metode, 'Daftar metode pembayaran berhasil diambil');
    }
}
