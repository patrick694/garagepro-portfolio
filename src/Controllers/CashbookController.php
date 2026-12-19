<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Response;
use GaragePro\Core\Database;
use GaragePro\Services\PaymentBookingService;
use GaragePro\Validators\CashbookValidator;

/**
 * Cashbook Controller — Kasboek (boekhoudkundige immutabiliteit)
 *
 * Kasboekregels mogen na aanmaak NIET meer gewijzigd of verwijderd worden
 * (Belgische boekhoudwetgeving). Correcties gaan via een tegenpost.
 * Soft-delete is enkel beschikbaar voor admin (voor uitzonderlijke gevallen).
 */
class CashbookController extends ResourceController
{
    protected string $table = 'cashbook_entries';
    protected string $entityName = 'Kasboekregel';
    protected string $resourceName = 'cashbook';
    protected ?string $validatorClass = CashbookValidator::class;
    protected array $filterableColumns = ['type', 'category', 'payment_method'];
    protected array $searchColumns = ['description', 'reference', 'category'];
    protected array $allowedColumns = [
        'date', 'type', 'amount', 'description',
        'category', 'reference', 'payment_method',
    ];

    /**
     * GET /api/v1/cashbook — alleen niet-verwijderde entries
     */
    public function index(): Response
    {
        try {
            $this->requirePermission('cashbook', 'index');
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

            // Voeg deleted_at IS NULL filter toe
            $db = Database::getInstance();

            if ($this->getRequest()->getQuery('all') === '1') {
                $items = Database::fetchAll(
                    "SELECT * FROM {$this->table} WHERE deleted_at IS NULL ORDER BY date DESC, id DESC LIMIT 1000"
                );
                return $this->success(['items' => $items, 'total' => count($items)]);
            }

            $filters['deleted_at'] = null;
            $data = $this->getRepo()->paginateFiltered($pagination['page'], $pagination['per_page'], $filters);
            return $this->success($data);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            $this->logger->error('Cashbook index error', ['error' => $e->getMessage()]);
            return $this->error('Interne fout', 'INTERNAL_ERROR', [], 500);
        }
    }


    /**
     * POST /api/v1/cashbook — aanmaak + factuurstatus-sync (GP-040).
     *
     * Een handmatige regel `factuur_betaling` met factuurnummer als
     * referentie werkt de factuurstatus bij in dezelfde transactie;
     * eerder bleef de factuur open staan terwijl het geld geboekt was.
     */
    public function store(): Response
    {
        try {
            $this->requirePermission('cashbook', 'store');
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
            Database::beginTransaction();
            try {
                $id = $this->getRepo()->create($data);
                PaymentBookingService::syncForCashbookEntry($data);
                Database::commit();
            } catch (\Throwable $e) {
                Database::rollback();
                throw $e;
            }
            $created = $this->getRepo()->findById((int) $id);
            return $this->success($created ?? ['id' => $id], 201);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->handleInternalError('Kasboekregel store error', $e);
        }
    }

    /**
     * PUT /api/v1/cashbook/{id} — GEBLOKKEERD
     * Kasboekregels mogen niet gewijzigd worden. Maak een correctieboeking.
     */
    public function update(): Response
    {
        return $this->error(
            'Kasboekregels mogen niet gewijzigd worden. Maak een correctieboeking (tegenpost).',
            'IMMUTABLE_RECORD',
            [],
            403
        );
    }

    /**
     * DELETE /api/v1/cashbook/{id} — soft-delete (alleen admin)
     * Fysiek verwijderen is geblokkeerd door DB trigger.
     */
    public function destroy(): Response
    {
        try {
            $this->requireRole('admin');
            $id = (int)$this->getRequest()->getParam('id');

            $existing = $this->getRepo()->findById($id);
            if (!$existing) {
                return $this->notFound('Kasboekregel niet gevonden');
            }

            if (!empty($existing['deleted_at'])) {
                return $this->error('Kasboekregel is al verwijderd', 'ALREADY_DELETED', [], 409);
            }

            // Soft-delete + factuurstatus herberekenen in één
            // transactie (GP-040): een verwijderde factuurbetaling
            // mag de factuur niet betaald laten staan.
            Database::beginTransaction();
            try {
                $claim = Database::execute(
                    "UPDATE {$this->table} SET deleted_at = ? WHERE id = ? AND deleted_at IS NULL",
                    [date('Y-m-d H:i:s'), $id]
                );
                if ($claim->rowCount() === 0) {
                    Database::rollback();
                    return $this->error('Kasboekregel is al verwijderd', 'ALREADY_DELETED', [], 409);
                }
                PaymentBookingService::syncForCashbookEntry($existing);
                Database::commit();
            } catch (\Throwable $e) {
                Database::rollback();
                throw $e;
            }

            $this->logger->info('Kasboekregel soft-deleted door admin', ['id' => $id]);

            return $this->success(['message' => 'Kasboekregel verwijderd (soft-delete)', 'id' => $id]);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            $this->logger->error('Cashbook destroy error', ['error' => $e->getMessage()]);
            return $this->error('Interne fout', 'INTERNAL_ERROR', [], 500);
        }
    }
}
