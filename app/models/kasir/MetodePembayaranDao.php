<?php

declare(strict_types=1);

/**
 * DAO untuk tabel master `metode_pembayaran`.
 */
class MetodePembayaranDao extends Model
{
    /**
     * Mengambil daftar metode pembayaran.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findAll(bool $onlyActive = true): array
    {
        $where = $onlyActive ? 'WHERE is_active = 1' : '';
        $sql = "SELECT id, nama_metode, is_active
                FROM metode_pembayaran
                {$where}
                ORDER BY id ASC";

        return $this->fetchAll($sql);
    }

    /**
     * Mencari metode pembayaran berdasarkan ID.
     */
    public function findById(int $id): ?array
    {
        $sql = 'SELECT id, nama_metode, is_active
                FROM metode_pembayaran
                WHERE id = :id
                LIMIT 1';

        return $this->fetchOne($sql, [':id' => $id]);
    }

    /**
     * Mencari metode pembayaran berdasarkan nama (case-insensitive).
     */
    public function findByNama(string $nama): ?array
    {
        $sql = 'SELECT id, nama_metode, is_active
                FROM metode_pembayaran
                WHERE LOWER(nama_metode) = LOWER(:nama)
                LIMIT 1';

        return $this->fetchOne($sql, [':nama' => trim($nama)]);
    }
}
