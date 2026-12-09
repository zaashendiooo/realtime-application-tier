<?php

declare(strict_types=1);

/**
 * DAO untuk tabel `transactions` dengan optimasi index untuk pagination 500.000+ data.
 */
class TransaksiDao extends Model
{
    /**
     * Mengambil daftar transaksi terpaginasi secara server-side dengan filter opsional.
     *
     * @param array<string, mixed> $filters
     * @return array<int, array<string, mixed>>
     */
    public function findPaginated(int $page, int $limit, array $filters = []): array
    {
        $offset = ($page - 1) * $limit;
        $where = $this->buildFilterWhere($filters);

        $sql = "SELECT
                    t.id,
                    t.kode_transaksi,
                    t.user_id,
                    u.nama_lengkap AS nama_kasir,
                    u.username AS username_kasir,
                    t.metode_pembayaran_id,
                    mp.nama_metode,
                    t.nama_pelanggan,
                    t.total_item,
                    t.total_harga,
                    t.jumlah_bayar,
                    t.kembalian,
                    t.status_pesanan,
                    t.catatan,
                    t.tanggal_transaksi
                FROM transactions t
                INNER JOIN metode_pembayaran mp ON mp.id = t.metode_pembayaran_id
                LEFT JOIN users u ON u.id = t.user_id
                {$where['sql']}
                ORDER BY t.tanggal_transaksi DESC, t.id DESC
                LIMIT :limit OFFSET :offset";

        $params = $where['params'];
        $params[':limit'] = $limit;
        $params[':offset'] = $offset;

        return $this->fetchAll($sql, $params);
    }

    /**
     * Menghitung total baris sesuai filter tanpa JOIN berlebih agar query COUNT memanfaatkan index.
     *
     * @param array<string, mixed> $filters
     */
    public function countFiltered(array $filters = []): int
    {
        $where = $this->buildFilterWhere($filters);
        $sql = "SELECT COUNT(*) AS total FROM transactions t {$where['sql']}";
        $row = $this->fetchOne($sql, $where['params']);

        return (int) ($row['total'] ?? 0);
    }

    /**
     * Mengambil 1 transaksi berdasarkan ID numerik atau kode_transaksi (nomor nota).
     */
    public function findByIdOrKode(int|string $idOrKode): ?array
    {
        $baseSelect = 'SELECT
                            t.id,
                            t.kode_transaksi,
                            t.user_id,
                            u.nama_lengkap AS nama_kasir,
                            u.username AS username_kasir,
                            t.metode_pembayaran_id,
                            mp.nama_metode,
                            t.nama_pelanggan,
                            t.total_item,
                            t.total_harga,
                            t.jumlah_bayar,
                            t.kembalian,
                            t.status_pesanan,
                            t.catatan,
                            t.tanggal_transaksi
                        FROM transactions t
                        INNER JOIN metode_pembayaran mp ON mp.id = t.metode_pembayaran_id
                        LEFT JOIN users u ON u.id = t.user_id';

        if (is_int($idOrKode) || ctype_digit((string) $idOrKode)) {
            $byId = $this->fetchOne("{$baseSelect} WHERE t.id = :id LIMIT 1", [':id' => (int) $idOrKode]);
            if ($byId !== null) {
                return $byId;
            }
        }

        return $this->fetchOne(
            "{$baseSelect} WHERE t.kode_transaksi = :kode LIMIT 1",
            [':kode' => trim((string) $idOrKode)]
        );
    }

    /**
     * Memeriksa apakah kode transaksi sudah digunakan.
     */
    public function existsByKode(string $kode): bool
    {
        $row = $this->fetchOne(
            'SELECT 1 AS found FROM transactions WHERE kode_transaksi = :kode LIMIT 1',
            [':kode' => $kode]
        );

        return $row !== null;
    }

    /**
     * Menghasilkan nomor nota unik berformat TRX-YYYYMMDD-NNNNNN.
     */
    public function generateKodeTransaksi(): string
    {
        $datePart = date('Ymd');

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $candidate = sprintf('TRX-%s-%06d', $datePart, random_int(1, 999999));
            if (!$this->existsByKode($candidate)) {
                return $candidate;
            }
        }

