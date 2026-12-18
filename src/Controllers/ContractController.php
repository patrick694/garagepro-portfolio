<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Database;
use GaragePro\Core\Response;
use GaragePro\Validators\ContractValidator;

class ContractController extends ResourceController
{
    protected string $table = 'contracts';
    protected ?string $validatorClass = ContractValidator::class;
    protected string $entityName = 'Contract';
    protected string $resourceName = 'contract';
    protected array $filterableColumns = ['type', 'status', 'customer_id'];
    protected array $searchColumns = ['contract_number', 'customer_name', 'description'];
    protected array $allowedColumns = [
        'contract_number', 'customer_id', 'customer_name', 'type',
        'start_date', 'end_date', 'amount', 'frequency', 'status',
        'auto_invoice', 'description', 'auto_renewal', 'renewal_status', 'warning_sent',
    ];

    public function store(): Response
    {
        $this->requirePermission('contract', 'store');
        $data = $this->getRequest()->getJson();
        if (empty($data['contract_number'])) {
            $row = Database::fetchOne("SELECT COALESCE(MAX(id),0)+1 AS nxt FROM contracts");
            $data['contract_number'] = 'CON-' . date('Y') . '-' . str_pad((string)($row['nxt'] ?? 1), 4, '0', STR_PAD_LEFT);
        }
        $data['amount'] = $data['amount'] ?? 0;
        if ($validationError = $this->validatePayload($data, true)) {
            return $validationError;
        }
        try {
            $id = $this->getRepo()->create($data);
            return $this->success($this->getRepo()->findById($id) ?? ['id' => $id], 201);
        } catch (\Exception $e) {
            return $this->handleInternalError('Contract store error', $e);
        }
    }
}
