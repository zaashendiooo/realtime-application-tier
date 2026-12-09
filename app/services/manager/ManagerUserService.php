<?php
declare(strict_types=1);

class ManagerUserService
{
    private ManagerUserDao $userDao;

    public function __construct(?ManagerUserDao $userDao = null)
    {
        $this->userDao = $userDao ?? new ManagerUserDao();
    }

    public function getAll(?string $role = null, ?string $keyword = null): array
    {
        $rows = $this->userDao->findAll($role, $keyword);
        return array_map(fn(array $r): array => $this->mapDto($r), $rows);
    }

    public function create(array $payload): array
    {
        $clean = $this->validate($payload, null);
        $newId = $this->userDao->insert($clean);
        $created = $this->userDao->findById($newId);
        RealtimeNotifier::notify('USER_UPDATED', ['action' => 'created', 'userId' => $newId]);
        return $this->mapDto($created ?? []);
    }

    public function update(int $id, array $payload): array
    {
        if ($id <= 0 || $this->userDao->findById($id) === null) {
            throw new \RuntimeException('Akun pengguna tidak ditemukan.', 404);
        }
        $clean = $this->validate($payload, $id);
        $this->userDao->update($id, $clean);
        $updated = $this->userDao->findById($id);
        RealtimeNotifier::notify('USER_UPDATED', ['action' => 'updated', 'userId' => $id]);
        return $this->mapDto($updated ?? []);
    }

    public function delete(int $id): void
    {
        if ($id <= 0 || $this->userDao->findById($id) === null) {
            throw new \RuntimeException('Akun pengguna tidak ditemukan.', 404);
        }
        if ($this->userDao->hasTransactions($id)) {
            throw new \RuntimeException('Akun tidak dapat dihapus karena memiliki riwayat transaksi kasir.', 409);
        }
        $this->userDao->delete($id);
        RealtimeNotifier::notify('USER_UPDATED', ['action' => 'deleted', 'userId' => $id]);
    }

    private function validate(array $payload, ?int $excludeId): array
    {
        $nama = trim((string) ($payload['nama'] ?? $payload['nama_lengkap'] ?? ''));
        if ($nama === '') {
            throw new \InvalidArgumentException('Nama lengkap karyawan wajib diisi.', 400);
        }
        $username = trim((string) ($payload['username'] ?? ''));
        if ($username === '' || strlen($username) < 3) {
            throw new \InvalidArgumentException('Username minimal 3 karakter.', 400);
        }
        if ($this->userDao->existsUsername($username, $excludeId)) {
            throw new \InvalidArgumentException("Username '{$username}' sudah terdaftar.", 409);
        }
        $roleName = strtolower(trim((string) ($payload['role'] ?? 'kasir')));
        $roleId = $this->userDao->findRoleIdByName($roleName);
        if ($roleId === null) {
            throw new \InvalidArgumentException("Role '{$roleName}' tidak valid.", 400);
        }
        $password = trim((string) ($payload['password'] ?? ''));
        if ($excludeId === null && strlen($password) < 4) {
            throw new \InvalidArgumentException('Password wajib diisi minimal 4 karakter untuk akun baru.', 400);
        }
        $activeRaw = $payload['active'] ?? $payload['is_active'] ?? true;
        $isActive = filter_var($activeRaw, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;

        return [
            'role_id' => $roleId, 'username' => $username, 'password' => $password,
            'nama_lengkap' => $nama, 'is_active' => $isActive,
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
