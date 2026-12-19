<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Database;
use GaragePro\Core\Response;
use GaragePro\Services\BelgianInvoice;
use GaragePro\Validators\InvoiceLineValidator;

class InvoiceLineController extends ResourceController
{
    protected string $table = 'invoice_lines';
    protected ?string $validatorClass = InvoiceLineValidator::class;
    protected string $entityName = 'Factuurlijn';
    protected string $resourceName = 'invoice_line';
    protected array $filterableColumns = ['invoice_id'];
    protected array $searchColumns = ['description'];
    protected array $allowedColumns = [
        'invoice_id', 'description', 'quantity', 'unit_price', 'vat_percentage',
    ];

    /**
     * GP-067: een lijn mag niet tegen het btw-regime van de factuur
     * ingaan (bv. 21% op een verlegging-factuur). $merged is de lijn
     * zoals hij na de wijziging zou zijn.
     *
     * @param array<string, mixed> $merged
     */
    private function guardRegime(int $invoiceId, array $merged): ?Response
    {
        $inv = Database::fetchOne('SELECT vat_regime FROM invoices WHERE id = ?', [$invoiceId]);
        $regime = (string) ($inv['vat_regime'] ?? 'standaard');
        $errors = BelgianInvoice::regimeLineErrors([$merged], $regime);
        if ($errors !== []) {
            return $this->error(
                implode('; ', $errors),
                'VALIDATION_ERROR',
                ['vat_percentage' => $errors],
                422
            );
        }
        return null;
    }

    private function guardConcept(int $invoiceId): ?Response
    {
        $inv = Database::fetchOne('SELECT payment_status FROM invoices WHERE id = ?', [$invoiceId]);
        if (!$inv) {
            return $this->notFound('Factuur niet gevonden');
        }
        if (($inv['payment_status'] ?? '') !== 'concept') {
            return $this->error('Lijnen kunnen alleen op een conceptfactuur gewijzigd worden', 'VALIDATION_ERROR', [], 422);
        }
        return null;
    }

    public function store(): Response
    {
        $this->requirePermission('invoice_line', 'store');
        $data = $this->getRequest()->getJson();
        if ($unknownError = $this->rejectUnknownFields($data)) {
            return $unknownError;
        }
        if ($err = $this->guardConcept((int)($data['invoice_id'] ?? 0))) {
            return $err;
        }
        if ($err = $this->guardRegime((int)($data['invoice_id'] ?? 0), $data)) {
            return $err;
        }
        if ($validationError = $this->validatePayload($data, true)) {
            return $validationError;
        }
        try {
            Database::beginTransaction();
            try {
                // Lock factuurrij: status-check + lijn + totalen +
                // credit-cap zijn één atomaire stap (geen race met
                // uitgifte of parallelle lijnwijziging).
                $locked = Database::fetchOne(
                    'SELECT payment_status FROM invoices WHERE id = ? FOR UPDATE',
                    [(int) $data['invoice_id']]
                );
                if (!$locked || ($locked['payment_status'] ?? '') !== 'concept') {
                    Database::rollback();
                    return $this->error(
                        'Lijnen kunnen alleen op een conceptfactuur gewijzigd worden',
                        'VALIDATION_ERROR',
                        [],
                        422
                    );
                }
                $id = $this->getRepo()->create($data);
                InvoiceController::recalculateTotals((int) $data['invoice_id']);
                if (!InvoiceController::creditCapStillOk((int) $data['invoice_id'])) {
                    Database::rollback();
                    return $this->error(
                        'Creditnota overschrijdt het totaal van de originele factuur',
                        'CREDIT_LIMIT_EXCEEDED',
                        [],
                        422
                    );
                }
                Database::commit();
            } catch (\Throwable $e) {
                Database::rollback();
                throw $e;
            }
            return $this->success(['id' => $id], 201);
        } catch (\Exception $e) {
            return $this->handleInternalError('Factuurlijn store error', $e);
        }
    }

    public function update(): Response
    {
        $this->requirePermission('invoice_line', 'update');
        $id = (int)$this->getRequest()->getParam('id');
        $existing = $this->getRepo()->findById($id);
        if (!$existing) {
            return $this->notFound('Factuurlijn niet gevonden');
        }
        if ($err = $this->guardConcept((int)$existing['invoice_id'])) {
            return $err;
        }
        $data = $this->getRequest()->getJson();
        if ($unknownError = $this->rejectUnknownFields($data)) {
            return $unknownError;
        }
        unset($data['invoice_id']);
        if ($data === []) {
            return $this->error('Geen velden om bij te werken', 'VALIDATION_ERROR', [], 422);
        }
        if (
            $err = $this->guardRegime(
                (int)$existing['invoice_id'],
                array_merge($existing, $data)
            )
        ) {
            return $err;
        }
        if ($validationError = $this->validatePayload($data, false)) {
            return $validationError;
        }
        try {
            Database::beginTransaction();
            try {
                $locked = Database::fetchOne(
                    'SELECT payment_status FROM invoices WHERE id = ? FOR UPDATE',
                    [(int) $existing['invoice_id']]
                );
                if (!$locked || ($locked['payment_status'] ?? '') !== 'concept') {
                    Database::rollback();
                    return $this->error(
                        'Lijnen kunnen alleen op een conceptfactuur gewijzigd worden',
                        'VALIDATION_ERROR',
                        [],
                        422
                    );
                }
                $this->getRepo()->updateRecord($id, $data);
                InvoiceController::recalculateTotals((int) $existing['invoice_id']);
                if (!InvoiceController::creditCapStillOk((int) $existing['invoice_id'])) {
                    Database::rollback();
                    return $this->error(
                        'Creditnota overschrijdt het totaal van de originele factuur',
                        'CREDIT_LIMIT_EXCEEDED',
                        [],
                        422
                    );
                }
                Database::commit();
            } catch (\Throwable $e) {
                Database::rollback();
                throw $e;
            }
            return $this->success(['id' => $id, 'message' => 'Factuurlijn bijgewerkt']);
        } catch (\Exception $e) {
            return $this->handleInternalError('Factuurlijn update error', $e);
        }
    }

    public function destroy(): Response
    {
        $this->requirePermission('invoice_line', 'destroy');
        $id = (int)$this->getRequest()->getParam('id');
        $existing = $this->getRepo()->findById($id);
        if (!$existing) {
            return $this->notFound('Factuurlijn niet gevonden');
        }
        if ($err = $this->guardConcept((int)$existing['invoice_id'])) {
            return $err;
        }
        Database::beginTransaction();
        try {
            $locked = Database::fetchOne(
                'SELECT payment_status FROM invoices WHERE id = ? FOR UPDATE',
                [(int) $existing['invoice_id']]
            );
            if (!$locked || ($locked['payment_status'] ?? '') !== 'concept') {
                Database::rollback();
                return $this->error(
                    'Lijnen kunnen alleen op een conceptfactuur gewijzigd worden',
                    'VALIDATION_ERROR',
                    [],
                    422
                );
            }
            $this->getRepo()->deleteRecord($id);
            InvoiceController::recalculateTotals((int) $existing['invoice_id'], true);
            Database::commit();
        } catch (\Throwable $e) {
            Database::rollback();
            return $this->handleInternalError('Factuurlijn destroy error', $e);
        }
        return $this->success(['message' => 'Factuurlijn verwijderd']);
    }
}
