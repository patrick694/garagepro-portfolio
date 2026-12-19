<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Response;
use GaragePro\Exceptions\ResourceNotFoundException;
use GaragePro\Exceptions\ValidationException;
use GaragePro\Services\NotificationService;
use GaragePro\Services\WorkorderService;
use GaragePro\Services\WorkorderSyncService;
use GaragePro\Services\WorkorderStatusService;
use GaragePro\Validators\WorkorderValidator;

class WorkorderController extends ResourceController
{
    protected string $table = 'workorders';
    protected ?string $validatorClass = WorkorderValidator::class;
    protected string $entityName = 'Werkorder';
    protected string $resourceName = 'workorder';
    protected array $filterableColumns = ['status', 'priority', 'customer_id', 'vehicle_id', 'assigned_to'];
    // Kostprijzen alleen admin/boekhouding (zoals workorder.cost).
    protected array $sensitiveFields = [
        'total_cost' => ['boekhouding'],
        'estimated_cost' => ['boekhouding'],
        'actual_cost' => ['boekhouding'],
        'customer_email' => ['receptie', 'boekhouding'],
        'customer_phone' => ['receptie', 'boekhouding'],
    ];
    protected array $searchColumns = ['id', 'workorder_number', 'customer_id', 'description', 'customer_name', 'vehicle_info'];
    protected array $allowedColumns = [
        'workorder_number', 'customer_id', 'customer_name', 'vehicle_id', 'vehicle_info',
        'description', 'status', 'priority', 'assigned_to', 'monteur_name',
        'estimated_hours', 'actual_hours', 'estimated_cost', 'actual_cost',
        'start_date', 'planned_date', 'estimated_completion_date', 'actual_completion_date',
        'completed_date', 'notes', 'km_in', 'km_out',
    ];

    /** Lazy-initialized — vermijdt DB-overhead bij endpoints die de service niet nodig hebben. */
    private ?WorkorderStatusService $statusService = null;
    private ?WorkorderService $workorderService = null;

    private function getStatusService(): WorkorderStatusService
    {
        return $this->statusService ??= new WorkorderStatusService();
    }

    private function getWorkorderService(): WorkorderService
    {
        return $this->workorderService ??= new WorkorderService($this->getRepo(), $this->getStatusService());
    }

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

