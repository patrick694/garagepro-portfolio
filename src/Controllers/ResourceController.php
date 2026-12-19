<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Controller;
use GaragePro\Core\GenericRepository;
use GaragePro\Core\Response;

/**
 * ResourceController — Abstract base for standard CRUD endpoints.
 *
 * Subclasses only need to set:
 *   $table, $allowedColumns, $searchColumns, $entityName
 *
 * Provides: index, show, store, update, destroy, search
 */
abstract class ResourceController extends Controller
{
    protected string $table;
    protected array $allowedColumns = [];
    protected array $searchColumns = [];
    protected string $entityName = 'item';
    protected string $resourceName = '';  // RBAC resource key, bijv. 'customer', 'invoice'
    protected array $filterableColumns = [];
    protected ?string $validatorClass = null;
    /**
     * Onbekende payload-velden afwijzen met 422. Standaard aan voor
     * alle resources; alleen uitzetten met een gedocumenteerde reden.
     */
    protected bool $strictFields = true;
    /**
     * Gevoelige velden per rol: veld => rollen die ze mogen zien
     * (admin altijd). Wordt in decorateItem() toegepast op index/
     * show/search/?all, zodat bv. monteur geen uurtarieven of
     * inkoopprijzen ziet.
     *
     * @var array<string, string[]>
     */
    protected array $sensitiveFields = [];

    /**
     * @param array<string, mixed> $data
     * @param string[] $extraAllowed
     */
    protected function rejectUnknownFields(array $data, array $extraAllowed = []): ?Response
    {
        if (!$this->strictFields) {
            return null;
        }
        return $this->unknownFieldsError($data, [...$this->allowedColumns, ...$extraAllowed]);
    }

    /**
     * Get RBAC resource name. Falls back to lowercase entityName.
     */
    protected function getResourceName(): string
    {
        return $this->resourceName ?: strtolower($this->entityName);
    }

    private ?GenericRepository $repo = null;

    protected function getRepo(): GenericRepository
    {
        if ($this->repo === null) {
            $this->repo = new GenericRepository($this->table, $this->allowedColumns, $this->searchColumns);
        }
        return $this->repo;
    }

    /**
     * GET /api/v1/{resource}
     */
    public function index(): Response
    {
        try {
            $this->requirePermission($this->getResourceName(), 'index');
            $pagination = $this->getPaginationParams();

            $filters = [];
            foreach ($this->filterableColumns as $col) {
                $val = $this->getRequest()->getQuery($col);
                if ($val !== null && $val !== '') {
                    $filters[$col] = $val;
                }
            }
            if ($search = $this->getRequest()->getQuery('search')) {
                $filters['search'] = $search;
            }

            // ?all=1 = volledige dump zonder paginering: alleen admin.
            // Andere rollen gebruiken de gepagineerde lijst (met
            // veld-filter), geen bulk-PII-export.
            if ($this->getRequest()->getQuery('all') === '1') {
                $this->requireRole('admin');
                $items = array_map(fn(array $row): array => $this->decorateItem($row), $this->getRepo()->findAll());
                return $this->success(['items' => $items, 'total' => count($items)]);
            }

            $data = $this->getRepo()->paginateFiltered($pagination['page'], $pagination['per_page'], $filters);
            if (isset($data['items']) && is_array($data['items'])) {
                $data['items'] = array_map(
                    fn(array $row): array => $this->decorateItem($row),
                    $data['items']
                );
            }
            return $this->success($data);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            $this->logger->error("{$this->entityName} index error", ['error' => $e->getMessage()]);
            return $this->error('Interne fout', 'INTERNAL_ERROR', [], 500);
        }
    }

    /**
     * GET /api/v1/{resource}/{id}
     */
    public function show(): Response
    {
        try {
            $this->requirePermission($this->getResourceName(), 'show');
            $id = (int)$this->getRequest()->getParam('id');
            $item = $this->getRepo()->findById($id);

            if (!$item) {
                return $this->notFound("{$this->entityName} niet gevonden");
            }

            return $this->success($this->decorateItem($item));
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->error('Interne fout', 'INTERNAL_ERROR', [], 500);
        }
    }

