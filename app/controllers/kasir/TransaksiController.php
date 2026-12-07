<?php

declare(strict_types=1);

/**
 * Controller HTTP CRUD Transaksi Kasir (mendukung pagination 500k data).
 */
class TransaksiController extends Controller
{
    private TransaksiService $transaksiService;

    public function __construct(?TransaksiService $transaksiService = null)
    {
        $this->transaksiService = $transaksiService ?? new TransaksiService();
    }

    /**
     * GET /api/transaksi?page=1&limit=15&no_nota=...&metode=...&dari=...&sampai=...
     */
    public function index(): void
    {
        $result = $this->transaksiService->getPaginated($_GET);

        $this->success(
            $result['data'],
            'Daftar riwayat transaksi berhasil diambil',
            200,
            ['pagination' => $result['pagination']]
        );
    }

    /**
     * GET /api/transaksi/{id}
     */
    public function show(int|string $id): void
    {
        $transaksi = $this->transaksiService->getByIdOrKode($id);
        $this->success($transaksi, 'Detail transaksi berhasil diambil');
    }

    /**
     * POST /api/transaksi
     */
    public function store(): void
    {
        $input = $this->getJsonInput();
        $transaksi = $this->transaksiService->create($input);
        $this->success($transaksi, 'Transaksi berhasil disimpan', 201);
    }

    /**
     * PUT /api/transaksi/{id}
     */
    public function update(int|string $id): void
    {
        $input = $this->getJsonInput();
        $transaksi = $this->transaksiService->update($id, $input);
        $this->success($transaksi, 'Transaksi berhasil diperbarui', 200);
    }

    /**
     * DELETE /api/transaksi/{id}
     */
    public function destroy(int|string $id): void
    {
        $deleted = $this->transaksiService->delete($id);
        $this->success($deleted, 'Transaksi berhasil dihapus', 200);
    }
}
