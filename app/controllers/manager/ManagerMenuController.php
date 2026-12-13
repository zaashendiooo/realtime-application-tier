<?php

declare(strict_types=1);

/**
 * Controller untuk CRUD master menu modul Manager.
 */
class ManagerMenuController extends BaseManagerController
{
    private IManagerMenuService $menuService;

    public function __construct(?IManagerMenuService $menuService = null)
    {
        $this->menuService = $menuService ?? new ManagerMenuService();
    }

    public function index(): void
    {
        $this->handleAction(function (): void {
            $kategori = $this->getQueryParam('kategori');
            $keyword = $this->getQueryParam('q');
            $menus = $this->menuService->getAll($kategori, $keyword);
            $this->success($menus, 'Data master menu berhasil diambil.');
        });
    }

    public function store(): void
    {
        $this->handleAction(function (): void {
            $payload = $this->getValidatedJsonBody();
            $created = $this->menuService->create($payload);
            $this->success($created, 'Menu baru berhasil ditambahkan.', 201);
        });
    }

    public function update(int|string $id): void
    {
        $this->handleAction(function () use ($id): void {
            $menuId = $this->parsePositiveId($id, 'ID menu tidak valid.');
            $payload = $this->getValidatedJsonBody();
            $updated = $this->menuService->update($menuId, $payload);
            $this->success($updated, 'Data menu berhasil diperbarui.');
        });
    }

    public function destroy(int|string $id): void
    {
        $this->handleAction(function () use ($id): void {
            $menuId = $this->parsePositiveId($id, 'ID menu tidak valid.');
            $this->menuService->delete($menuId);
            $this->success(null, 'Menu berhasil dihapus.');
        });
    }
}
