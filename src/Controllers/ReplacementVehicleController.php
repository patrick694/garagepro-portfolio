<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Validators\ReplacementVehicleValidator;

class ReplacementVehicleController extends ResourceController
{
    protected string $table = 'replacement_vehicles';
    protected ?string $validatorClass = ReplacementVehicleValidator::class;
    protected string $entityName = 'Vervangwagen';
    protected string $resourceName = 'replacement_vehicle';
    protected array $filterableColumns = ['status', 'fuel_type'];
    protected array $searchColumns = ['make', 'model', 'license_plate', 'renter'];
    protected array $allowedColumns = [
        'make', 'model', 'license_plate', 'fuel_type', 'mileage',
        'status', 'daily_rate', 'color', 'renter', 'rental_start', 'rental_end',
    ];
}
