<?php

declare(strict_types=1);

/**
 * DAO untuk operasi CRUD manajemen akun pengguna pada modul Manager.
 */
class ManagerUserDao extends BaseManagerDao implements IManagerUserRepository
{
    public function findAll(?string $roleFilter = null, ?string $keyword = null): array
    {
        $conditions = [];
        $params = [];

        $role = $this->sanitizeFilter($roleFilter);
        if ($role !== null) {
            $conditions[] = 'LOWER(r.nama_role) = LOWER(:role)';
            $params[':role'] = $role;
        }

        $like = $this->sanitizeKeyword($keyword);
        if ($like !== null) {
            $conditions[] = '(u.nama_lengkap LIKE :kw1 OR u.username LIKE :kw2 OR r.nama_role LIKE :kw3)';
            $params[':kw1'] = $like;
            $params[':kw2'] = $like;
            $params[':kw3'] = $like;
        }

        $where = !empty($conditions) ? 'WHERE ' . implode(' AND ', $conditions) : '';

        $sql = "SELECT u.id, u.role_id, r.nama_role, u.username, u.nama_lengkap, u.is_active, u.created_at
                FROM users u
                INNER JOIN role r ON r.id = u.role_id
                {$where}
                ORDER BY u.role_id ASC, u.id ASC";

        return $this->fetchAll($sql, $params);
    }

    public function findById(int $id): ?array
    {
        $sql = "SELECT u.id, u.role_id, r.nama_role, u.username, u.nama_lengkap, u.is_active, u.created_at
                FROM users u
                INNER JOIN role r ON r.id = u.role_id
                WHERE u.id = :id LIMIT 1";
        return $this->fetchOne($sql, [':id' => $id]);
    }

    public function findRoleIdByName(string $roleName): ?int
    {
        $row = $this->fetchOne('SELECT id FROM role WHERE LOWER(nama_role) = LOWER(:nama) LIMIT 1', [':nama' => trim($roleName)]);
        return $row !== null ? (int) $row['id'] : null;
    }

    public function existsUsername(string $username, ?int $excludeId = null): bool
    {
        if ($excludeId !== null) {
            $row = $this->fetchOne('SELECT id FROM users WHERE LOWER(username) = LOWER(:u) AND id != :id LIMIT 1', [':u' => $username, ':id' => $excludeId]);
        } else {
            $row = $this->fetchOne('SELECT id FROM users WHERE LOWER(username) = LOWER(:u) LIMIT 1', [':u' => $username]);
        }
        return $row !== null;
    }

    public function insert(array $data): int
    {
        $sql = 'INSERT INTO users (role_id, username, password, nama_lengkap, is_active)
                VALUES (:role_id, :username, :password, :nama, :active)';
        $this->executeQuery($sql, [
            ':role_id' => $data['role_id'],
            ':username' => $data['username'],
            ':password' => password_hash($data['password'], PASSWORD_BCRYPT),
            ':nama' => $data['nama_lengkap'],
            ':active' => $data['is_active'],
        ]);
        return $this->getLastInsertIdInt();
    }

    public function update(int $id, array $data): bool
    {
        $this->assertPositiveId($id, 'ID pengguna');
        if (!empty($data['password'])) {
            $sql = 'UPDATE users SET role_id = :role_id, username = :username, password = :password, nama_lengkap = :nama, is_active = :active WHERE id = :id';
            $params = [
                ':role_id' => $data['role_id'], ':username' => $data['username'],
                ':password' => password_hash($data['password'], PASSWORD_BCRYPT),
                ':nama' => $data['nama_lengkap'], ':active' => $data['is_active'], ':id' => $id,
            ];
        } else {
            $sql = 'UPDATE users SET role_id = :role_id, username = :username, nama_lengkap = :nama, is_active = :active WHERE id = :id';
            $params = [
                ':role_id' => $data['role_id'], ':username' => $data['username'],
                ':nama' => $data['nama_lengkap'], ':active' => $data['is_active'], ':id' => $id,
            ];
        }
        $this->executeQuery($sql, $params);
        return true;
    }

    public function hasTransactions(int $id): bool
    {
        $row = $this->fetchOne('SELECT id FROM transactions WHERE user_id = :id LIMIT 1', [':id' => $id]);
        return $row !== null;
    }

    public function delete(int $id): bool
    {
        $this->assertPositiveId($id, 'ID pengguna');
        $stmt = $this->executeQuery('DELETE FROM users WHERE id = :id', [':id' => $id]);
        return $stmt->rowCount() === 1;
    }
}
