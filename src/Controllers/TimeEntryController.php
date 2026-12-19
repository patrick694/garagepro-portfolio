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


    /**
     * Ownership: monteur mag alleen eigen tijdregistraties zien/
     * wijzigen. Koppeling user<->employee loopt via e-mail (er is
     * geen user_id op employees); zonder match faalt monteur dicht.
     * Receptie/boekhouding/admin mogen delegeren (voor anderen boeken).
     */
    private function ownEmployeeId(): ?int
    {
        $ctx = $this->request->getAuthContext();
        $email = (string) ($ctx['email'] ?? '');
        if ($email === '') {
            return null;
        }
        $row = \GaragePro\Core\Database::fetchOne(
            'SELECT id FROM employees WHERE LOWER(email) = LOWER(?) LIMIT 1',
            [$email]
        );
        return $row === null ? null : (int) $row['id'];
    }

    private function canManageAll(): bool
    {
        return in_array($this->currentRole(), ['admin', 'receptie', 'boekhouding'], true);
    }

    /** @param array<string, mixed> $entry */
    private function ownershipError(array $entry): ?Response
    {
        if ($this->canManageAll()) {
            return null;
        }
        $own = $this->ownEmployeeId();
        if ($own === null || (int) ($entry['employee_id'] ?? 0) !== $own) {
            return $this->error(
                'Je kunt alleen je eigen tijdregistraties beheren',
                'FORBIDDEN',
                [],
                403
            );
        }
        return null;
    }

    public function index(): Response
    {
        // Monteur: forceer eigen employee_id-filter, negeer client-filter.
        if (!$this->canManageAll()) {
            $own = $this->ownEmployeeId();
            if ($own === null) {
                $this->requirePermission($this->resourceName, 'index');
                return $this->success([
                    'items' => [], 'total' => 0, 'page' => 1,
                    'per_page' => 20, 'pages' => 0,
                ]);
            }
            $_GET['employee_id'] = (string) $own;
            $this->request->setQueryParam('employee_id', (string) $own);
        }
        return parent::index();
    }

    public function show(): Response
    {
        $this->requirePermission($this->resourceName, 'show');
        $id = (int) $this->getRequest()->getParam('id');
        $item = $this->getRepo()->findById($id);
        if (!$item) {
            return $this->notFound("{$this->entityName} niet gevonden");
        }
        if ($err = $this->ownershipError($item)) {
            return $err;
        }
        return $this->success($this->decorateItem($item));
    }

    public function destroy(): Response
    {
        $this->requirePermission($this->resourceName, 'destroy');
        $id = (int) $this->getRequest()->getParam('id');
        $item = $this->getRepo()->findById($id);
        if (!$item) {
            return $this->notFound("{$this->entityName} niet gevonden");
        }
        if ($err = $this->ownershipError($item)) {
            return $err;
        }
        $this->getRepo()->deleteRecord($id);
        return $this->success(['message' => "{$this->entityName} verwijderd"]);
    }

    public function store(): Response
    {
        try {
            $this->requirePermission($this->resourceName, 'store');
            $data = $this->getRequest()->getJson();
            if ($unknownError = $this->rejectUnknownFields($data, ['duration'])) {
                return $unknownError;
            }

            // Stopwatch stuurt 'duration' — hernoem naar DB-kolom 'total_hours'
            if (isset($data['duration']) && !isset($data['total_hours'])) {
                $data['total_hours'] = $data['duration'];
                unset($data['duration']);
            }

            // FK-bestaan als 422 i.p.v. constraint-500; namen altijd
            // server-side uit de DB (client-naam is spoofbaar).
            if (!empty($data['employee_id'])) {
                $emp = \GaragePro\Core\Database::fetchOne(
                    'SELECT first_name, name FROM employees WHERE id = ?',
                    [(int) $data['employee_id']]
                );
                if (!$emp) {
                    return $this->error('Medewerker niet gevonden', 'VALIDATION_ERROR', [], 422);
                }
                $data['employee_name'] = trim(($emp['first_name'] ?? '') . ' ' . ($emp['name'] ?? ''));
            }
            if (!$this->canManageAll()) {
                $own = $this->ownEmployeeId();
                if ($own === null || (int) ($data['employee_id'] ?? 0) !== $own) {
                    return $this->error(
                        'Je kunt alleen tijd voor jezelf registreren',
                        'FORBIDDEN',
                        [],
                        403
                    );
                }
            }
            if (!empty($data['workorder_id'])) {
                $wo = \GaragePro\Core\Database::fetchOne(
                    'SELECT workorder_number FROM workorders WHERE id = ?',
                    [(int) $data['workorder_id']]
                );
                if (!$wo) {
                    return $this->error('Werkorder niet gevonden', 'VALIDATION_ERROR', [], 422);
                }
                $data['workorder_number'] = $wo['workorder_number'];
            }
            $data = self::serverTotals($data);
            $validator = new TimeEntryValidator(true);
            if (!$validator->validate($data)) {
                return $this->error('Validatie mislukt', 'VALIDATION_ERROR', $validator->getErrors(), 422);
            }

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

            $validator = new TimeEntryValidator(false);
            if (!$validator->validate($data)) {
                return $this->error('Validatie mislukt', 'VALIDATION_ERROR', $validator->getErrors(), 422);
            }

            $existing = $this->getRepo()->findById($id);
            if (!$existing) {
                return $this->notFound("{$this->entityName} niet gevonden");
            }
            if ($err = $this->ownershipError($existing)) {
                return $err;
            }
            if ($data === []) {
                return $this->error('Geen velden om bij te werken', 'VALIDATION_ERROR', [], 422);
            }
            // employee_id wijzigen = delegatie: alleen wie alles mag
            // beheren, en alleen naar een bestaande medewerker.
            if (
                isset($data['employee_id'])
                && (int) $data['employee_id'] !== (int) $existing['employee_id']
            ) {
                if (!$this->canManageAll()) {
                    return $this->error(
                        'Je kunt een registratie niet aan een ander toewijzen',
                        'FORBIDDEN',
                        [],
                        403
                    );
                }
                $emp = \GaragePro\Core\Database::fetchOne(
                    'SELECT first_name, name FROM employees WHERE id = ?',
                    [(int) $data['employee_id']]
                );
                if (!$emp) {
                    return $this->error('Medewerker niet gevonden', 'VALIDATION_ERROR', [], 422);
                }
                $data['employee_name'] = trim(($emp['first_name'] ?? '') . ' ' . ($emp['name'] ?? ''));
            }
            if (!empty($data['workorder_id'])) {
                $wo = \GaragePro\Core\Database::fetchOne(
                    'SELECT workorder_number FROM workorders WHERE id = ?',
                    [(int) $data['workorder_id']]
                );
                if (!$wo) {
                    return $this->error('Werkorder niet gevonden', 'VALIDATION_ERROR', [], 422);
                }
                $data['workorder_number'] = $wo['workorder_number'];
            }
            // Totalen server-side op de samengevoegde rij: client kan
            // total_hours niet los van start/eind/pauze opblazen.
            $merged = self::serverTotals(array_merge($existing, $data));
            $data['total_hours'] = $merged['total_hours'] ?? null;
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

    /**
     * Server-totalen: met start+eind wordt total_hours altijd
     * herberekend (min pauze, nooit negatief, max 24u). Zonder
     * tijden blijft een client-totaal alleen binnen 0..24 geldig
     * (validator) en wordt het afgerond op 2 decimalen.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public static function serverTotals(array $data): array
    {
        if (!empty($data['start_time']) && !empty($data['end_time'])) {
            $mins = (strtotime((string) $data['end_time'])
                - strtotime((string) $data['start_time'])) / 60
                - (int) ($data['break_minutes'] ?? 0);
            $data['total_hours'] = round(max(0.0, min(24.0, $mins / 60)), 2);
        } elseif (isset($data['total_hours']) && is_numeric($data['total_hours'])) {
            $data['total_hours'] = round(
                max(0.0, min(24.0, (float) $data['total_hours'])),
                2
            );
        }
        return $data;
    }
}