        return sprintf('TRX-%s-%s%03d', $datePart, date('His'), random_int(100, 999));
    }

    /**
     * Menyisipkan header transaksi baru dan mengembalikan ID yang dibuat.
     *
     * @param array<string, mixed> $data
     */
    public function insert(array $data): int
    {
        $sql = 'INSERT INTO transactions (
                    kode_transaksi,
                    user_id,
                    metode_pembayaran_id,
                    nama_pelanggan,
                    total_item,
                    total_harga,
                    jumlah_bayar,
                    kembalian,
                    status_pesanan,
                    catatan,
                    tanggal_transaksi
                ) VALUES (
                    :kode_transaksi,
                    :user_id,
                    :metode_pembayaran_id,
                    :nama_pelanggan,
                    :total_item,
                    :total_harga,
                    :jumlah_bayar,
                    :kembalian,
                    :status_pesanan,
                    :catatan,
                    :tanggal_transaksi
                )';

        $this->executeQuery($sql, [
            ':kode_transaksi' => (string) $data['kode_transaksi'],
            ':user_id' => (int) $data['user_id'],
            ':metode_pembayaran_id' => (int) $data['metode_pembayaran_id'],
            ':nama_pelanggan' => (string) $data['nama_pelanggan'],
            ':total_item' => (int) $data['total_item'],
            ':total_harga' => number_format((float) $data['total_harga'], 2, '.', ''),
            ':jumlah_bayar' => number_format((float) $data['jumlah_bayar'], 2, '.', ''),
            ':kembalian' => number_format((float) $data['kembalian'], 2, '.', ''),
            ':status_pesanan' => (string) ($data['status_pesanan'] ?? 'Menunggu'),
            ':catatan' => $data['catatan'],
            ':tanggal_transaksi' => (string) ($data['tanggal_transaksi'] ?? date('Y-m-d H:i:s')),
        ]);

        return (int) $this->lastInsertId();
    }

    /**
     * Memperbarui data header transaksi berdasarkan ID.
     *
     * @param array<string, mixed> $data
     */
    public function update(int $id, array $data): bool
    {
        $sql = 'UPDATE transactions
                SET
                    metode_pembayaran_id = :metode_pembayaran_id,
                    nama_pelanggan = :nama_pelanggan,
                    total_item = :total_item,
                    total_harga = :total_harga,
                    jumlah_bayar = :jumlah_bayar,
                    kembalian = :kembalian,
                    status_pesanan = :status_pesanan,
                    catatan = :catatan
                WHERE id = :id';

        $stmt = $this->executeQuery($sql, [
            ':metode_pembayaran_id' => (int) $data['metode_pembayaran_id'],
            ':nama_pelanggan' => (string) $data['nama_pelanggan'],
            ':total_item' => (int) $data['total_item'],
            ':total_harga' => number_format((float) $data['total_harga'], 2, '.', ''),
            ':jumlah_bayar' => number_format((float) $data['jumlah_bayar'], 2, '.', ''),
            ':kembalian' => number_format((float) $data['kembalian'], 2, '.', ''),
            ':status_pesanan' => (string) ($data['status_pesanan'] ?? 'Menunggu'),
            ':catatan' => $data['catatan'],
            ':id' => $id,
        ]);

        return $stmt->rowCount() >= 0;
    }

    /**
     * Menghapus transaksi berdasarkan ID.
     */
    public function delete(int $id): bool
    {
        $stmt = $this->executeQuery('DELETE FROM transactions WHERE id = :id', [':id' => $id]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Menyusun klausa WHERE SARGable agar query 500k baris tetap menggunakan index.
     *
     * @param array<string, mixed> $filters
     * @return array{sql: string, params: array<string, mixed>}
     */
    private function buildFilterWhere(array $filters): array
    {
        $conditions = [];
        $params = [];

        $rawSearch = (string) ($filters['search'] ?? ($filters['no_nota'] ?? ''));
        $kw = trim(ltrim(trim($rawSearch), '#'));
        if ($kw !== '') {
            $conditions[] = '(t.kode_transaksi LIKE :search_nota OR t.nama_pelanggan LIKE :search_customer)';
            $upperKw = strtoupper($kw);
            $params[':search_nota'] = str_starts_with($upperKw, 'TRX')
                ? $kw . '%'
                : '%' . $kw . '%';
            $params[':search_customer'] = '%' . $kw . '%';
        }

        if (isset($filters['metode_pembayaran_id']) && (int) $filters['metode_pembayaran_id'] > 0) {
            $conditions[] = 't.metode_pembayaran_id = :metode_id';
            $params[':metode_id'] = (int) $filters['metode_pembayaran_id'];
        }

        if (!empty($filters['dari'])) {
            $dari = trim((string) $filters['dari']);
            $conditions[] = 't.tanggal_transaksi >= :dari';
            $params[':dari'] = strlen($dari) === 10 ? $dari . ' 00:00:00' : $dari;
        }

        if (!empty($filters['sampai'])) {
            $sampai = trim((string) $filters['sampai']);
            $conditions[] = 't.tanggal_transaksi <= :sampai';
            $params[':sampai'] = strlen($sampai) === 10 ? $sampai . ' 23:59:59' : $sampai;
        }

        return [
            'sql' => !empty($conditions) ? 'WHERE ' . implode(' AND ', $conditions) : '',
            'params' => $params,
        ];
    }
}
