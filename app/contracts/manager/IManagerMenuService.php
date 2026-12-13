<?php

declare(strict_types=1);

interface IManagerMenuService
{
    public function getAll(?string $kategori = null, ?string $keyword = null): array;

    public function create(array $payload): array;

    public function update(int $id, array $payload): array;

    public function delete(int $id): void;
}
