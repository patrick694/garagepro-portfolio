<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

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
}
