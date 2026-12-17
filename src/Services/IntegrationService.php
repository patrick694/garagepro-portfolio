<?php

declare(strict_types=1);

namespace GaragePro\Services;

use GaragePro\Core\Service;
use GaragePro\Repositories\Implementations\MySQLSupplierRepository;
use GaragePro\Adapters\AdapterFactory;
use GaragePro\Exceptions\ExternalApiException;

/**
 * Integration Service
 *
 * Handles communication with external supplier APIs
 */
class IntegrationService extends Service
{
    private MySQLSupplierRepository $supplierRepo;

    public function __construct()
    {
        parent::__construct();
        $this->supplierRepo = new MySQLSupplierRepository();
    }

    /**
     * Check availability with supplier
     */
    public function checkAvailability(int $supplierId, string $partCode, int $quantity): array
    {
        try {
            $supplier = $this->supplierRepo->findById($supplierId);
            if (!$supplier) {
                throw new ExternalApiException('Supplier not found');
            }

            $adapter = AdapterFactory::createFromSupplier($supplier);
            $availability = $adapter->checkAvailability($partCode, $quantity);

            $this->logInfo('Availability checked', [
                'supplier_id' => $supplierId,
                'part_code' => $partCode,
                'available' => $availability['available'] ?? false,
            ]);

            return $availability;
        } catch (\Exception $e) {
            $this->logError('Availability check failed', [
                'supplier_id' => $supplierId,
                'error' => $e->getMessage(),
            ]);
            throw new ExternalApiException('Availability check failed: ' . $e->getMessage());
        }
    }

    /**
     * Get price from supplier
     */
    public function getPrice(int $supplierId, string $partCode, int $quantity): ?float
    {
        try {
            $supplier = $this->supplierRepo->findById($supplierId);
            if (!$supplier) {
                throw new ExternalApiException('Supplier not found');
            }

            $adapter = AdapterFactory::createFromSupplier($supplier);
            $price = $adapter->getPrice($partCode, $quantity);

            $this->logInfo('Price retrieved', [
                'supplier_id' => $supplierId,
                'part_code' => $partCode,
                'price' => $price,
            ]);

            return $price;
        } catch (\Exception $e) {
            $this->logError('Price retrieval failed', [
                'supplier_id' => $supplierId,
                'error' => $e->getMessage(),
            ]);
            return null;
        }
    }

    /**
     * Place order with supplier
     */
    public function placeOrder(int $supplierId, array $items): array
    {
        try {
            $supplier = $this->supplierRepo->findById($supplierId);
            if (!$supplier) {
                throw new ExternalApiException('Supplier not found');
            }

            $adapter = AdapterFactory::createFromSupplier($supplier);
            $result = $adapter->placeOrder($items);

            $this->logInfo('Order placed with supplier', [
                'supplier_id' => $supplierId,
                'items_count' => count($items),
                'reference' => $result['supplier_reference'] ?? null,
            ]);

            return $result;
        } catch (\Exception $e) {
            $this->logError('Order placement failed', [
                'supplier_id' => $supplierId,
                'error' => $e->getMessage(),
            ]);
            throw new ExternalApiException('Order placement failed: ' . $e->getMessage());
        }
    }

    /**
     * Get order status from supplier
     */
    public function getOrderStatus(int $supplierId, string $supplierReference): array
    {
        try {
            $supplier = $this->supplierRepo->findById($supplierId);
            if (!$supplier) {
                throw new ExternalApiException('Supplier not found');
            }

            $adapter = AdapterFactory::createFromSupplier($supplier);
            $status = $adapter->getOrderStatus($supplierReference);

            $this->logInfo('Order status retrieved', [
                'supplier_id' => $supplierId,
                'reference' => $supplierReference,
                'status' => $status['status'] ?? 'unknown',
            ]);

            return $status;
        } catch (\Exception $e) {
            $this->logError('Status retrieval failed', [
                'supplier_id' => $supplierId,
                'error' => $e->getMessage(),
            ]);
            return ['status' => 'unknown'];
        }
    }

    /**
     * Cancel order with supplier
     */
    public function cancelOrder(int $supplierId, string $supplierReference): bool
    {
        try {
            $supplier = $this->supplierRepo->findById($supplierId);
            if (!$supplier) {
                throw new ExternalApiException('Supplier not found');
            }

            $adapter = AdapterFactory::createFromSupplier($supplier);
            $result = $adapter->cancelOrder($supplierReference);

            $this->logInfo('Order cancelled with supplier', [
                'supplier_id' => $supplierId,
                'reference' => $supplierReference,
            ]);

            return $result;
        } catch (\Exception $e) {
            $this->logError('Order cancellation failed', [
                'supplier_id' => $supplierId,
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }
}
