<?php

declare(strict_types=1);

interface IManagerUserRepository
{
    public function findAll(?string $roleFilter = null, ?string $keyword = null): array;

    public function findById(int $id): ?array;

    public function findRoleIdByName(string $roleName): ?int;

    public function existsUsername(string $username, ?int $excludeId = null): bool;

    public function insert(array $data): int;

    public function update(int $id, array $data): bool;

    public function hasTransactions(int $id): bool;

    public function delete(int $id): bool;
}
