<?php

declare(strict_types=1);

/**
 * Controller untuk CRUD manajemen akun pengguna modul Manager.
 */
class UserController extends BaseManagerController
{
    private IManagerUserService $userService;

    public function __construct(?IManagerUserService $userService = null)
    {
        $this->userService = $userService ?? new ManagerUserService();
    }

    public function index(): void
    {
        $this->handleAction(function (): void {
            $role = $this->getQueryParam('role');
            $keyword = $this->getQueryParam('q');
            $users = $this->userService->getAll($role, $keyword);
            $this->success($users, 'Daftar akun karyawan berhasil diambil.');
        });
    }

    public function store(): void
    {
        $this->handleAction(function (): void {
            $payload = $this->getValidatedJsonBody();
            $created = $this->userService->create($payload);
            $this->success($created, 'Akun pengguna baru berhasil dibuat.', 201);
        });
    }

    public function update(int|string $id): void
    {
        $this->handleAction(function () use ($id): void {
            $userId = $this->parsePositiveId($id, 'ID pengguna tidak valid.');
            $payload = $this->getValidatedJsonBody();
            $updated = $this->userService->update($userId, $payload);
            $this->success($updated, 'Data akun pengguna berhasil diperbarui.');
        });
    }

    public function destroy(int|string $id): void
    {
        $this->handleAction(function () use ($id): void {
            $userId = $this->parsePositiveId($id, 'ID pengguna tidak valid.');
            $this->userService->delete($userId);
            $this->success(null, 'Akun pengguna berhasil dihapus.');
        });
    }
}
