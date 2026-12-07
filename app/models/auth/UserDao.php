<?php

declare(strict_types=1);

/**
 * DAO untuk autentikasi dan manajemen lookup tabel `users` JOIN `role`.
 */
class UserDao extends Model
{
    /**
     * Mencari user berdasarkan username beserta informasi role-nya.
     */
    public function findByUsername(string $username): ?array
    {
        $sql = 'SELECT
                    u.id,
                    u.role_id,
                    r.nama_role,
                    u.username,
                    u.password,
                    u.nama_lengkap,
                    u.is_active,
                    u.created_at
                FROM users u
                INNER JOIN role r ON r.id = u.role_id
                WHERE u.username = :username
                LIMIT 1';

        return $this->fetchOne($sql, [':username' => $username]);
    }

    /**
     * Mencari user berdasarkan ID primary key.
     */
    public function findById(int $id): ?array
    {
        $sql = 'SELECT
                    u.id,
                    u.role_id,
                    r.nama_role,
                    u.username,
                    u.nama_lengkap,
                    u.is_active,
                    u.created_at
                FROM users u
                INNER JOIN role r ON r.id = u.role_id
                WHERE u.id = :id
                LIMIT 1';

        return $this->fetchOne($sql, [':id' => $id]);
    }
}
