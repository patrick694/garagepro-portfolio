<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Validators\VehicleValidator;

class VehicleController extends ResourceController
{
    protected string $table = 'vehicles';
    protected string $entityName = 'Voertuig';
    protected string $resourceName = 'vehicle';
    protected ?string $validatorClass = VehicleValidator::class;
    protected array $filterableColumns = ['customer_id', 'fuel_type', 'is_active'];
    protected array $searchColumns = ['license_plate', 'vin', 'make', 'model', 'color'];
    protected array $allowedColumns = [
        'customer_id', 'license_plate', 'vin', 'make', 'model', 'year',
        'fuel_type', 'mileage', 'color', 'notes', 'eerste_inschrijving',
        'keurings_datum', 'verzekering', 'carpass_id', 'is_active',
    ];

    protected function beforeDestroy(array $existing): ?\GaragePro\Core\Response
    {
        $count = \GaragePro\Core\Database::fetchOne(
            'SELECT COUNT(*) AS c FROM workorders WHERE vehicle_id = ?',
            [(int) $existing['id']]
        );
        if ((int) ($count['c'] ?? 0) > 0) {
            return $this->error(
                'Voertuig heeft werkorders en kan niet verwijderd worden',
                'HAS_RELATIONS',
                [],
                422
            );
        }
        return null;
    }
}
