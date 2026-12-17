<?php

declare(strict_types=1);

namespace GaragePro\Events;

use GaragePro\Core\Logger;

/**
 * Event Service Provider — registers all event listeners.
 *
 * Called once during bootstrap to wire domain events to their handlers.
 * Each listener receives an EventInterface object.
 */
class EventServiceProvider
{
    private Logger $logger;

    public function __construct(?Logger $logger = null)
    {
        $this->logger = $logger ?? new Logger();
    }

    /**
     * Register all event listeners.
     */
    public function register(): void
    {
        // ── Audit logging for all domain events ──
        $this->registerAuditListeners();

        // ── Business logic listeners ──
        $this->registerBusinessListeners();
    }

    /**
     * Centralized audit logging — every domain event gets logged.
     */
    private function registerAuditListeners(): void
    {
        $events = [
            'customer.created',
            'invoice.created',
            'order.created',
            'order.delivered',
            'workorder.updated',
            'gdpr.erasure',
            'payment.received',
        ];

        foreach ($events as $eventName) {
            EventDispatcher::subscribe($eventName, function (EventInterface $event) {
                $this->logger->info("Domain event: {$event->getName()}", $event->getData());
            });
        }
    }

    /**
     * Business logic event listeners.
     */
    private function registerBusinessListeners(): void
    {
        // When a workorder is completed → update customer's last_visit
        EventDispatcher::subscribe('workorder.updated', function (EventInterface $event) {
            $data = $event->getData();
            if (($data['status'] ?? '') === 'COMPLETED' && ($data['customer_id'] ?? 0)) {
                try {
                    \GaragePro\Core\Database::execute(
                        "UPDATE customers SET last_visit = NOW() WHERE id = ?",
                        [$data['customer_id']]
                    );
                } catch (\Exception $e) {
                    $this->logger->error('Event listener failed: update last_visit', [
                        'error' => $e->getMessage(),
                        'customer_id' => $data['customer_id'] ?? null,
                    ]);
                }
            }
        });

        // When GDPR erasure occurs → log to notifications_log for compliance trail
        EventDispatcher::subscribe('gdpr.erasure', function (EventInterface $event) {
            $data = $event->getData();
            try {
                \GaragePro\Core\Database::execute(
                    "INSERT INTO notifications_log (recipient_email, event_type, subject, body, channel, status, reference_type, reference_id)
                     VALUES ('gdpr-audit@system', 'gdpr_erasure', 'GDPR Art.17 Erasure', ?, 'IN_APP', 'SENT', 'customer', ?)",
                    [
                        json_encode([
                            'customer_id' => $data['customer_id'],
                            'erased_by' => $data['erased_by'],
                            'timestamp' => date('c'),
                        ]),
                        $data['customer_id'],
                    ]
                );
            } catch (\Exception $e) {
                $this->logger->error('GDPR audit log failed', ['error' => $e->getMessage()]);
            }
        });

        // When payment received → log for cashbook reconciliation
        EventDispatcher::subscribe('payment.received', function (EventInterface $event) {
            $data = $event->getData();
            $this->logger->info('Payment received', [
                'invoice_id' => $data['invoice_id'] ?? null,
                'amount' => $data['amount'] ?? 0,
                'method' => $data['method'] ?? 'unknown',
            ]);
        });
    }
}
