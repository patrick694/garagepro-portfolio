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
        if ($unknownError = $this->rejectUnknownFields($data)) {
            return $unknownError;
        }
        // Contractnummer server-side uit het id (geen MAX(id)-race).
        $data['contract_number'] = 'TMP-' . bin2hex(random_bytes(8));
        $data['amount'] = $data['amount'] ?? 0;
        if ($validationError = $this->validatePayload($data, true)) {
            return $validationError;
        }
        try {
            $id = (int) $this->getRepo()->create($data);
            Database::execute(
                'UPDATE contracts SET contract_number = ? WHERE id = ?',
                ['CON-' . date('Y') . '-' . str_pad((string) $id, 4, '0', STR_PAD_LEFT), $id]
            );
            return $this->success($this->getRepo()->findById($id) ?? ['id' => $id], 201);
        } catch (\Exception $e) {
            return $this->handleInternalError('Contract store error', $e);
        }
    }
}
