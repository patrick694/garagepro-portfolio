<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Response;
use GaragePro\Exceptions\ResourceNotFoundException;
use GaragePro\Exceptions\ValidationException;
use GaragePro\Core\Database;
use GaragePro\Services\Invoice\InvoiceDataProvider;
use GaragePro\Services\Invoice\InvoiceEmailRenderer;
use GaragePro\Services\Invoice\InvoicePdfService;
use GaragePro\Services\InvoiceService;
use GaragePro\Validators\InvoiceValidator;

class InvoiceController extends ResourceController
{
    protected string $table = 'invoices';
    protected string $entityName = 'Factuur';
    protected string $resourceName = 'invoice';
    protected ?string $validatorClass = InvoiceValidator::class;
    protected array $filterableColumns = ['type', 'payment_status', 'customer_id', 'tracked_status'];
    protected array $searchColumns = ['id', 'invoice_number', 'customer_id', 'workorder_id', 'notes'];
    protected array $allowedColumns = [
        'invoice_number', 'type', 'customer_id', 'workorder_id',
        'subtotal', 'vat_amount', 'total', 'payment_status', 'payment_type',
        'issue_date', 'due_date', 'paid_date', 'sent_date',
        'notes', 'tracked_status',
    ];

    private ?InvoiceService $invoiceService = null;

