<?php

declare(strict_types=1);

/**
 * Service Layer untuk autentikasi pengguna (kasir, barista, manager) dan mapping DTO User.
 */
class AuthService
{
    private UserDao $userDao;

    public function __construct(?UserDao $userDao = null)
    {
        $this->userDao = $userDao ?? new UserDao();
    }

    /**
     * Memvalidasi kredensial login dan mengembalikan DTO User tanpa password.
     *
     * @param array<string, mixed> $credentials
     * @return array<string, mixed>
     */
    public function login(array $credentials): array
    {
        $username = trim((string) ($credentials['username'] ?? ''));
        $password = (string) ($credentials['password'] ?? '');

        if ($username === '' || $password === '') {
            throw new \InvalidArgumentException('Username dan password wajib diisi.', 422);
        }

        $user = $this->userDao->findByUsername($username);
        if ($user === null) {
            throw new \RuntimeException('Username atau password salah.', 401);
        }

        if ((int) ($user['is_active'] ?? 0) !== 1) {
            throw new \RuntimeException('Akun pengguna sedang dinonaktifkan.', 403);
        }

        $storedHash = (string) ($user['password'] ?? '');
        if (!$this->verifyPassword($password, $storedHash)) {
            throw new \RuntimeException('Username atau password salah.', 401);
        }

        return $this->mapUserDto($user);
    }

    /**
     * Memverifikasi password terhadap hash bcrypt/argon2 atau perbandingan aman fallback.
     */
    private function verifyPassword(string $plainPassword, string $storedHash): bool
    {
        if (
            str_starts_with($storedHash, '$2y$')
            || str_starts_with($storedHash, '$2a$')
            || str_starts_with($storedHash, '$argon2')
        ) {
            return password_verify($plainPassword, $storedHash);
        }

        return hash_equals($storedHash, $plainPassword);
    }

    /**
     * Memetakan baris tabel users menjadi DTO User yang kompatibel dengan Java Swing Client.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function mapUserDto(array $row): array
    {
        return [
            'id' => (string) $row['id'],
            'username' => (string) $row['username'],
            'nama' => (string) $row['nama_lengkap'],
            'namaLengkap' => (string) $row['nama_lengkap'],
            'roleId' => (int) $row['role_id'],
            'role' => strtoupper((string) $row['nama_role']),
            'aktif' => (int) $row['is_active'] === 1,
        ];
    }
}
