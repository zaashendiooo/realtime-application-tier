<?php

declare(strict_types=1);

/**
 * DAO untuk operasi CRUD master menu pada modul Manager.
 */
class ManagerMenuDao extends BaseManagerDao implements IManagerMenuRepository
{
    public function findAll(?string $kategori = null, ?string $keyword = null): array
    {
        $conditions = [];
        $params = [];

        $kat = $this->sanitizeFilter($kategori);
        if ($kat !== null) {
            if (ctype_digit($kat)) {
                $conditions[] = 'm.kategori_id = :kat_id';
                $params[':kat_id'] = (int) $kat;
            } else {
                $conditions[] = 'LOWER(k.nama_kategori) = LOWER(:kat_nama)';
                $params[':kat_nama'] = $kat;
            }
        }

        $like = $this->sanitizeKeyword($keyword);
        if ($like !== null) {
            $conditions[] = '(m.nama_menu LIKE :kw1 OR m.kode_menu LIKE :kw2 OR k.nama_kategori LIKE :kw3)';
            $params[':kw1'] = $like;
            $params[':kw2'] = $like;
            $params[':kw3'] = $like;
        }

        $where = !empty($conditions) ? 'WHERE ' . implode(' AND ', $conditions) : '';

        $sql = "SELECT
                    m.id, m.kode_menu, m.kategori_id, k.nama_kategori, k.is_minuman,
                    m.nama_menu, m.harga, m.harga_large, m.stok, m.tersedia, m.deskripsi
                FROM menus m
                INNER JOIN kategori k ON k.id = m.kategori_id
                {$where}
                ORDER BY m.kategori_id ASC, m.id ASC";

        return $this->fetchAll($sql, $params);
    }

    public function findById(int $id): ?array
    {
        $sql = "SELECT
                    m.id, m.kode_menu, m.kategori_id, k.nama_kategori, k.is_minuman,
                    m.nama_menu, m.harga, m.harga_large, m.stok, m.tersedia, m.deskripsi
                FROM menus m
                INNER JOIN kategori k ON k.id = m.kategori_id
                WHERE m.id = :id LIMIT 1";
        return $this->fetchOne($sql, [':id' => $id]);
    }

    public function existsKode(string $kodeMenu, ?int $excludeId = null): bool
    {
        if ($excludeId !== null) {
            $row = $this->fetchOne(
                'SELECT id FROM menus WHERE UPPER(kode_menu) = UPPER(:kode) AND id != :id LIMIT 1',
                [':kode' => $kodeMenu, ':id' => $excludeId]
            );
        } else {
            $row = $this->fetchOne(
                'SELECT id FROM menus WHERE UPPER(kode_menu) = UPPER(:kode) LIMIT 1',
                [':kode' => $kodeMenu]
            );
        }
        return $row !== null;
    }

    public function generateNextKode(int $kategoriId): string
    {
        $prefixMap = [1 => 'KK-CF-', 2 => 'KK-NC-', 3 => 'KK-FZ-', 4 => 'KK-FD-'];
        $prefix = $prefixMap[$kategoriId] ?? 'KK-MN-';
        $row = $this->fetchOne('SELECT COALESCE(MAX(id), 0) + 1 AS next_id FROM menus');
        $num = (int) ($row['next_id'] ?? 1);
        return $prefix . str_pad((string) $num, 3, '0', STR_PAD_LEFT);
    }

    public function insert(array $data): int
    {
        $sql = 'INSERT INTO menus (kode_menu, kategori_id, nama_menu, harga, harga_large, stok, tersedia, deskripsi)
                VALUES (:kode, :kat_id, :nama, :harga, :harga_large, :stok, :tersedia, :deskripsi)';
        $this->executeQuery($sql, [
            ':kode' => $data['kode_menu'],
            ':kat_id' => $data['kategori_id'],
            ':nama' => $data['nama_menu'],
            ':harga' => $data['harga'],
            ':harga_large' => $data['harga_large'],
            ':stok' => 50,
            ':tersedia' => $data['tersedia'],
            ':deskripsi' => $data['deskripsi'],
        ]);
        return $this->getLastInsertIdInt();
    }

    public function update(int $id, array $data): bool
    {
        $this->assertPositiveId($id, 'ID menu');
        $sql = 'UPDATE menus
                SET kode_menu = :kode, kategori_id = :kat_id, nama_menu = :nama,
                    harga = :harga, harga_large = :harga_large, tersedia = :tersedia, deskripsi = :deskripsi
                WHERE id = :id';
        $stmt = $this->executeQuery($sql, [
            ':kode' => $data['kode_menu'],
            ':kat_id' => $data['kategori_id'],
            ':nama' => $data['nama_menu'],
            ':harga' => $data['harga'],
            ':harga_large' => $data['harga_large'],
            ':tersedia' => $data['tersedia'],
            ':deskripsi' => $data['deskripsi'],
            ':id' => $id,
        ]);
        return $stmt->rowCount() >= 0;
    }

    public function hasTransactionHistory(int $id): bool
    {
        $row = $this->fetchOne('SELECT id FROM transaction_details WHERE menu_id = :id LIMIT 1', [':id' => $id]);
        return $row !== null;
    }

    public function delete(int $id): bool
    {
        $this->assertPositiveId($id, 'ID menu');
        $stmt = $this->executeQuery('DELETE FROM menus WHERE id = :id', [':id' => $id]);
        return $stmt->rowCount() === 1;
    }
}
