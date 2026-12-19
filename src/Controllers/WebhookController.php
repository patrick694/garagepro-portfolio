<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Config\Config;
use GaragePro\Core\Controller;
use GaragePro\Core\Response;
use GaragePro\Core\Logger;

/**
 * Webhook Controller
 *
 * Handles incoming webhooks from suppliers
 */
class WebhookController extends Controller
{
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Handle supplier webhook (e.g., order status updates)
     */
    public function handleSupplierWebhook(): Response
    {
        try {
            $data = $this->getRequest()->getJson();
            $supplierId = (int)$this->getRequest()->getParam('supplierId');

            $this->logger->info('Webhook received from supplier', [
                'supplier_id' => $supplierId,
                'event_type' => $data['event_type'] ?? 'unknown',
            ]);

            // Replay-bescherming: timestamp-header (indien gestuurd)
            // moet vers zijn; zonder timestamp blijft HMAC vereist.
            $ts = $_SERVER['HTTP_X_WEBHOOK_TIMESTAMP'] ?? null;
            if ($ts !== null && (!is_numeric($ts) || abs(time() - (int) $ts) > 300)) {
                return $this->error('Webhook timestamp verlopen', 'REPLAY_REJECTED', [], 401);
            }
            [$allowed] = \GaragePro\Utils\RateLimiter::check(
                'webhook:' . $supplierId . ':' . \GaragePro\Utils\SecurityHelper::getClientIp(),
                60,
                300,
                true
            );
            if (!$allowed) {
                return $this->error('Te veel webhooks', 'RATE_LIMITED', [], 429);
            }
            // Validate webhook signature (if provided)
            if (!$this->validateWebhookSignature($data)) {
                return $this->error('Invalid signature', 'INVALID_SIGNATURE', [], 401);
            }

            // Strikte payload ná de handtekeningcontrole: alleen de
            // vastgelegde leveranciersvelden. Extra velden wijzen op een
            // afzender die een ander contract verwacht; stil negeren zou
            // dat maskeren zodra verwerking echt geïmplementeerd wordt.
            if (
                $unknownError = $this->unknownFieldsError(
                    $data,
                    ['event_type', 'order_reference', 'status']
                )
            ) {
                return $unknownError;
            }

            // Process webhook based on event type
            $eventType = $data['event_type'] ?? null;

            return match ($eventType) {
                'order_status_changed' => $this->handleOrderStatusChange($data),
                'order_delivered' => $this->handleOrderDelivered($data),
                'order_cancelled' => $this->handleOrderCancelled($data),
                default => $this->error('Onbekend webhook event_type', 'VALIDATION_ERROR', [], 422),
            };
        } catch (\Exception $e) {
            $this->logger->error('Webhook processing error', [
                'error' => $e->getMessage(),
            ]);
            return $this->error('Internal server error', 'INTERNAL_ERROR', [], 500);
        }
    }

    private function handleOrderStatusChange(array $data): Response
    {
        $this->logger->info('Order status changed', [
            'reference' => $data['order_reference'] ?? null,
            'new_status' => $data['status'] ?? null,
        ]);

        // Nog niet geïmplementeerd: eerlijk 501 in plaats van nep-success.

        return $this->error('Webhook-verwerking is nog niet geïmplementeerd', 'NOT_IMPLEMENTED', [], 501);
    }

    private function handleOrderDelivered(array $data): Response
    {
        $this->logger->info('Order delivered', [
            'reference' => $data['order_reference'] ?? null,
        ]);


        return $this->error('Webhook-verwerking is nog niet geïmplementeerd', 'NOT_IMPLEMENTED', [], 501);
    }

    private function handleOrderCancelled(array $data): Response
    {
        $this->logger->info('Order cancelled', [
            'reference' => $data['order_reference'] ?? null,
        ]);


        return $this->error('Webhook-verwerking is nog niet geïmplementeerd', 'NOT_IMPLEMENTED', [], 501);
    }

    /**
     * Validate webhook signature using HMAC-SHA256.
     *
     * Suppliers must send an X-Webhook-Signature header containing:
     *   sha256=<HMAC-SHA256 of raw request body using shared secret>
     *
     * The shared secret is stored in .env as WEBHOOK_SECRET.
     * If no WEBHOOK_SECRET is configured, all webhooks are rejected (fail-closed).
     */
    private function validateWebhookSignature(array $data): bool
    {
        $secret = (string) Config::getInstance()->get('security.webhook_secret', '');

        // Fail-closed: als er geen secret geconfigureerd is, weiger alles
        if (empty($secret)) {
            $this->logger->warning('Webhook rejected: WEBHOOK_SECRET not configured in .env');
            return false;
        }

        $signatureHeader = $_SERVER['HTTP_X_WEBHOOK_SIGNATURE']
            ?? $_SERVER['HTTP_X_SIGNATURE']
            ?? '';

        if (empty($signatureHeader)) {
            $this->logger->warning('Webhook rejected: no signature header present');
            return false;
        }

        // Verwacht formaat: "sha256=<hex>"
        if (!str_starts_with($signatureHeader, 'sha256=')) {
            $this->logger->warning('Webhook rejected: invalid signature format');
            return false;
        }

        $providedHash = substr($signatureHeader, 7);
        $rawBody = file_get_contents('php://input') ?: '';
        $expectedHash = hash_hmac('sha256', $rawBody, $secret);

        // Gebruik timing-safe vergelijking om timing attacks te voorkomen
        if (!hash_equals($expectedHash, $providedHash)) {
            $this->logger->warning('Webhook rejected: signature mismatch', [
                'provided_prefix' => substr($providedHash, 0, 8) . '...',
            ]);
            return false;
        }

        return true;
    }
}
