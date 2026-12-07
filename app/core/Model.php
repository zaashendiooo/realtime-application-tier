<?php

declare(strict_types=1);

/**
 * Base DAO (Data Access Object) yang membungkus eksekusi prepared statement dan transaksi PDO.
 */
abstract class Model
{
    protected PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getInstance()->getConnection();
    }

    /**
     * Menjalankan query SQL menggunakan prepared statement dengan binding tipe data eksplisit.
     */
    public function executeQuery(string $sql, array $params = []): PDOStatement
    {
        $stmt = $this->db->prepare($sql);

        foreach ($params as $key => $value) {
            $paramKey = is_int($key)
                ? $key + 1
                : (str_starts_with($key, ':') ? $key : ':' . $key);

            if (is_int($value)) {
                $stmt->bindValue($paramKey, $value, PDO::PARAM_INT);
            } elseif (is_bool($value)) {
                $stmt->bindValue($paramKey, (int) $value, PDO::PARAM_INT);
            } elseif ($value === null) {
                $stmt->bindValue($paramKey, null, PDO::PARAM_NULL);
            } else {
                $stmt->bindValue($paramKey, (string) $value, PDO::PARAM_STR);
            }
        }

        $stmt->execute();
        return $stmt;
    }

    /**
     * Mengambil seluruh baris hasil query sebagai array asosiatif.
     */
    protected function fetchAll(string $sql, array $params = []): array
    {
        return $this->executeQuery($sql, $params)->fetchAll();
    }

    /**
     * Mengambil satu baris hasil query atau null jika tidak ditemukan.
     */
    protected function fetchOne(string $sql, array $params = []): ?array
    {
        $row = $this->executeQuery($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    /**
     * Mengembalikan ID terakhir yang dihasilkan oleh operasi INSERT.
     */
    protected function lastInsertId(): string
    {
        return $this->db->lastInsertId();
    }

    /**
     * Memulai transaksi PDO jika belum aktif.
     */
    public function beginTransaction(): bool
    {
        return !$this->db->inTransaction() ? $this->db->beginTransaction() : true;
    }

    /**
     * Menyimpan perubahan transaksi PDO.
     */
    public function commit(): bool
    {
        return $this->db->inTransaction() ? $this->db->commit() : false;
    }

    /**
     * Membatalkan perubahan transaksi PDO.
     */
    public function rollBack(): bool
    {
        return $this->db->inTransaction() ? $this->db->rollBack() : false;
    }

    /**
     * Memeriksa apakah transaksi PDO sedang aktif.
     */
    public function inTransaction(): bool
    {
        return $this->db->inTransaction();
    }
}
