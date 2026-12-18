<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Validators\FleetValidator;

class FleetController extends ResourceController
{
    protected string $table = 'fleet_vehicles';
    protected ?string $validatorClass = FleetValidator::class;
    protected string $entityName = 'Vlootvoertuig';
    protected string $resourceName = 'fleet';
    protected array $filterableColumns = ['status', 'fuel_type'];
    protected array $searchColumns = ['make', 'model', 'license_plate', 'customer_name'];
    protected array $allowedColumns = [
        'make', 'model', 'license_plate', 'year', 'fuel_type', 'mileage',
        'status', 'customer_name', 'purchase_price',
        'monthly_fuel', 'monthly_maintenance', 'monthly_insurance', 'monthly_depreciation',
    ];
    protected bool $strictFields = true;
}
