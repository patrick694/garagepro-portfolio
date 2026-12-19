<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Validators\EmployeeValidator;
use GaragePro\Core\Response;

class EmployeeController extends ResourceController
{
    protected string $table = 'employees';
    protected string $entityName = 'Medewerker';
    protected string $resourceName = 'employee';
    protected ?string $validatorClass = EmployeeValidator::class;
    protected array $filterableColumns = ['role', 'is_active'];
    // Uurtarief = kostprijs: alleen admin/boekhouding. Contactgegevens
    // niet voor monteur-collega's.
    protected array $sensitiveFields = [
        'hourly_rate' => ['boekhouding'],
        'email' => ['receptie', 'boekhouding'],
        'phone' => ['receptie', 'boekhouding'],
        'start_date' => ['receptie', 'boekhouding'],
    ];
    protected array $searchColumns = ['name', 'first_name', 'email', 'function_title'];
    protected array $allowedColumns = [
        'name', 'first_name', 'email', 'phone', 'function_title',
        'role', 'hourly_rate', 'is_active', 'start_date',
    ];

    public function store(): Response
    {
        try {
            $this->requirePermission($this->resourceName, 'store');
            $data = $this->getRequest()->getJson();
            if ($unknownError = $this->rejectUnknownFields($data)) {
                return $unknownError;
            }

            $validator = new EmployeeValidator(true);
            if (!$validator->validate($data)) {
                return $this->error('Validatie mislukt', 'VALIDATION_ERROR', $validator->getErrors(), 422);
            }
            // first_name is NOT NULL zonder default in de DB; zonder
            // deze default gaf aanmaken zonder voornaam een 500.
            $data['first_name'] ??= '';

            $id = $this->getRepo()->create($data);
            return $this->success($this->getRepo()->findById((int) $id) ?? ['id' => $id], 201);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->handleInternalError("{$this->entityName} store error", $e);
        }
    }

    public function update(): Response
    {
        try {
            $this->requirePermission($this->resourceName, 'update');
            $id = (int)$this->getRequest()->getParam('id');
            $data = $this->getRequest()->getJson();
            if ($unknownError = $this->rejectUnknownFields($data)) {
                return $unknownError;
            }

            $validator = new EmployeeValidator(false);
            if (!$validator->validate($data)) {
                return $this->error('Validatie mislukt', 'VALIDATION_ERROR', $validator->getErrors(), 422);
            }

            if (!$this->getRepo()->findById($id)) {
                return $this->notFound("{$this->entityName} niet gevonden");
            }
            if ($data === []) {
                return $this->error('Geen velden om bij te werken', 'VALIDATION_ERROR', [], 422);
            }
            $this->getRepo()->updateRecord($id, $data);
            return $this->success(['id' => $id]);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->handleInternalError("{$this->entityName} update error", $e);
        }
    }
}
