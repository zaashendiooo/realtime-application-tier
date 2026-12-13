<?php

declare(strict_types=1);

/**
 * Kelas abstrak dasar DAO untuk seluruh repository di Modul Manager.
 */
abstract class BaseManagerDao extends Model
{
    protected const STATUS_DIBATALKAN = 'dibatalkan';

    /**
     * Memastikan nilai batas baris (LIMIT) selalu berupa integer positif.
     */
    protected function sanitizeLimit(int $limit, int $default = 8, int $max = 100): int
    {
        if ($limit <= 0) {
            return $default;
        }

        return min($limit, $max);
    }
}