            $all = $this->getRequest()->getQuery('all') === '1';
            if ($all) {
                $this->requireRole('admin');
            }
            $data = $this->getWorkorderService()->listWithRelations(
                $pagination['page'],
                $pagination['per_page'],
                $filters,
                $all
            );
            if (isset($data['items']) && is_array($data['items'])) {
                $data['items'] = $this->filterRowsForRole($data['items'], $this->sensitiveFields);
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

    public function show(): Response
    {
        try {
            $this->requirePermission($this->getResourceName(), 'show');
            $id = (int) $this->getRequest()->getParam('id');

            $item = $this->getWorkorderService()->findByIdWithRelations($id);
            if (!$item) {
                return $this->notFound("{$this->entityName} niet gevonden");
            }

            return $this->success(
                $this->filterFieldsForRole($item, $this->sensitiveFields)
            );
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->error('Interne fout', 'INTERNAL_ERROR', [], 500);
        }
    }

    // -------------------------------------------------------------------------
    // POST /api/v1/workorders
    // -------------------------------------------------------------------------

    /**
     * Werkorder aanmaken met validatie.
     */
    public function store(): Response
    {
        try {
            $this->requirePermission('workorder', 'store');
            $data = $this->getRequest()->getJson();
            if ($unknownError = $this->rejectUnknownFields($data)) {
                return $unknownError;
            }

            $id = $this->getWorkorderService()->create($data);
            $row = $this->getWorkorderService()->findByIdWithRelations((int) $id);
            return $this->success($row ?? ['id' => $id], 201);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (ValidationException $e) {
            return $this->error($e->getMessage(), 'VALIDATION_ERROR', [], 422);
        } catch (\Exception $e) {
            return $this->handleInternalError('Werkorder store error', $e);
        }
    }

    // -------------------------------------------------------------------------
    // PUT /api/v1/workorders/{id}
    // -------------------------------------------------------------------------

    /**
     * Werkorder bijwerken — delegeert statuswissels naar WorkorderStatusService.
     */
    public function update(): Response
    {
        try {
            $user = $this->requirePermission('workorder', 'update');
            $id   = (int) $this->getRequest()->getParam('id');
            $data = $this->getRequest()->getJson();
            if (
                $unknownError = $this->rejectUnknownFields(
                    $data,
                    ['status_change_reason', 'acknowledge_open_items']
                )
            ) {
                return $unknownError;
            }

            $result = $this->getWorkorderService()->update($id, $data, $user);

            return $this->success($result);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (ValidationException $e) {
            return $this->error($e->getMessage(), 'VALIDATION_ERROR', [], 422);
        } catch (ResourceNotFoundException $e) {
            return $this->notFound($e->getMessage());
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 'INVALID_TRANSITION', [], 422);
        } catch (\RuntimeException $e) {
            return $this->error($e->getMessage(), 'NOT_FOUND', [], 404);
        } catch (\Exception $e) {
            return $this->handleInternalError("{$this->entityName} update error", $e);
        }
    }

    /**
     * DELETE-guard: alleen een nog niet gestart (OPEN) of geannuleerd
     * werkorder zonder facturen mag weg. INVOICED/COMPLETED/actief werk
     * verwijderen vernietigt facturatie- en historiecontext.
     */
    protected function beforeDestroy(array $existing): ?Response
    {
        $status = (string) ($existing['status'] ?? '');
        if (!in_array($status, ['OPEN', 'CANCELLED'], true)) {
            return $this->error(
                "Werkorder met status {$status} kan niet verwijderd worden; annuleer het eerst",
                'VALIDATION_ERROR',
                [],
                422
            );
        }
        $invoices = \GaragePro\Core\Database::fetchOne(
            'SELECT COUNT(*) AS c FROM invoices WHERE workorder_id = ?',
            [(int) $existing['id']]
        );
        if ((int) ($invoices['c'] ?? 0) > 0) {
            return $this->error(
                'Werkorder met facturen kan niet verwijderd worden',
                'VALIDATION_ERROR',
                [],
                422
            );
        }
        return null;
    }

    // -------------------------------------------------------------------------
    // POST /api/v1/workorders/{id}/change-status
    // -------------------------------------------------------------------------

    /**
     * Dedicated endpoint voor statuswissels (knoppen/UI).
     * Delegeert volledig naar WorkorderStatusService::change().
     */
    public function changeStatus(): Response
    {
        try {
            $user = $this->requirePermission('workorder', 'update');
            $id   = (int) $this->getRequest()->getParam('id');
            $data = $this->getRequest()->getJson();
            if ($unknownError = $this->unknownFieldsError($data, ['status', 'reason'])) {
                return $unknownError;
            }

            if (!is_string($data['status'] ?? null) || trim($data['status']) === '') {
                return $this->error('Status is verplicht', 'VALIDATION_ERROR', [], 422);
            }
            if (isset($data['reason']) && !is_string($data['reason'])) {
                return $this->error('reason moet tekst zijn', 'VALIDATION_ERROR', [], 422);
            }

            $newStatus = $data['status'];
            $reason    = $data['reason'] ?? null;

            $result = $this->getStatusService()->change($id, $newStatus, $user, $reason);

            return $this->success([
                'id'           => $id,
                'old_status'   => $result['old_status'],
                'new_status'   => $result['new_status'],
                'message'      => "Status gewijzigd naar {$result['new_status']}",
                'notification' => $result['notification'],
            ]);
        } catch (\InvalidArgumentException $e) {
            // Ongeldige transitie — geef terugkoppeling aan de UI
            return $this->error($e->getMessage(), 'INVALID_TRANSITION', [], 422);
        } catch (\RuntimeException $e) {
            // Werkorder niet gevonden
            return $this->error($e->getMessage(), 'NOT_FOUND', [], 404);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\Exception $e) {
            return $this->handleInternalError('Status change error', $e);
        }
    }

    // -------------------------------------------------------------------------
    // GET /api/v1/workorders/{id}/available-statuses
    // -------------------------------------------------------------------------

    /**
     * Geeft beschikbare transities voor de huidige status — via WorkorderStatusService.
     */
    public function getAvailableStatuses(): Response
    {
        try {
            $this->requirePermission('workorder', 'show');
            $id = (int) $this->getRequest()->getParam('id');

            $result = $this->getStatusService()->getAvailableTransitions($id);

            return $this->success($result);
        } catch (\RuntimeException $e) {
            return $this->notFound($e->getMessage());
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\Exception $e) {
            return $this->handleInternalError('Get available statuses error', $e);
        }
    }

    // -------------------------------------------------------------------------
    // GET /api/v1/workorders/{id}/status-history
    // -------------------------------------------------------------------------

    /**
     * Geeft volledige statushistorie — via WorkorderStatusService.
     */
    public function getStatusHistory(): Response
    {
        try {
            $this->requirePermission('workorder', 'show');
            $id = (int) $this->getRequest()->getParam('id');

            $result = $this->getStatusService()->getHistory($id);

            return $this->success($result);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\Exception $e) {
            return $this->handleInternalError('Get status history error', $e);
        }
    }


    /**
     * GET /api/v1/workorders/{id}/closure-checklist
     * GP-082: afsluitchecklist vóór aflevering.
     */
    public function closureChecklist(): Response
    {
        try {
            $this->requirePermission('workorder', 'show');
            $id = (int) $this->getRequest()->getParam('id');
            return $this->success($this->getWorkorderService()->closureChecklist($id));
        } catch (ResourceNotFoundException $e) {
            return $this->notFound($e->getMessage());
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->handleInternalError('Closure checklist error', $e);
        }
    }

    /**
     * POST /api/v1/workorders/{id}/deliver
     * {km_out?: int, acknowledge_open_items?: bool}
     * GP-082: afleveren/dossier afsluiten. Openstaande
     * checklist-punten geven 422 met de checklist in details,
     * tenzij acknowledge_open_items=true.
     */
    public function deliver(): Response
    {
        $id = 0;
        try {
            $user = $this->requirePermission('workorder', 'update');
            $id = (int) $this->getRequest()->getParam('id');
            $data = $this->getRequest()->getJson();
            if (
                $unknownError = $this->unknownFieldsError(
                    $data,
                    ['km_out', 'acknowledge_open_items']
                )
            ) {
                return $unknownError;
            }
            $kmOut = null;
            if (isset($data['km_out'])) {
                if (!is_numeric($data['km_out']) || (float) $data['km_out'] !== floor((float) $data['km_out'])) {
                    return $this->error('km_out moet een geheel getal zijn', 'VALIDATION_ERROR', [], 422);
                }
                $kmOut = (int) $data['km_out'];
            }
            if (
                isset($data['acknowledge_open_items'])
                && !is_bool($data['acknowledge_open_items'])
            ) {
                return $this->error(
                    'acknowledge_open_items moet true of false zijn',
                    'VALIDATION_ERROR',
                    [],
                    422
                );
            }
            $result = $this->getWorkorderService()->deliver(
                $id,
                $kmOut,
                (bool) ($data['acknowledge_open_items'] ?? false),
                $user
            );
            return $this->success($result + [
                'message' => $result['already_delivered']
                    ? 'Werkorder was al afgeleverd'
                    : 'Voertuig afgeleverd, dossier afgesloten',
            ]);
        } catch (ResourceNotFoundException $e) {
            return $this->notFound($e->getMessage());
        } catch (ValidationException $e) {
            $details = [];
            try {
                $details = ['checklist' => $this->getWorkorderService()->closureChecklist($id)];
            } catch (\Throwable) {
            }
            return $this->error($e->getMessage(), 'VALIDATION_ERROR', $details, 422);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->handleInternalError('Deliver error', $e);
        }
    }

    // -------------------------------------------------------------------------
    // POST /api/v1/workorders/{id}/notify-ready
    // -------------------------------------------------------------------------

    /**
     * "Auto klaar"-bericht naar de klant. Alleen bij COMPLETED/INVOICED.
     * Zonder klant-e-mail of werkend e-mailkanaal: 200 met
     * queued=false + reden (geen vals succes), poging wordt gelogd.
     */
    public function notifyReady(): Response
    {
        try {
            $this->requirePermission('workorder', 'update');
            $id = (int) $this->getRequest()->getParam('id');
            if ($unknownError = $this->unknownFieldsError($this->getRequest()->getJson(), [])) {
                return $unknownError;
            }
            $wo = \GaragePro\Core\Database::fetchOne(
                'SELECT w.id, w.workorder_number, w.status, c.email AS cust_email
                 FROM workorders w LEFT JOIN customers c ON c.id = w.customer_id
                 WHERE w.id = ?',
                [$id]
            );
            if (!$wo) {
                return $this->notFound('Werkorder niet gevonden');
            }
            if (!WorkorderSyncService::canNotifyReady((string) $wo['status'])) {
                return $this->error(
                    'Bericht "auto klaar" kan alleen bij een afgeronde of gefactureerde werkbon '
                    . '(huidige status: ' . $wo['status'] . ')',
                    'VALIDATION_ERROR',
                    ['status' => $wo['status'], 'allowed_statuses' => WorkorderSyncService::READY_STATUSES],
                    422
                );
            }
            $sync = new WorkorderSyncService();
            $email = trim((string) ($wo['cust_email'] ?? ''));
            if ($email === '') {
                $reason = 'Klant heeft geen e-mailadres — bericht niet verstuurd.';
                $logId = $sync->logReadyNotificationFailed($id, '', $reason);
                return $this->success([
                    'queued' => false,
                    'sent' => false,
                    'channel' => 'email',
                    'reason' => 'no_customer_email',
                    'message' => $reason,
                    'notification_id' => $logId,
                ]);
            }
            // Bestaand mechanisme: status-e-mail via Gmail; logt zelf
            // naar notifications_log (PENDING -> SENT/FAILED).
            $result = (new NotificationService())->sendWerkorderStatusEmail(
                $id,
                (string) $wo['status']
            );
            if (!$result['success']) {
                $reason = (string) ($result['error'] ?? 'E-mailkanaal niet beschikbaar');
                return $this->success([
                    'queued' => false,
                    'sent' => false,
                    'channel' => 'email',
                    'reason' => 'email_not_configured',
                    'message' => 'Bericht niet verstuurd: ' . $reason,
                ]);
            }
            return $this->success([
                'queued' => true,
                'sent' => true,
                'channel' => 'email',
                'message' => $result['message'] ?? 'Bericht "auto klaar" verstuurd naar de klant.',
            ]);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\Exception $e) {
            return $this->handleInternalError('Notify ready error', $e);
        }
    }

    // -------------------------------------------------------------------------
    // GET /api/v1/workorders/{id}/payment-link
    // -------------------------------------------------------------------------

    /**
     * Portaal-loginlink naar de laatste factuur van de werkbon.
     * Geen factuur of geen actief portaalaccount -> 422 met reden.
     * De factuur wordt portal_visible=1 gezet zodat de link werkt;
     * er wordt geen publiek betaaltoken aangemaakt (bestaat niet).
     */
    public function paymentLink(): Response
    {
        try {
            $this->requirePermission('workorder', 'show');
            $id = (int) $this->getRequest()->getParam('id');
            $wo = \GaragePro\Core\Database::fetchOne(
                'SELECT id, customer_id FROM workorders WHERE id = ?',
                [$id]
            );
            if (!$wo) {
                return $this->notFound('Werkorder niet gevonden');
            }
            $invoice = \GaragePro\Core\Database::fetchOne(
                "SELECT id, invoice_number, payment_status, total, portal_visible
                 FROM invoices
                 WHERE workorder_id = ? AND type = 'factuur' AND deleted_at IS NULL
                 ORDER BY id DESC LIMIT 1",
                [$id]
            );
            $portal = \GaragePro\Core\Database::fetchOne(
                'SELECT id, is_active FROM customer_portal_accounts WHERE customer_id = ? LIMIT 1',
                [(int) $wo['customer_id']]
            );
            $decision = WorkorderSyncService::paymentLinkDecision($invoice, $portal);
            if (!$decision['ok']) {
                return $this->error(
                    (string) $decision['message'],
                    'VALIDATION_ERROR',
                    ['reason' => $decision['reason']],
                    422
                );
            }
            $madeVisible = empty($invoice['portal_visible']);
            if ($madeVisible) {
                \GaragePro\Core\Database::execute(
                    'UPDATE invoices SET portal_visible = 1 WHERE id = ?',
                    [(int) $invoice['id']]
                );
            }
            $appUrl = (string) ($_ENV['APP_URL'] ?? 'http://127.0.0.1:8099');
            $link = WorkorderSyncService::portalInvoiceLink($appUrl, (int) $invoice['id']);
            return $this->success([
                'payment_link' => $link,
                'portal_url' => $link,
                'invoice_id' => (int) $invoice['id'],
                'invoice_number' => $invoice['invoice_number'],
                'payment_status' => $invoice['payment_status'],
                'total' => (float) $invoice['total'],
                'portal_visible' => true,
                'made_visible' => $madeVisible,
                'requires_login' => true,
            ]);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\Exception $e) {
            return $this->handleInternalError('Payment link error', $e);
        }
    }

    // -------------------------------------------------------------------------
    // POST /api/v1/workorders/{id}/inspection
    // -------------------------------------------------------------------------

    /**
     * Digitale inspectie: multipart items (JSON), notes, photos[].
     * JSON-body met items-array wordt ook aanvaard (zonder foto's).
     * Extra werk/aandachtspunten -> WAITING_APPROVAL als de transitie
     * dat toelaat; anders blijft de status en meldt de response dat.
     */
    public function inspection(): Response
    {
        try {
            $user = $this->requirePermission('workorder', 'update');
            $id = (int) $this->getRequest()->getParam('id');
            $wo = \GaragePro\Core\Database::fetchOne(
                'SELECT id, status FROM workorders WHERE id = ?',
                [$id]
            );
            if (!$wo) {
                return $this->notFound('Werkorder niet gevonden');
            }
            if (in_array((string) $wo['status'], ['COMPLETED', 'INVOICED', 'CANCELLED', 'DELIVERED'], true)) {
                return $this->error(
                    'Inspectie kan niet meer bij een werkbon met status ' . $wo['status'],
                    'VALIDATION_ERROR',
                    ['status' => $wo['status']],
                    422
                );
            }

            $isMultipart = str_contains(
                (string) ($this->getRequest()->getHeader('Content-Type') ?? ''),
                'multipart/form-data'
            );
            if ($isMultipart) {
                if ($unknownError = $this->unknownFieldsError($_POST, ['items', 'notes'])) {
                    return $unknownError;
                }
                if ($unknownError = $this->unknownFieldsError($_FILES, ['photos'])) {
                    return $unknownError;
                }
                $rawItems = $_POST['items'] ?? null;
                $notes = $_POST['notes'] ?? '';
            } else {
                $data = $this->getRequest()->getJson();
                if ($unknownError = $this->unknownFieldsError($data, ['items', 'notes'])) {
                    return $unknownError;
                }
                $rawItems = $data['items'] ?? null;
                $notes = $data['notes'] ?? '';
            }
            if (!is_string($notes) || mb_strlen($notes) > 2000) {
                return $this->error('notes moet tekst zijn (max 2000 tekens)', 'VALIDATION_ERROR', [], 422);
            }
            $notes = trim($notes);

            $parsed = WorkorderSyncService::parseInspectionItems($rawItems);
            if ($parsed['errors'] !== []) {
                return $this->error(
                    implode('; ', $parsed['errors']),
                    'VALIDATION_ERROR',
                    ['errors' => $parsed['errors']],
                    422
                );
            }
            $items = $parsed['items'];
            $needsApproval = WorkorderSyncService::needsApproval($items, $notes);
            if (!$needsApproval) {
                return $this->error(
                    'Markeer minstens één punt als aandacht/actie of vul extra werk in',
                    'VALIDATION_ERROR',
                    [],
                    422
                );
            }

            $uploads = $isMultipart
                ? WorkorderSyncService::normalizePhotoUploads($_FILES['photos'] ?? null)
                : [];
            if (count($uploads) > WorkorderSyncService::MAX_PHOTOS) {
                return $this->error(
                    'Te veel foto\'s (max ' . WorkorderSyncService::MAX_PHOTOS . ')',
                    'VALIDATION_ERROR',
                    [],
                    422
                );
            }
            $photos = [];
            foreach ($uploads as $upload) {
                $check = WorkorderSyncService::validatePhoto($upload);
                if ($check['error'] !== null) {
                    return $this->error($check['error'], 'VALIDATION_ERROR', [], 422);
                }
                if (!is_uploaded_file((string) $upload['tmp_name'])) {
                    return $this->error('Ongeldige foto-upload', 'VALIDATION_ERROR', [], 422);
                }
                $photos[] = [
                    'tmp_name' => (string) $upload['tmp_name'],
                    'ext' => (string) $check['ext'],
                    'original_name' => (string) $upload['name'],
                ];
            }

            $stored = (new WorkorderSyncService())->storeInspection(
                $id,
                $items,
                $notes,
                $photos,
                isset($user['user_id']) ? (int) $user['user_id'] : null,
                $needsApproval
            );

            $statusChanged = false;
            $statusNote = null;
            if ((string) $wo['status'] !== 'WAITING_APPROVAL') {
                try {
                    $this->getStatusService()->change(
                        $id,
                        'WAITING_APPROVAL',
                        $user,
                        'Digitale inspectie: goedkeuring extra werk gevraagd'
                    );
                    $statusChanged = true;
                } catch (\InvalidArgumentException $e) {
                    $statusNote = 'Inspectie opgeslagen, maar status kon niet naar '
                        . '"Wacht goedkeuring": ' . $e->getMessage();
                }
            }

            return $this->success([
                'inspection_id' => $stored['id'],
                'workorder_id' => $id,
                'items' => $items,
                'notes' => $notes,
                'photos' => $stored['photos'],
                'photo_urls' => array_map(
                    static fn(string $f): string =>
                        '/api/v1/workorders/' . $id . '/inspection/photos/' . $f,
                    $stored['photos']
                ),
                'approval_status' => 'pending',
                'workorder_status' => $statusChanged ? 'WAITING_APPROVAL' : $wo['status'],
                'status_changed' => $statusChanged,
                'message' => $statusNote
                    ?? 'Inspectie opgeslagen en goedkeuring gevraagd aan de klant.',
            ], 201);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\Exception $e) {
            return $this->handleInternalError('Inspection error', $e);
        }
    }

    /**
     * GET /api/v1/workorders/{id}/inspection/photos/{filename}
     * Geauthenticeerd foto-endpoint: alleen staff met workorder-show
     * en alleen foto's die echt bij een inspectie van dit werkorder
     * horen (ownership-check via photos_json, geen directory-listing
     * of pad-traversal).
     */
    public function inspectionPhoto(): Response
    {
        try {
            $this->requirePermission('workorder', 'show');
            $id = (int) $this->getRequest()->getParam('id');
            $filename = (string) $this->getRequest()->getParam('filename');
            $mimeByExt = [
                'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
                'png' => 'image/png', 'webp' => 'image/webp',
                'gif' => 'image/gif',
            ];
            if (
                preg_match('/^[A-Za-z0-9_-]+\.(jpg|jpeg|png|webp|gif)$/', $filename) !== 1
                || basename($filename) !== $filename
            ) {
                return $this->notFound('Foto niet gevonden');
            }
            $rows = \GaragePro\Core\Database::fetchAll(
                'SELECT photos_json FROM workorder_inspections WHERE workorder_id = ?',
                [$id]
            );
            $known = [];
            foreach ($rows as $row) {
                $decoded = json_decode((string) ($row['photos_json'] ?? '[]'), true);
                if (is_array($decoded)) {
                    $known = array_merge($known, array_map('strval', $decoded));
                }
            }
            if (!in_array($filename, $known, true)) {
                return $this->notFound('Foto niet gevonden');
            }
            $path = dirname(__DIR__, 2) . '/uploads/inspections/' . $filename;
            if (!is_file($path)) {
                return $this->notFound('Foto niet gevonden');
            }
            $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
            return (new Response())->binary(
                (string) file_get_contents($path),
                $mimeByExt[$ext],
                $filename
            );
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\Exception $e) {
            return $this->handleInternalError('Inspection photo error', $e);
        }
    }
}
