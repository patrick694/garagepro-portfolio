<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Controller;
use GaragePro\Core\Response;
use GaragePro\Services\SupplierService;
use GaragePro\Exceptions\ValidationException;
use GaragePro\Exceptions\ResourceNotFoundException;

/**
 * Supplier Controller — V2
 */
class SupplierController extends Controller
{
    /** Client-zetbare leveranciersvelden (nummer/timestamps zijn server-side). */
    private const FIELDS = [
            'name', 'contact_person', 'email', 'email_invoicing', 'email_orders',
            'phone', 'phone2', 'mobile', 'website', 'address', 'postal_code',
            'city', 'country', 'language', 'vat_number', 'vat_percentage',
            'customer_number', 'iban', 'category', 'result_account',
            'hide_prices_on_order', 'avg_delivery_days', 'type', 'payment_terms',
            'minimum_order_amount', 'status', 'is_active', 'notes',
        ];

    /** Financiële leveranciersvelden: niet voor monteur. */
    private const SENSITIVE = [
        'iban' => ['receptie', 'boekhouding'],
        'result_account' => ['receptie', 'boekhouding'],
        'vat_number' => ['receptie', 'boekhouding'],
        'payment_terms' => ['receptie', 'boekhouding'],
        'minimum_order_amount' => ['receptie', 'boekhouding'],
        'notes' => ['receptie', 'boekhouding'],
        'email_invoicing' => ['receptie', 'boekhouding'],
    ];

    private SupplierService $service;

    public function __construct(?\GaragePro\Core\Request $request = null)
    {
        parent::__construct($request);
        $this->service = new SupplierService();
    }

    /**
     * GET /api/suppliers?page=&per_page=&status=&category=&search=
     */
    public function index(): Response
    {
        try {
            $this->requirePermission('supplier', 'index');
            $pagination = $this->getPaginationParams();

            $filters = [];
            if ($status = $this->getRequest()->getQuery('status')) {
                $filters['status'] = $status;
            }
            if ($category = $this->getRequest()->getQuery('category')) {
                $filters['category'] = $category;
            }
            if ($search = $this->getRequest()->getQuery('search')) {
                $filters['search'] = $search;
            }

            if ($this->getRequest()->getQuery('all') === '1') {
                $this->requireRole('admin');
                $items = $this->service->getActiveSuppliers();
                return $this->success(['items' => $items, 'total' => count($items)]);
            }

            $data = $this->service->getAllSuppliers($pagination['page'], $pagination['per_page'], $filters);
            foreach (['items', 'data'] as $key) {
                if (isset($data[$key]) && is_array($data[$key])) {
                    $data[$key] = $this->filterRowsForRole($data[$key], self::SENSITIVE);
                }
            }
            return $this->success($data);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            $this->logger->error('Error in index', ['error' => $e->getMessage()]);
            return $this->error('Interne fout', 'INTERNAL_ERROR', [], 500);
        }
    }

    /**
     * GET /api/suppliers/{id}
     */
    public function show(): Response
    {
        try {
            $this->requirePermission('supplier', 'show');
            $id = (int)$this->getRequest()->getParam('id');
            $supplier = $this->service->getSupplierById($id);

            if (!$supplier) {
                return $this->notFound('Leverancier niet gevonden');
            }

            return $this->success(
                $this->filterFieldsForRole($supplier, self::SENSITIVE)
            );
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->error('Interne fout', 'INTERNAL_ERROR', [], 500);
        }
    }

    /**
     * POST /api/suppliers
     */
    public function store(): Response
    {
        try {
            $this->requirePermission('supplier', 'store');
            $data = $this->getRequest()->getJson();
            if ($unknownError = $this->unknownFieldsError($data, self::FIELDS)) {
                return $unknownError;
            }

            $supplierId = $this->service->createSupplier($data);

            return $this->success(['id' => $supplierId], 201);
        } catch (ValidationException $e) {
            return $this->error($e->getMessage(), 'VALIDATION_ERROR', [], 422);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->handleInternalError('Supplier store error', $e);
        }
    }

    /**
     * PUT /api/suppliers/{id}
     */
    public function update(): Response
    {
        try {
            $this->requirePermission('supplier', 'update');
            $id = (int)$this->getRequest()->getParam('id');
            $data = $this->getRequest()->getJson();
            if ($unknownError = $this->unknownFieldsError($data, self::FIELDS)) {
                return $unknownError;
            }

            $this->service->updateSupplier($id, $data);

            return $this->success(['id' => $id, 'message' => 'Leverancier bijgewerkt']);
        } catch (ResourceNotFoundException $e) {
            return $this->notFound($e->getMessage());
        } catch (ValidationException $e) {
            return $this->error($e->getMessage(), 'VALIDATION_ERROR', [], 422);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->handleInternalError('Supplier update error', $e);
        }
    }

