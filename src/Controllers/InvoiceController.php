<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Response;
use GaragePro\Exceptions\ResourceNotFoundException;
use GaragePro\Exceptions\ValidationException;
use GaragePro\Services\InvoiceService;
use GaragePro\Validators\InvoiceValidator;

class InvoiceController extends ResourceController
{
    protected string $table = 'invoices';
    protected string $entityName = 'Factuur';
    protected string $resourceName = 'invoice';
    protected ?string $validatorClass = InvoiceValidator::class;
    protected array $filterableColumns = ['type', 'payment_status', 'customer_id', 'tracked_status'];
    protected array $searchColumns = ['id', 'invoice_number', 'customer_id', 'customer_name', 'workorder_id', 'notes'];
    protected array $allowedColumns = [
        'invoice_number', 'type', 'customer_id', 'customer_name', 'workorder_id',
        'subtotal', 'vat_amount', 'total_amount', 'payment_status', 'payment_type',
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
        } catch (\Exception $e) {
            return $this->handleInternalError('createFromWorkOrder error', $e);
        }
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
