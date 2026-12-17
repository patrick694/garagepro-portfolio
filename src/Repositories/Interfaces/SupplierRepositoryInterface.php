<?php

declare(strict_types=1);

namespace GaragePro\Repositories\Interfaces;

interface SupplierRepositoryInterface
{
    public function findAll(): array;
    public function findById(int $id): ?array;
    public function findByCategory(string $category): array;
    public function findActive(): array;
    public function search(string $query): array;
    public function paginate(int $page = 1, int $perPage = 50, array $filters = []): array;
    public function create(array $data): ?int;
    public function update(int $id, array $data): bool;
    public function delete(int $id): bool;
    public function generateSupplierNumber(): string;

    // Credentials
    public function getCredentials(int $supplierId): ?array;
    public function saveCredentials(int $supplierId, array $credentials): bool;

    // Contactpersonen
    public function getContacts(int $supplierId): array;
    public function addContact(int $supplierId, array $contact): ?int;
    public function deleteContact(int $contactId): bool;
}
