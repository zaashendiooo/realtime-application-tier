<?php

declare(strict_types=1);

/**
 * DAO untuk tabel master `kategori`.
 */
class KategoriDao extends Model
{
    /**
     * Mengambil seluruh kategori menu.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findAll(): array
    {
        $sql = 'SELECT id, nama_kategori, deskripsi
                FROM kategori
                ORDER BY id ASC';

        return $this->fetchAll($sql);
    }

    /**
     * Mengambil satu kategori berdasarkan ID.
     */
    public function findById(int $id): ?array
    {
        $sql = 'SELECT id, nama_kategori, deskripsi
                FROM kategori
                WHERE id = :id
                LIMIT 1';

        return $this->fetchOne($sql, [':id' => $id]);
    }
}