    /**
     * POST /api/v1/{resource}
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

            if ($guard = $this->beforeStoreGuard($data)) {
                return $guard;
            }
            $data = $this->beforeStore($data);
            $id = $this->getRepo()->create($data);

            $created = $this->getRepo()->findById((int) $id);
            return $this->success($created !== null ? $this->decorateItem($created) : ['id' => $id], 201);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->handleInternalError("{$this->entityName} store error", $e);
        }
    }

    /**
     * PUT /api/v1/{resource}/{id}
     */
    public function update(): Response
    {
        try {
            $this->requirePermission($this->getResourceName(), 'update');
            $id = (int)$this->getRequest()->getParam('id');
            $data = $this->getRequest()->getJson();

            if ($unknownError = $this->rejectUnknownFields($data)) {
                return $unknownError;
            }
            if ($validationError = $this->validatePayload($data, false)) {
                return $validationError;
            }

            $existing = $this->getRepo()->findById($id);
            if (!$existing) {
                return $this->notFound("{$this->entityName} niet gevonden");
            }
            if ($data === []) {
                return $this->error('Geen velden om bij te werken', 'VALIDATION_ERROR', [], 422);
            }

            $data = $this->beforeUpdateData($data, $existing);
            if ($guard = $this->beforeUpdate($id, $data, $existing)) {
                return $guard;
            }
            $this->getRepo()->updateRecord($id, $data);

            return $this->success(['id' => $id, 'message' => "{$this->entityName} bijgewerkt"]);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->handleInternalError("{$this->entityName} update error", $e);
        }
    }

    /**
     * DELETE /api/v1/{resource}/{id}
     */
    public function destroy(): Response
    {
        try {
            $this->requirePermission($this->getResourceName(), 'destroy');
            $id = (int)$this->getRequest()->getParam('id');

            $existing = $this->getRepo()->findById($id);
            if (!$existing) {
                return $this->notFound("{$this->entityName} niet gevonden");
            }

            if ($guard = $this->beforeDestroy($existing)) {
                return $guard;
            }
            $this->getRepo()->deleteRecord($id);

            return $this->success(['message' => "{$this->entityName} verwijderd"]);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->error('Interne fout', 'INTERNAL_ERROR', [], 500);
        }
    }

    /**
     * GET /api/v1/{resource}/search?q=
     */
    public function search(): Response
    {
        try {
            $this->requirePermission($this->getResourceName(), 'search');
            $query = $this->getRequest()->getQuery('q', '');

            if (!is_string($query) || mb_strlen($query) < 2) {
                return $this->error('Zoektekst moet minimaal 2 tekens zijn', 'VALIDATION_ERROR', [], 422);
            }

            $results = array_map(
                fn(array $row): array => $this->decorateItem($row),
                $this->getRepo()->search($query)
            );
            return $this->success($results);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->error('Interne fout', 'INTERNAL_ERROR', [], 500);
        }
    }

    protected function beforeStore(array $data): array
    {
        return $data;
    }

    protected function beforeStoreGuard(array $data): ?Response
    {
        return null;
    }

    protected function beforeUpdate(int $id, array $data, array $existing): ?Response
    {
        return null;
    }

    /**
     * Transformeer update-data vóór guard + opslag (bv. VIN-normalisatie).
     *
     * @param array<string, mixed> $data
     * @param array<string, mixed> $existing
     * @return array<string, mixed>
     */
    protected function beforeUpdateData(array $data, array $existing): array
    {
        return $data;
    }

    /**
     * Verrijk een rij voor de API-respons (bv. vin_check_digit_valid).
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    protected function decorateItem(array $row): array
    {
        return $this->filterFieldsForRole($row, $this->sensitiveFields);
    }

    protected function beforeDestroy(array $existing): ?Response
    {
        return null;
    }

    protected function validatePayload(array $data, bool $isNew): ?Response
    {
        if (empty($this->validatorClass) || !class_exists($this->validatorClass)) {
            return null;
        }

        /** @var \GaragePro\Validators\BaseValidator $validator */
        $validator = new ($this->validatorClass)();

        $isValid = $isNew
            ? $validator->validate($data)
            : (method_exists($validator, 'validateUpdate')
                ? $validator->validateUpdate($data)
                : $validator->validate($data));

        if ($isValid) {
            return null;
        }

        return $this->error('Validatie mislukt', 'VALIDATION_ERROR', $validator->getErrors(), 422);
    }
}