    private function getInvoiceService(): InvoiceService
    {
        return $this->invoiceService ??= new InvoiceService();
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
            $data = $this->getInvoiceService()->listWithRelations(
                $pagination['page'],
                $pagination['per_page'],
                $filters,
                $all
            );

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
            $id = (int)$this->getRequest()->getParam('id');
            $item = $this->getInvoiceService()->findByIdWithRelations($id);

            if (!$item) {
                return $this->notFound("{$this->entityName} niet gevonden");
            }

            return $this->success($item);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->error('Interne fout', 'INTERNAL_ERROR', [], 500);
        }
    }

    /**
     * POST /api/v1/invoices/from-workorder/{wo_id}
     *
     * Maakt een concept-factuur aan vanuit een werkorder incl. alle werkregels
     * als factuurregels. Retourneert de nieuwe factuur + lijnen.
     */
    public function createFromWorkOrder(): Response
    {
        try {
            $this->requirePermission('invoice', 'store');
            $workorderId = (int)$this->getRequest()->getParam('wo_id');
            $result = $this->getInvoiceService()->createFromWorkOrder($workorderId);

            return $this->success($result, 201);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (ResourceNotFoundException $e) {
            return $this->notFound($e->getMessage());
        } catch (ValidationException $e) {
            return $this->error($e->getMessage(), 'VALIDATION_ERROR', [], 422);
        } catch (\Exception $e) {
            return $this->handleInternalError('createFromWorkOrder error', $e);
        }
    }

    public function store(): Response
    {
        $this->requirePermission('invoice', 'store');
        $data = $this->getRequest()->getJson();
        if (isset($data['total_amount']) && !isset($data['total'])) {
            $data['total'] = $data['total_amount'];
        }
        unset($data['total_amount']);
        $data['issue_date'] = $data['issue_date'] ?? date('Y-m-d');
        $data['due_date'] = $data['due_date'] ?? date('Y-m-d', strtotime($data['issue_date'] . ' +30 days'));
        $data['subtotal'] = $data['subtotal'] ?? 0;
        $data['vat_amount'] = $data['vat_amount'] ?? 0;
        $data['total'] = $data['total'] ?? ((float)$data['subtotal'] + (float)$data['vat_amount']);
        if (empty($data['invoice_number'])) {
            $row = Database::fetchOne("SELECT COALESCE(MAX(id),0)+1 AS nxt FROM invoices");
            $data['invoice_number'] = date('y') . '-' . str_pad((string)($row['nxt'] ?? 1), 4, '0', STR_PAD_LEFT);
        }
        if ($validationError = $this->validatePayload($data, true)) {
            return $validationError;
        }
        try {
            $id = $this->getRepo()->create($data);
            $item = $this->getInvoiceService()->findByIdWithRelations($id);
            return $this->success($item ?? ['id' => $id], 201);
        } catch (\Exception $e) {
            return $this->handleInternalError('Factuur store error', $e);
        }
    }

    private const TRANSITIONS = [
        'concept' => ['concept', 'open', 'verstuurd', 'betaald', 'geannuleerd'],
        'open' => ['open', 'verstuurd', 'deels_betaald', 'betaald', 'vervallen', 'geannuleerd'],
        'verstuurd' => ['verstuurd', 'deels_betaald', 'betaald', 'vervallen', 'geannuleerd'],
        'deels_betaald' => ['deels_betaald', 'betaald', 'vervallen'],
        'vervallen' => ['vervallen', 'deels_betaald', 'betaald'],
        'betaald' => ['betaald'],
        'geannuleerd' => ['geannuleerd'],
    ];

    public function update(): Response
    {
        $this->requirePermission('invoice', 'update');
        $id = (int)$this->getRequest()->getParam('id');
        $data = $this->getRequest()->getJson();
        $existing = $this->getRepo()->findById($id);
        if (!$existing) {
            return $this->notFound('Factuur niet gevonden');
        }
        if (isset($data['payment_status'])) {
            $from = (string)($existing['payment_status'] ?? 'concept');
            $to = (string)$data['payment_status'];
            if (!in_array($to, self::TRANSITIONS[$from] ?? [], true)) {
                return $this->error("Statusovergang {$from} -> {$to} is niet toegestaan", 'VALIDATION_ERROR', [], 422);
            }
            if ($to === 'betaald' && empty($data['paid_date']) && empty($existing['paid_date'])) {
                $data['paid_date'] = date('Y-m-d');
            }
        }
        // Totalen zijn server-side: negeer clientwaarden, herbereken uit lijnen als die er zijn.
        unset($data['subtotal'], $data['vat_amount'], $data['total'], $data['total_amount'], $data['invoice_number']);
        if ($validationError = $this->validatePayload($data, false)) {
            return $validationError;
        }
        try {
            if (!empty($data)) {
                $this->getRepo()->updateRecord($id, $data);
            }
            $this->recalculateTotals($id);
            return $this->success(['id' => $id, 'message' => 'Factuur bijgewerkt']);
        } catch (\Exception $e) {
            return $this->handleInternalError('Factuur update error', $e);
        }
    }

    public function destroy(): Response
    {
        $this->requirePermission('invoice', 'destroy');
        $id = (int)$this->getRequest()->getParam('id');
        $existing = $this->getRepo()->findById($id);
        if (!$existing) {
            return $this->notFound('Factuur niet gevonden');
        }
        if (($existing['payment_status'] ?? '') !== 'concept') {
            return $this->error('Alleen een conceptfactuur kan verwijderd worden; gebruik een creditnota', 'VALIDATION_ERROR', [], 422);
        }
        $this->getRepo()->deleteRecord($id);
        return $this->success(['message' => 'Factuur verwijderd']);
    }

    public static function recalculateTotals(int $invoiceId): void
    {
        $row = Database::fetchOne(
            'SELECT COUNT(*) AS n, COALESCE(SUM(quantity*unit_price),0) AS sub, '
            . 'COALESCE(SUM(quantity*unit_price*vat_percentage/100),0) AS vat FROM invoice_lines WHERE invoice_id = ?',
            [$invoiceId]
        );
        if ($row && (int)$row['n'] > 0) {
            $sub = round((float)$row['sub'], 2);
            $vat = round((float)$row['vat'], 2);
            Database::execute(
                'UPDATE invoices SET subtotal = ?, vat_amount = ?, total = ? WHERE id = ?',
                [$sub, $vat, round($sub + $vat, 2), $invoiceId]
            );
        }
    }

    public function pdf(): Response
    {
        $this->requirePermission('invoice', 'show');
        $id = (int)$this->getRequest()->getParam('id');
        $provider = new InvoiceDataProvider();
        $invoice = $provider->loadInvoiceData($id);
        if (!$invoice) {
            return $this->notFound('Factuur niet gevonden');
        }
        $renderer = new InvoiceEmailRenderer();
        $pdf = (new InvoicePdfService($renderer))->generatePdf(
            $invoice,
            $provider->getBedrijf(),
            $renderer->getTypeLabel($invoice['type'] ?? 'factuur')
        );
        $response = new Response($pdf);
        $response->setHeader('Content-Type', 'application/pdf');
        $response->setHeader('Content-Disposition', 'attachment; filename="factuur-' . $id . '.pdf"');
        return $response;
    }

    // ── E-mail versturen ──────────────────────────────────────────────────────

    /**
     * POST /api/v1/invoices/{id}/send
     *
     * Verstuurt de factuur als HTML-email naar het klant-emailadres.
     * Gebruikt PHP mail() — configureer sendmail/postfix op de server voor SMTP.
     */
    public function sendEmail(): Response
    {
        try {
            $this->requirePermission('invoice', 'update');
            $invoiceId = (int) $this->getRequest()->getParam('id');
            $result = $this->getInvoiceService()->sendEmail($invoiceId);

            return $this->success($result);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (ValidationException $e) {
            return $this->error($e->getMessage(), 'VALIDATION_ERROR', [], 422);
        } catch (ResourceNotFoundException $e) {
            return $this->notFound($e->getMessage());
        } catch (\RuntimeException $e) {
            $this->logger->error('Mail verzenden mislukt', ['error' => $e->getMessage()]);
            return $this->error('E-mail verzenden mislukt', 'MAIL_ERROR', [], 500);
        } catch (\Exception $e) {
            return $this->handleInternalError('sendEmail error', $e);
        }
    }
}