    /**
     * DELETE /api/suppliers/{id}
     */
    public function destroy(): Response
    {
        try {
            $this->requirePermission('supplier', 'destroy');
            $id = (int)$this->getRequest()->getParam('id');

            $this->service->deleteSupplier($id);

            return $this->success(['message' => 'Leverancier verwijderd']);
        } catch (ResourceNotFoundException $e) {
            return $this->notFound($e->getMessage());
        } catch (ValidationException $e) {
            return $this->error($e->getMessage(), 'VALIDATION_ERROR', [], 422);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->error('Interne fout', 'INTERNAL_ERROR', [], 500);
        }
    }

    /**
     * GET /api/suppliers/search?q=
     */
    public function search(): Response
    {
        try {
            $this->requirePermission('supplier', 'search');
            $query = $this->getRequest()->getQuery('q', '');

            if (mb_strlen($query) < 2) {
                return $this->error('Zoektekst moet minimaal 2 tekens zijn', 'VALIDATION_ERROR', [], 422);
            }

            $results = $this->service->searchSuppliers($query);
            return $this->success(
                $this->filterRowsForRole($results, self::SENSITIVE)
            );
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->error('Interne fout', 'INTERNAL_ERROR', [], 500);
        }
    }

    /**
     * GET /api/suppliers/categories
     */
    public function categories(): Response
    {
        try {
            $this->requirePermission('supplier', 'categories');

            $categories = [
                ['value' => 'onderdelen', 'label' => 'Onderdelen'],
                ['value' => 'elektronica', 'label' => 'Elektronica'],
                ['value' => 'banden', 'label' => 'Banden'],
                ['value' => 'olie_vloeistoffen', 'label' => 'Olie & Vloeistoffen'],
                ['value' => 'carrosserie', 'label' => 'Carrosserie'],
                ['value' => 'gereedschap', 'label' => 'Gereedschap'],
                ['value' => 'diensten', 'label' => 'Diensten'],
                ['value' => 'overig', 'label' => 'Overig'],
            ];

            return $this->success($categories);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->error('Interne fout', 'INTERNAL_ERROR', [], 500);
        }
    }

    // ── Credentials ────────────────────────────────────────────────────

    /**
     * GET /api/suppliers/{id}/credentials
     */
    public function getCredentials(): Response
    {
        try {
            $this->requirePermission('supplier', 'credentials');
            $id = (int)$this->getRequest()->getParam('id');
            $credentials = $this->service->getSupplierCredentials($id);

            if (!$credentials) {
                return $this->notFound('Credentials niet gevonden');
            }

            return $this->success($credentials);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->error('Interne fout', 'INTERNAL_ERROR', [], 500);
        }
    }

    /**
     * POST /api/suppliers/{id}/credentials
     */
    public function saveCredentials(): Response
    {
        try {
            $this->requirePermission('supplier', 'credentials');
            $id = (int)$this->getRequest()->getParam('id');
            $data = $this->getRequest()->getJson();
            if (
                $unknownError = $this->unknownFieldsError($data, [
                    'api_key', 'api_endpoint', 'portal_url', 'username',
                    'password', 'auth_token', 'token_expires_at', 'is_active',
                ])
            ) {
                return $unknownError;
            }

            $this->service->saveSupplierCredentials($id, $data);

            return $this->success(['message' => 'Credentials opgeslagen']);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->handleInternalError('Supplier saveCredentials error', $e);
        }
    }

    // ── Contactpersonen ────────────────────────────────────────────────

    /**
     * GET /api/suppliers/{id}/contacts
     */
    public function getContacts(): Response
    {
        try {
            $this->requirePermission('supplier', 'contacts');
            $id = (int)$this->getRequest()->getParam('id');
            $contacts = $this->service->getContacts($id);

            return $this->success($contacts);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->error('Interne fout', 'INTERNAL_ERROR', [], 500);
        }
    }

    /**
     * POST /api/suppliers/{id}/contacts
     */
    public function addContact(): Response
    {
        try {
            $this->requirePermission('supplier', 'contacts');
            $id = (int)$this->getRequest()->getParam('id');
            $data = $this->getRequest()->getJson();
            if (
                $unknownError = $this->unknownFieldsError($data, [
                    'name', 'function_title', 'email', 'phone', 'mobile',
                    'is_primary', 'notes',
                ])
            ) {
                return $unknownError;
            }

            $contactId = $this->service->addContact($id, $data);

            return $this->success(['id' => $contactId], 201);
        } catch (ValidationException $e) {
            return $this->error($e->getMessage(), 'VALIDATION_ERROR', [], 422);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->handleInternalError('Supplier addContact error', $e);
        }
    }

    /**
     * DELETE /api/suppliers/{id}/contacts/{contactId}
     */
    public function deleteContact(): Response
    {
        try {
            $this->requirePermission('supplier', 'contacts');
            $contactId = (int)$this->getRequest()->getParam('contactId');

            $this->service->deleteContact($contactId);

            return $this->success(['message' => 'Contactpersoon verwijderd']);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->error('Interne fout', 'INTERNAL_ERROR', [], 500);
        }
    }
}
