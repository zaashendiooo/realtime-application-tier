<?php

declare(strict_types=1);

interface IManagerMenuRepository
{
    public function findAll(?string $kategori = null, ?string $keyword = null): array;

    public function findById(int $id): ?array;

    public function existsKode(string $kodeMenu, ?int $excludeId = null): bool;

    public function generateNextKode(int $kategoriId): string;

    public function insert(array $data): int;

    public function update(int $id, array $data): bool;

    public function hasTransactionHistory(int $id): bool;

    public function delete(int $id): bool;
}
