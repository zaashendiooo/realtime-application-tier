<?php

declare(strict_types=1);

/**
 * DAO untuk tabel `transaction_details` dengan pengambilan batch (tanpa N+1 query).
 */
class DetailTransaksiDao extends Model
{
    /**
     * Mengambil rincian item untuk sekumpulan transaction_id dalam 1 query WHERE IN.
     *
     * @param array<int, int|string> $transactionIds
     * @return array<int, array<int, array<string, mixed>>>
     */
    public function findByTransactionIds(array $transactionIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $transactionIds)));
        $ids = array_values(array_filter($ids, static fn(int $id): bool => $id > 0));

        if (empty($ids)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        $sql = "SELECT
                    td.id,
                    td.transaction_id,
                    td.menu_id,
                    m.kode_menu,
                    td.nama_menu_snapshot,
                    td.ukuran,
                    td.suhu,
                    td.harga_satuan,
                    td.qty,
                    td.subtotal,
                    td.catatan_item
                FROM transaction_details td
                LEFT JOIN menus m ON m.id = td.menu_id
                WHERE td.transaction_id IN ({$placeholders})
                ORDER BY td.id ASC";

        $rows = $this->fetchAll($sql, $ids);
        $grouped = [];

        foreach ($rows as $row) {
            $txId = (int) $row['transaction_id'];
            $grouped[$txId][] = $row;
        }

        return $grouped;
    }

    /**
     * Mengambil rincian item untuk satu transaksi.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findByTransactionId(int $transactionId): array
    {
        $grouped = $this->findByTransactionIds([$transactionId]);
        return $grouped[$transactionId] ?? [];
    }

    /**
     * Menyisipkan seluruh detail item transaksi dalam satu batch prepared statement.
     *
     * @param array<int, array<string, mixed>> $items
     */
    public function insertBatch(int $transactionId, array $items): void
    {
        if (empty($items)) {
            return;
        }

        $rowPlaceholders = [];
        $params = [];

        foreach ($items as $item) {
            $rowPlaceholders[] = '(?, ?, ?, ?, ?, ?, ?, ?, ?)';
            $params[] = $transactionId;
            $params[] = (int) $item['menu_id'];
            $params[] = (string) $item['nama_menu_snapshot'];
            $params[] = (string) ($item['ukuran'] ?? 'Regular');
            $params[] = (string) ($item['suhu'] ?? 'Ice');
            $params[] = number_format((float) $item['harga_satuan'], 2, '.', '');
            $params[] = (int) $item['qty'];
            $params[] = number_format((float) $item['subtotal'], 2, '.', '');
            $params[] = $item['catatan_item'] ?? null;
        }

        $sql = 'INSERT INTO transaction_details (
                    transaction_id,
                    menu_id,
                    nama_menu_snapshot,
                    ukuran,
                    suhu,
                    harga_satuan,
                    qty,
                    subtotal,
                    catatan_item
                ) VALUES ' . implode(', ', $rowPlaceholders);

        $this->executeQuery($sql, $params);
    }

    /**
     * Menghapus seluruh rincian item berdasarkan transaction_id.
     */
    public function deleteByTransactionId(int $transactionId): bool
    {
        $stmt = $this->executeQuery(
            'DELETE FROM transaction_details WHERE transaction_id = :tx_id',
            [':tx_id' => $transactionId]
        );

        return $stmt->rowCount() >= 0;
    }
}
