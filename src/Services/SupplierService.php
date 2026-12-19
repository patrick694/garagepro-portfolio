<?php

declare(strict_types=1);

namespace GaragePro\Services;

use GaragePro\Core\Database;
use GaragePro\Core\Service;
use GaragePro\Repositories\Implementations\MySQLSupplierRepository;
use GaragePro\Repositories\Interfaces\SupplierRepositoryInterface;
use GaragePro\Validators\SupplierValidator;
use GaragePro\Exceptions\ValidationException;
use GaragePro\Exceptions\ResourceNotFoundException;

/**
 * Supplier Service — V2
 *
 * Business logic voor leveranciersbeheer incl. contactpersonen,
 * credentials, categorieën, zoek en filtering.
 */
class SupplierService extends Service
{
    private SupplierRepositoryInterface $repository;

    public function __construct(?SupplierRepositoryInterface $repository = null)
    {
        parent::__construct();
        $this->repository = $repository ?? new MySQLSupplierRepository();
    }

    /**
     * Gepagineerde lijst met optionele filtering.
     */
    public function getAllSuppliers(int $page = 1, int $perPage = 50, array $filters = []): array
    {
        $this->logInfo('Fetching suppliers', ['page' => $page, 'perPage' => $perPage, 'filters' => $filters]);
        return $this->repository->paginate($page, $perPage, $filters);
    }

    public function getSupplierById(int $id): ?array
    {
        $this->logInfo('Fetching supplier', ['supplier_id' => $id]);
        $supplier = $this->repository->findById($id);

        if ($supplier) {
            // Voeg contactpersonen toe
            $supplier['contacts'] = $this->repository->getContacts($id);
        }

        return $supplier;
    }

    public function getSuppliersByCategory(string $category): array
    {
        $this->logInfo('Fetching suppliers by category', ['category' => $category]);
        return $this->repository->findByCategory($category);
    }

    public function getActiveSuppliers(): array
    {
        $this->logInfo('Fetching active suppliers');
        return $this->repository->findActive();
    }

    public function searchSuppliers(string $query): array
    {
        $this->logInfo('Searching suppliers', ['query' => $query]);
        return $this->repository->search($query);
    }

    /**
     * Maak nieuwe leverancier aan met automatisch leveranciersnummer.
     */
    public function createSupplier(array $data): ?int
    {
        $validator = new SupplierValidator();
        if (!$validator->validate($data)) {
            $this->logError('Supplier validation failed', $validator->getErrors());
            throw new ValidationException('Validatie mislukt: ' . implode(', ', $validator->getErrorsFlat()));
        }

        // Leveranciersnummer is server-side (retry hieronder bij race).
        unset($data['supplier_number']);

        // Defaults
        $data['status'] = $data['status'] ?? 'actief';
        $data['is_active'] = 1;
        $data['language'] = $data['language'] ?? 'Nederlands';
        $data['country'] = $data['country'] ?? 'België';
        $data['vat_percentage'] = $data['vat_percentage'] ?? 21.00;
        $data['payment_terms'] = $data['payment_terms'] ?? 30;
        $data['created_at'] = date('Y-m-d H:i:s');
        $data['updated_at'] = date('Y-m-d H:i:s');

        $supplierId = null;
        for ($attempt = 0; $attempt < 3 && !$supplierId; $attempt++) {
            $data['supplier_number'] = $this->repository->generateSupplierNumber();
            try {
                $supplierId = $this->repository->create($data);
            } catch (\GaragePro\Exceptions\DatabaseException $e) {
                if ($attempt === 2 || !$e->isDuplicateEntry()) {
                    throw $e;
                }
            }
        }
        $this->logInfo('Supplier created', ['supplier_id' => $supplierId, 'number' => $data['supplier_number']]);

        return $supplierId;
    }

