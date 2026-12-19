<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Response;
use GaragePro\Services\CustomerService;
use GaragePro\Validators\CustomerValidator;

class CustomerController extends ResourceController
{
    protected string $table = 'customers';
    protected string $entityName = 'Klant';
    protected string $resourceName = 'customer';
    protected ?string $validatorClass = CustomerValidator::class;
    protected array $filterableColumns = ['type', 'is_active'];
    // Monteur ziet klantnaam, geen contact-/adres-/btw-PII.
    protected array $sensitiveFields = [
        'email' => ['receptie', 'boekhouding'],
        'phone' => ['receptie', 'boekhouding'],
        'address' => ['receptie', 'boekhouding'],
        'city' => ['receptie', 'boekhouding'],
        'postal_code' => ['receptie', 'boekhouding'],
        'vat_number' => ['receptie', 'boekhouding'],
        'notes' => ['receptie', 'boekhouding'],
        'gdpr_consent' => ['receptie', 'boekhouding'],
        'gdpr_consent_date' => ['receptie', 'boekhouding'],
        'gdpr_erased_at' => ['receptie', 'boekhouding'],
        'gdpr_erased_by' => ['receptie', 'boekhouding'],
    ];
    protected array $searchColumns = ['id', 'customer_number', 'name', 'first_name', 'company_name', 'email', 'phone', 'city', 'vat_number'];
    protected array $allowedColumns = [
        'customer_number', 'type', 'name', 'first_name', 'company_name', 'email', 'phone',
        'address', 'city', 'postal_code', 'country', 'vat_number',
        'notes', 'gdpr_consent', 'gdpr_consent_date', 'last_visit', 'is_active',
    ];

    private ?CustomerService $customerService = null;

    protected function beforeDestroy(array $existing): ?\GaragePro\Core\Response
    {
        $count = \GaragePro\Core\Database::fetchOne(
            'SELECT (SELECT COUNT(*) FROM workorders WHERE customer_id = ?)
                  + (SELECT COUNT(*) FROM invoices WHERE customer_id = ?) AS c',
            [(int) $existing['id'], (int) $existing['id']]
        );
        if ((int) ($count['c'] ?? 0) > 0) {
            return $this->error(
                'Klant heeft werkorders/facturen en kan niet verwijderd worden',
                'HAS_RELATIONS',
                [],
                422
            );
        }
        return null;
    }

    private function getCustomerService(): CustomerService
    {
        return $this->customerService ??= new CustomerService();
    }

    // ── CREATE CUSTOMER WITH AUTO-GENERATED NUMBER ─────────────────────

    /**
     * POST /api/v1/customers
     *
     * Override parent store() to auto-generate customer_number
     * Format: KL-00001, KL-00002, etc.
     */
    public function store(): Response
    {
        try {
            $this->requirePermission($this->getResourceName(), 'store');
            $data = $this->getRequest()->getJson();
            if ($unknownError = $this->rejectUnknownFields($data)) {
                return $unknownError;
            }

            if ($validationError = $this->validatePayload($data, true)) {
                return $validationError;
            }

            // Klantnummer is server-side; retry bij een race op de
            // unique index in plaats van een 500.
            $id = null;
            for ($attempt = 0; $attempt < 3 && !$id; $attempt++) {
                $data['customer_number'] = $this->getCustomerService()->generateCustomerNumber();
                try {
                    $id = $this->getRepo()->create($data);
                } catch (\GaragePro\Exceptions\DatabaseException $e) {
                    if ($attempt === 2 || !$e->isDuplicateEntry()) {
                        throw $e;
                    }
                }
            }

            return $this->success($this->getRepo()->findById((int) $id) ?? ['id' => $id], 201);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->handleInternalError("{$this->entityName} store error", $e);
        }
    }

    // ── GDPR Art. 17 — Recht op vergetelheid ──────────────────────────

    /**
     * POST /api/v1/customers/{id}/gdpr-erase
     *
     * Anonimiseert persoonsgegevens. Financiële records (facturen, kasboek)
     * worden NIET verwijderd (7-jaar bewaarplicht Belgisch boekhoudrecht).
     * Werkorders en voertuigen worden geanonimiseerd.
     */
    public function gdprErase(): Response
    {
        try {
            $user = $this->requirePermission('customer', 'gdpr_erase');
            $id = (int) $this->getRequest()->getParam('id');

            $customer = $this->getRepo()->findById($id);
            if (!$customer) {
                return $this->notFound('Klant niet gevonden');
            }

            $this->getCustomerService()->eraseForGdpr(
                $id,
                (int) ($user['user_id'] ?? 0),
                $customer['name'] ?? null
            );

            return $this->success([
                'message' => 'Klantgegevens geanonimiseerd conform GDPR Art. 17',
                'customer_id' => $id,
                'note' => 'Financiële records (facturen, kasboek) zijn behouden conform Belgische bewaarplicht (7 jaar).',
            ]);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            $this->logger->error('GDPR erasure failed', ['error' => $e->getMessage(), 'customer_id' => $id ?? null]);
            return $this->error('GDPR verwijdering mislukt', 'GDPR_ERROR', [], 500);
        }
    }

    // ── GDPR Art. 20 — Recht op dataportabiliteit ─────────────────────

    /**
     * GET /api/v1/customers/{id}/gdpr-export
     *
     * Exporteert alle persoonsgegevens van de klant in een gestructureerd
     * JSON formaat (machine-leesbaar, conform Art. 20).
     */
    public function gdprExport(): Response
    {
        try {
            $this->requirePermission('customer', 'gdpr_export');
            $id = (int) $this->getRequest()->getParam('id');

            $customer = $this->getRepo()->findById($id);
            if (!$customer) {
                return $this->notFound('Klant niet gevonden');
            }

            $export = $this->getCustomerService()->buildGdprExport($id, $customer);

            $this->logger->info('GDPR data export', ['customer_id' => $id]);

            return $this->success($export);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            $this->logger->error('GDPR export failed', ['error' => $e->getMessage()]);
            return $this->error('GDPR export mislukt', 'GDPR_ERROR', [], 500);
        }
    }
}
