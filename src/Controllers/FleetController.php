<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Response;
use GaragePro\Utils\Vin;
use GaragePro\Validators\FleetValidator;

/**
 * FleetController — vloot-/handelsvoertuigen.
 *
 * Aankoopregistratie: zodra purchase_price > 0 is het
 * chassisnummer (vin, ISO 3779) verplicht (422, veld `vin`),
 * zodat registerboek, Car-Pass en latere verkoop het voertuig
 * eenduidig kunnen identificeren. Respons bevat
 * vin_check_digit_valid + vin_warning (zie Utils\Vin).
 */
class FleetController extends ResourceController
{
    protected string $table = 'fleet_vehicles';
    protected ?string $validatorClass = FleetValidator::class;
    protected string $entityName = 'Vlootvoertuig';
    protected string $resourceName = 'fleet';
    protected array $filterableColumns = ['status', 'fuel_type'];
    protected array $searchColumns = ['make', 'model', 'license_plate', 'customer_name', 'vin'];
    protected array $allowedColumns = [
        'make', 'model', 'license_plate', 'vin', 'year', 'fuel_type', 'mileage',
        'status', 'customer_name', 'purchase_price',
        'monthly_fuel', 'monthly_maintenance', 'monthly_insurance', 'monthly_depreciation',
    ];

    protected function decorateItem(array $row): array
    {
        return parent::decorateItem(Vin::decorate($row));
    }

    protected function beforeStore(array $data): array
    {
        if (array_key_exists('vin', $data)) {
            $data['vin'] = Vin::normalize($data['vin']);
        }
        return $data;
    }

    protected function beforeUpdateData(array $data, array $existing): array
    {
        if (array_key_exists('vin', $data)) {
            $data['vin'] = Vin::normalize($data['vin']);
        }
        return $data;
    }

    /**
     * Update-guard op de samengevoegde toestand: aankoopprijs
     * aanzetten zonder VIN (of VIN wissen mét aankoopprijs)
     * wordt geweigerd, ook als maar één van beide velden wijzigt.
     */
    protected function beforeUpdate(int $id, array $data, array $existing): ?Response
    {
        $merged = array_merge($existing, $data);
        $purchase = is_numeric($merged['purchase_price'] ?? null)
            ? (float) $merged['purchase_price'] : 0.0;
        if ($purchase > 0 && Vin::normalize($merged['vin'] ?? null) === null) {
            return $this->error(
                'Validatie mislukt',
                'VALIDATION_ERROR',
                ['vin' => [
                    'Chassisnummer (VIN) is verplicht bij een aankoopregistratie'
                    . ' (aankoopprijs ingevuld)',
                ]],
                422
            );
        }
        return null;
    }
}
