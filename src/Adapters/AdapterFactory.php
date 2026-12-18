<?php

declare(strict_types=1);

namespace GaragePro\Adapters;

use GaragePro\Adapters\Implementations\MockSupplierAdapter;
use GaragePro\Adapters\Implementations\AutoPartsSupplierAdapter;
use GaragePro\Core\Logger;

/**
 * Adapter Factory
 *
 * Creates appropriate supplier adapter based on supplier type
 */
class AdapterFactory
{
    private static ?Logger $logger = null;

    private static function getLogger(): Logger
    {
        if (self::$logger === null) {
            self::$logger = new Logger();
        }
        return self::$logger;
    }

    public static function create(string $type, string $apiKey = '', string $apiEndpoint = ''): SupplierAdapterInterface
    {
        self::getLogger();

        return match ($type) {
            'mock' => new MockSupplierAdapter(),
            'parts' => new AutoPartsSupplierAdapter($apiKey, $apiEndpoint),
            'electronics' => new AutoPartsSupplierAdapter($apiKey, $apiEndpoint), // Could use different adapter
            default => new MockSupplierAdapter(),
        };
    }

    public static function createFromSupplier(array $supplierData): SupplierAdapterInterface
    {
        $type = $supplierData['type'] ?? 'mock';
        $apiKey = $supplierData['api_key'] ?? '';
        $apiEndpoint = $supplierData['api_endpoint'] ?? '';

        self::getLogger()->debug('Creating adapter', [
            'type' => $type,
            'supplier_id' => $supplierData['id'] ?? null,
        ]);

        return self::create($type, $apiKey, $apiEndpoint);
    }
}
