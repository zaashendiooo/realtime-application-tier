<?php
declare(strict_types=1);

class UserController extends Controller
{
    private ManagerUserService $userService;

    public function __construct(?ManagerUserService $userService = null)
    {
        $this->userService = $userService ?? new ManagerUserService();
    }

    public function index(): void
    {
        $role = isset($_GET['role']) ? (string) $_GET['role'] : null;
        $keyword = isset($_GET['q']) ? (string) $_GET['q'] : null;
        $users = $this->userService->getAll($role, $keyword);
        $this->success($users, 'Daftar akun karyawan berhasil diambil.');
    }

    public function store(): void
    {
        $payload = $this->getJsonInput();
        $created = $this->userService->create($payload);
        $this->success($created, 'Akun pengguna baru berhasil dibuat.', 201);
    }

    public function update(int|string $id): void
    {
        if (!ctype_digit((string) $id)) {
            $this->error('ID pengguna tidak valid.', 400);
            return;
        }
        $payload = $this->getJsonInput();
        $updated = $this->userService->update((int) $id, $payload);
        $this->success($updated, 'Data akun pengguna berhasil diperbarui.');
    }

    public function destroy(int|string $id): void
    {
        if (!ctype_digit((string) $id)) {
            $this->error('ID pengguna tidak valid.', 400);
            return;
        }
        $this->userService->delete((int) $id);
        $this->success(null, 'Akun pengguna berhasil dihapus.');
    }
}
