<?php

declare(strict_types=1);

/**
 * Service untuk logika bisnis manajemen akun pengguna modul Manager.
 */
class ManagerUserService extends BaseManagerService implements IManagerUserService
{
    private IManagerUserRepository $userRepository;

    public function __construct(?IManagerUserRepository $userRepository = null, ?callable $notifier = null)
    {
        parent::__construct($notifier);
        $this->userRepository = $userRepository ?? new ManagerUserDao();
    }

    public function getAll(?string $role = null, ?string $keyword = null): array
    {
        $rows = $this->userRepository->findAll($role, $keyword);
        return array_map(fn(array $r): array => $this->mapDto($r), $rows);
    }

    public function create(array $payload): array
    {
        $clean = $this->validate($payload, null);
        $newId = $this->userRepository->insert($clean);
        $created = $this->userRepository->findById($newId);
        $this->notifyRealtime('USER_UPDATED', ['action' => 'created', 'userId' => $newId]);
        return $this->mapDto($created ?? []);
    }

    public function update(int $id, array $payload): array
    {
        if ($id <= 0) {
            throw new \RuntimeException('Akun pengguna tidak ditemukan.', 404);
        }
        $this->ensureFound($this->userRepository->findById($id), 'Akun pengguna tidak ditemukan.');

        $clean = $this->validate($payload, $id);
        $this->userRepository->update($id, $clean);
        $updated = $this->userRepository->findById($id);
        $this->notifyRealtime('USER_UPDATED', ['action' => 'updated', 'userId' => $id]);
        return $this->mapDto($updated ?? []);
    }

    public function delete(int $id): void
    {
        if ($id <= 0) {
            throw new \RuntimeException('Akun pengguna tidak ditemukan.', 404);
        }
        $this->ensureFound($this->userRepository->findById($id), 'Akun pengguna tidak ditemukan.');

        if ($this->userRepository->hasTransactions($id)) {
            throw new \RuntimeException('Akun tidak dapat dihapus karena memiliki riwayat transaksi kasir.', 409);
        }
        $this->userRepository->delete($id);
        $this->notifyRealtime('USER_UPDATED', ['action' => 'deleted', 'userId' => $id]);
    }

    private function validate(array $payload, ?int $excludeId): array
    {
        $nama = $this->requireNonEmptyString($payload, ['nama', 'nama_lengkap'], 'Nama lengkap karyawan wajib diisi.');
        $username = trim((string) ($payload['username'] ?? ''));
        if ($username === '' || strlen($username) < 3) {
            throw new \InvalidArgumentException('Username minimal 3 karakter.', 400);
        }
        if ($this->userRepository->existsUsername($username, $excludeId)) {
            throw new \InvalidArgumentException("Username '{$username}' sudah terdaftar.", 409);
        }

        $roleName = strtolower(trim((string) ($payload['role'] ?? 'kasir')));
        $roleId = $this->userRepository->findRoleIdByName($roleName);
        if ($roleId === null) {
            throw new \InvalidArgumentException("Role '{$roleName}' tidak valid.", 400);
        }

        $password = trim((string) ($payload['password'] ?? ''));
        if ($excludeId === null && strlen($password) < 4) {
            throw new \InvalidArgumentException('Password wajib diisi minimal 4 karakter untuk akun baru.', 400);
        }

        $isActive = $this->parseBooleanFlag($payload, ['active', 'is_active'], true);

        return [
            'role_id' => $roleId,
            'username' => $username,
            'password' => $password,
            'nama_lengkap' => $nama,
            'is_active' => $isActive,
        ];
    }

    private function mapDto(array $row): array
    {
        return [
            'id' => (string) ($row['id'] ?? ''),
            'nama' => (string) ($row['nama_lengkap'] ?? ''),
            'username' => (string) ($row['username'] ?? ''),
            'role' => strtoupper((string) ($row['nama_role'] ?? 'KASIR')),
            'active' => ((int) ($row['is_active'] ?? 1)) === 1,
        ];
    }
}
