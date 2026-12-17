<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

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
}
