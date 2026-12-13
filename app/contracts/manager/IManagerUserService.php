<?php

declare(strict_types=1);

interface IManagerUserService
{
    public function getAll(?string $role = null, ?string $keyword = null): array;

    public function create(array $payload): array;

    public function update(int $id, array $payload): array;

    public function delete(int $id): void;
}
