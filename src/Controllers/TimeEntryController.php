<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Validators\TimeEntryValidator;
use GaragePro\Core\Response;

class TimeEntryController extends ResourceController
{
    protected string $table = 'time_entries';
    protected string $entityName = 'Tijdregistratie';
    protected string $resourceName = 'time_entry';
    protected ?string $validatorClass = TimeEntryValidator::class;
    protected array $filterableColumns = ['employee_id', 'status', 'date'];
    protected array $searchColumns = ['employee_name', 'description', 'workorder_number'];
    protected array $allowedColumns = [
        'employee_id', 'employee_name', 'workorder_id', 'workorder_number',
        'date', 'start_time', 'end_time', 'break_minutes', 'total_hours',
        'description', 'status',
    ];

    public function store(): Response
    {
        try {
            $this->requirePermission($this->resourceName, 'store');
            $data = $this->getRequest()->getJson();

            // Stopwatch stuurt 'duration' — hernoem naar DB-kolom 'total_hours'
            if (isset($data['duration']) && !isset($data['total_hours'])) {
                $data['total_hours'] = $data['duration'];
                unset($data['duration']);
            }

            $validator = new TimeEntryValidator(true);
            if (!$validator->validate($data)) {
                return $this->error('Validatie mislukt', 'VALIDATION_ERROR', $validator->getErrors(), 422);
            }

            $id = $this->getRepo()->create($data);
            return $this->success(['id' => $id], 201);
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

            $validator = new TimeEntryValidator(false);
            if (!$validator->validate($data)) {
                return $this->error('Validatie mislukt', 'VALIDATION_ERROR', $validator->getErrors(), 422);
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