    public function updateSupplier(int $id, array $data): bool
    {
        $existing = $this->repository->findById($id);
        if (!$existing) {
            throw new ResourceNotFoundException('Leverancier niet gevonden');
        }

        // Merge en valideer
        $merged = array_merge($existing, $data);
        $validator = new SupplierValidator();
        if (!$validator->validate($merged)) {
            $this->logError('Supplier validation failed', $validator->getErrors());
            throw new ValidationException('Validatie mislukt: ' . implode(', ', $validator->getErrorsFlat()));
        }

        $result = $this->repository->update($id, $data);
        $this->logInfo('Supplier updated', ['supplier_id' => $id]);
        return $result;
    }

    /**
     * Pure guard (testbaar zonder DB): een leverancier met bestellingen
     * kan niet verwijderd worden (FK orders.supplier_id); dat is een
     * validatiefout (422), geen interne fout (500).
     */
    public static function assertDeletable(int $orderCount): void
    {
        if ($orderCount > 0) {
            throw new ValidationException(
                'Leverancier heeft bestellingen en kan niet verwijderd worden'
            );
        }
    }

    public function deleteSupplier(int $id): bool
    {
        $existing = $this->repository->findById($id);
        if (!$existing) {
            throw new ResourceNotFoundException('Leverancier niet gevonden');
        }
        $orders = Database::fetchOne(
            'SELECT COUNT(*) AS c FROM orders WHERE supplier_id = ?',
            [$id]
        );
        self::assertDeletable((int) ($orders['c'] ?? 0));

        $this->logInfo('Deleting supplier', ['supplier_id' => $id]);
        return $this->repository->delete($id);
    }

    // ── Credentials ────────────────────────────────────────────────────

    /**
     * Credentials voor de API: alleen maskers + has_*-vlaggen, nooit
     * plaintext secrets (ook niet voor admin — wie ze nodig heeft
     * zet ze opnieuw). Interne code die het echte secret nodig heeft
     * gebruikt de repository direct.
     */
    public function getSupplierCredentials(int $id): ?array
    {
        $this->logInfo('Fetching supplier credentials', ['supplier_id' => $id]);
        $row = $this->repository->getCredentials($id);
        if ($row === null) {
            return null;
        }
        foreach (['api_key', 'password', 'auth_token'] as $field) {
            $value = (string) ($row[$field] ?? '');
            $row['has_' . $field] = $value !== '';
            $row[$field . '_masked'] = $value === ''
                ? ''
                : str_repeat('*', max(0, strlen($value) - 4)) . substr($value, -4);
            unset($row[$field]);
        }
        $username = (string) ($row['username'] ?? '');
        $row['has_username'] = $username !== '';
        $row['username_masked'] = $username === ''
            ? ''
            : substr($username, 0, 2) . str_repeat('*', max(0, strlen($username) - 2));
        unset($row['username']);
        return $row;
    }

    public function saveSupplierCredentials(int $id, array $credentials): bool
    {
        $this->logInfo('Saving supplier credentials', ['supplier_id' => $id]);
        // Lege of gemaskeerde secret-waarden nooit opslaan: dat zou
        // het echte secret overschrijven met het masker uit de GET.
        foreach (['api_key', 'password', 'auth_token'] as $field) {
            if (isset($credentials[$field])) {
                $value = (string) $credentials[$field];
                if ($value === '' || preg_match('/^\*+/', $value) === 1) {
                    unset($credentials[$field]);
                }
            }
        }
        return $this->repository->saveCredentials($id, $credentials);
    }

    // ── Contactpersonen ────────────────────────────────────────────────

    public function getContacts(int $supplierId): array
    {
        return $this->repository->getContacts($supplierId);
    }

    public function addContact(int $supplierId, array $contact): ?int
    {
        if (empty($contact['name'])) {
            throw new ValidationException('Naam contactpersoon is verplicht');
        }
        $this->logInfo('Adding supplier contact', ['supplier_id' => $supplierId]);
        return $this->repository->addContact($supplierId, $contact);
    }

    public function deleteContact(int $contactId): bool
    {
        $this->logInfo('Deleting supplier contact', ['contact_id' => $contactId]);
        return $this->repository->deleteContact($contactId);
    }
}
