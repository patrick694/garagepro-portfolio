<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Database;
use GaragePro\Core\Response;
use GaragePro\Utils\Vin;
use GaragePro\Validators\VehicleValidator;

/**
 * VehicleController — voertuig met chassisnummer (vin) als kernveld.
 *
 * Contract:
 *  - veldnaam blijft `vin`; invoer wordt genormaliseerd (uppercase,
 *    spaties/koppeltekens eruit) en ISO 3779-formaat is verplicht
 *    zodra ingevuld (422, NL-melding, veld `vin`).
 *  - vin is uniek onder actieve voertuigen: duplicaat geeft 409
 *    met code VIN_DUPLICATE (DB vangt het ook af via
 *    uk_vehicles_vin_active, migratie v42).
 *  - respons bevat vin_check_digit_valid (bool|null) en
 *    vin_warning (string|null): EU-VINs zonder geldig
 *    controlecijfer worden gewaarschuwd, nooit geweigerd.
 *  - zoeken (index ?search= en /vehicles/search?q=) matcht op
 *    deelstring van vin, nummerplaat, merk, model en kleur.
 */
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

    protected function beforeStoreGuard(array $data): ?Response
    {
        $vin = Vin::normalize($data['vin'] ?? null);
        $isActive = !isset($data['is_active']) || (int) $data['is_active'] === 1;
        if ($vin !== null && $isActive) {
            return $this->duplicateVinResponse($vin, null);
        }
        return null;
    }

    protected function beforeUpdate(int $id, array $data, array $existing): ?Response
    {
        $vin = array_key_exists('vin', $data)
            ? Vin::normalize($data['vin'])
            : Vin::normalize($existing['vin'] ?? null);
        $isActive = isset($data['is_active'])
            ? (int) $data['is_active'] === 1
            : (int) ($existing['is_active'] ?? 1) === 1;
        if ($vin !== null && $isActive) {
            return $this->duplicateVinResponse($vin, $id);
        }
        return null;
    }

    /** 409 als een ander actief voertuig dit chassisnummer al heeft. */
    private function duplicateVinResponse(string $vin, ?int $excludeId): ?Response
    {
        $sql = 'SELECT id, license_plate FROM vehicles
                WHERE UPPER(vin) = ? AND is_active = 1';
        $params = [$vin];
        if ($excludeId !== null) {
            $sql .= ' AND id <> ?';
            $params[] = $excludeId;
        }
        $other = Database::fetchOne($sql . ' LIMIT 1', $params);
        if ($other === null) {
            return null;
        }
        return $this->error(
            'Chassisnummer (VIN) ' . $vin . ' hoort al bij een ander actief voertuig'
            . ' (nummerplaat ' . (string) ($other['license_plate'] ?? '?') . ')',
            'VIN_DUPLICATE',
            ['vin' => ['Dit chassisnummer (VIN) is al in gebruik bij een actief voertuig']],
            409
        );
    }

    protected function beforeDestroy(array $existing): ?Response
    {
        $count = Database::fetchOne(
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
