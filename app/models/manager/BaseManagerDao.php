<?php

declare(strict_types=1);

/**
 * Base DAO abstrak untuk modul Manager.
 * Menyediakan helper validasi ID, sanitasi filter/pencarian/tanggal, dan transaksi PDO.
 */
abstract class BaseManagerDao extends Model
{
    /**
     * Memastikan ID bernilai positif (> 0).
     */
    protected function assertPositiveId(int $id, string $entityName = 'Data'): void
    {
        if ($id <= 0) {
            throw new \InvalidArgumentException("{$entityName} tidak valid.", 400);
        }
    }

    /**
     * Menormalisasi nilai filter (mengembalikan null jika kosong atau 'semua'/'all').
     */
    protected function sanitizeFilter(?string $filter): ?string
    {
        if ($filter === null) {
            return null;
        }

        $trimmed = trim($filter);
        if ($trimmed === '' || in_array(strtolower($trimmed), ['semua', 'all'], true)) {
            return null;
        }

        return $trimmed;
    }

    /**
     * Menyiapkan pola LIKE untuk pencarian keyword, atau null jika kosong.
     */
    protected function sanitizeKeyword(?string $keyword): ?string
    {
        if ($keyword === null) {
            return null;
        }

        $trimmed = trim($keyword);
        if ($trimmed === '') {
            return null;
        }

        return '%' . $trimmed . '%';
    }

    /**
     * Memvalidasi format tanggal Y-m-d; mengembalikan fallback jika tidak valid.
     */
    protected function sanitizeDate(?string $date, string $fallback): string
    {
        if ($date === null) {
            return $fallback;
        }

        $trimmed = trim($date);
        if ($trimmed === '') {
            return $fallback;
        }

        $parsed = \DateTimeImmutable::createFromFormat('Y-m-d', $trimmed);
        if ($parsed === false || $parsed->format('Y-m-d') !== $trimmed) {
            return $fallback;
        }

        return $trimmed;
    }

    /**
     * Menjalankan operasi di dalam transaksi PDO dengan commit/rollback otomatis.
     */
    protected function runInTransaction(callable $operation): mixed
    {
        $startedHere = !$this->inTransaction();
        if ($startedHere) {
            $this->beginTransaction();
        }

        try {
            $result = $operation();
            if ($startedHere) {
                $this->commit();
            }
            return $result;
        } catch (\Throwable $e) {
            if ($startedHere && $this->inTransaction()) {
                $this->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Mengembalikan ID insert terakhir sebagai integer.
     */
    protected function getLastInsertIdInt(): int
    {
        return (int) $this->lastInsertId();
    }
}
