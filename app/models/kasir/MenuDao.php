<?php

declare(strict_types=1);

/**
 * DAO untuk katalog `menus` JOIN `kategori` serta penguncian & pengurangan stok atomik.
 */
class MenuDao extends Model
{
    /**
     * Mengambil daftar menu dengan filter opsional kategori (ID atau nama) dan keyword pencarian.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findAll(?string $kategori = null, ?string $keyword = null): array
    {
        $conditions = [];
        $params = [];

        if ($kategori !== null) {
            $kategoriClean = trim($kategori);
            if ($kategoriClean !== '' && !in_array(strtolower($kategoriClean), ['semua', 'all'], true)) {
                if (ctype_digit($kategoriClean)) {
                    $conditions[] = 'm.kategori_id = :kat_id';
                    $params[':kat_id'] = (int) $kategoriClean;
                } else {
                    $conditions[] = 'LOWER(k.nama_kategori) = LOWER(:kat_nama)';
                    $params[':kat_nama'] = $kategoriClean;
                }
            }
        }

        if ($keyword !== null) {
            $keywordClean = trim($keyword);
            if ($keywordClean !== '') {
                $like = '%' . $keywordClean . '%';
                $conditions[] = '(m.nama_menu LIKE :kw_nama OR m.kode_menu LIKE :kw_kode OR k.nama_kategori LIKE :kw_kat)';
                $params[':kw_nama'] = $like;
                $params[':kw_kode'] = $like;
                $params[':kw_kat'] = $like;
            }
        }

        $whereSql = !empty($conditions) ? 'WHERE ' . implode(' AND ', $conditions) : '';

        $sql = "SELECT
                    m.id,
                    m.kode_menu,
                    m.kategori_id,
                    k.nama_kategori,
                    k.is_minuman,
                    m.nama_menu,
                    m.harga,
                    m.harga_large,
                    m.stok,
                    m.tersedia,
                    m.deskripsi
                FROM menus m
                INNER JOIN kategori k ON k.id = m.kategori_id
                {$whereSql}
                ORDER BY m.kategori_id ASC, m.id ASC";

        return $this->fetchAll($sql, $params);
    }

    /**
     * Mengambil detail 1 menu berdasarkan ID.
     */
    public function findById(int $id): ?array
    {
        $sql = 'SELECT
                    m.id,
                    m.kode_menu,
                    m.kategori_id,
                    k.nama_kategori,
                    k.is_minuman,
                    m.nama_menu,
                    m.harga,
                    m.harga_large,
                    m.stok,
                    m.tersedia,
                    m.deskripsi
                FROM menus m
                INNER JOIN kategori k ON k.id = m.kategori_id
                WHERE m.id = :id
                LIMIT 1';

        return $this->fetchOne($sql, [':id' => $id]);
    }

    /**
     * Mengunci baris menu dalam transaksi PDO (SELECT ... FOR UPDATE) secara terurut
     * untuk mencegah race condition dan deadlock stok saat checkout bersamaan.
     *
     * @param array<int, int|string> $ids
     * @return array<int, array<string, mixed>> Array terindeks berdasarkan menu ID
     */
    public function findByIdsForUpdate(array $ids): array
    {
        $uniqueIds = array_values(array_unique(array_map('intval', $ids)));
        $uniqueIds = array_values(array_filter($uniqueIds, static fn(int $id): bool => $id > 0));

        if (empty($uniqueIds)) {
            return [];
        }

        sort($uniqueIds, SORT_NUMERIC);
        $placeholders = implode(',', array_fill(0, count($uniqueIds), '?'));

        $sql = "SELECT
                    m.id,
                    m.kode_menu,
                    m.kategori_id,
                    k.nama_kategori,
                    k.is_minuman,
                    m.nama_menu,
                    m.harga,
                    m.harga_large,
                    m.stok,
                    m.tersedia,
                    m.deskripsi
                FROM menus m
                INNER JOIN kategori k ON k.id = m.kategori_id
                WHERE m.id IN ({$placeholders})
                ORDER BY m.id ASC
                FOR UPDATE";

        $rows = $this->fetchAll($sql, $uniqueIds);
        $indexed = [];

        foreach ($rows as $row) {
            $indexed[(int) $row['id']] = $row;
        }

        return $indexed;
    }

    /**
     * Memetakan daftar kode_menu (mis. KK-CF-001) menjadi [KODE_UPPER => menu_id].
     *
     * @param array<int, string> $kodes
     * @return array<string, int>
     */
    public function findIdsByKodes(array $kodes): array
    {
        $clean = [];
        foreach ($kodes as $kode) {
            $trimmed = strtoupper(trim((string) $kode));
            if ($trimmed !== '') {
                $clean[$trimmed] = $trimmed;
            }
        }

        if (empty($clean)) {
            return [];
        }

        $values = array_values($clean);
        $placeholders = implode(',', array_fill(0, count($values), '?'));
        $rows = $this->fetchAll(
            "SELECT id, kode_menu FROM menus WHERE UPPER(kode_menu) IN ({$placeholders})",
            $values
        );

        $map = [];
        foreach ($rows as $row) {
            $map[strtoupper((string) $row['kode_menu'])] = (int) $row['id'];
        }

        return $map;
    }

    /**
     * Mengurangi stok menu secara aman (hanya jika stok mencukupi).
     */
    public function deductStock(int $menuId, int $qty): bool
    {
        $sql = 'UPDATE menus
                SET stok = stok - :qty_deduct
                WHERE id = :id AND stok >= :qty_check';

        $stmt = $this->executeQuery($sql, [
            ':qty_deduct' => $qty,
            ':id' => $menuId,
            ':qty_check' => $qty,
        ]);

        return $stmt->rowCount() === 1;
    }

    /**
     * Mengembalikan stok menu (digunakan saat pembatalan, edit item, atau penghapusan transaksi).
     */
    public function restoreStock(int $menuId, int $qty): bool
    {
        $sql = 'UPDATE menus
                SET stok = stok + :qty
                WHERE id = :id';

        $stmt = $this->executeQuery($sql, [
            ':qty' => $qty,
            ':id' => $menuId,
        ]);

        return $stmt->rowCount() === 1;
    }
}
