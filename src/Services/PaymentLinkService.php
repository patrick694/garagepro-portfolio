<?php

declare(strict_types=1);

namespace GaragePro\Services;

use PDO;

/**
 * PaymentLinkService — anonieme betaalpagina per factuur (v41).
 *
 * Token: 32 random bytes (64 hex-tekens), alleen de SHA-256 hash
 * in de DB. Eén actieve link per factuur: een nieuwe link trekt
 * de oude in. Expiry (default 30 dagen, max 90) + handmatig
 * intrekken. De publieke payload bevat alleen minimale
 * factuurinfo — nooit klantnaam/adres/btw-nummer.
 */
class PaymentLinkService
{
    public const DEFAULT_TTL_DAYS = 30;
    public const MAX_TTL_DAYS = 90;

    public function __construct(private PDO $db)
    {
    }

    /**
     * Maak (of vervang) de betaallink voor een factuur.
     *
     * @return array{token: string, expires_at: string}
     */
    public function create(int $invoiceId, ?int $createdBy = null, int $ttlDays = self::DEFAULT_TTL_DAYS): array
    {
        $ttlDays = max(1, min($ttlDays, self::MAX_TTL_DAYS));
        $now = date('Y-m-d H:i:s');
        $expiresAt = date('Y-m-d H:i:s', time() + $ttlDays * 86400);
        $token = bin2hex(random_bytes(32));
        $this->db->beginTransaction();
        try {
            $this->db->prepare(
                'UPDATE invoice_payment_links SET revoked_at = ?
                 WHERE invoice_id = ? AND revoked_at IS NULL'
            )->execute([$now, $invoiceId]);
            $this->db->prepare(
                'INSERT INTO invoice_payment_links
                    (invoice_id, token_hash, expires_at, created_by, created_at)
                 VALUES (?, ?, ?, ?, ?)'
            )->execute([$invoiceId, hash('sha256', $token), $expiresAt, $createdBy, $now]);
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
        return ['token' => $token, 'expires_at' => $expiresAt];
    }

    /** Trek alle actieve links voor een factuur in. Geeft aantal terug. */
    public function revoke(int $invoiceId): int
    {
        $stmt = $this->db->prepare(
            'UPDATE invoice_payment_links SET revoked_at = ?
             WHERE invoice_id = ? AND revoked_at IS NULL'
        );
        $stmt->execute([date('Y-m-d H:i:s'), $invoiceId]);
        return $stmt->rowCount();
    }

    /**
     * Los een publiek token op naar de factuur-id.
     * Null bij onbekend/verlopen/ingetrokken token (geen onderscheid
     * naar buiten: geen oracle over welke tokens bestaan).
     */
    public function resolve(string $token): ?int
    {
        if (preg_match('/^[a-f0-9]{64}$/', $token) !== 1) {
            return null;
        }
        $stmt = $this->db->prepare(
            'SELECT id, invoice_id, expires_at, revoked_at
             FROM invoice_payment_links WHERE token_hash = ? LIMIT 1'
        );
        $stmt->execute([hash('sha256', $token)]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false || !empty($row['revoked_at'])) {
            return null;
        }
        if (strtotime((string) $row['expires_at']) <= time()) {
            return null;
        }
        // Throttle: hooguit 1 write per 5 min per link (hot-row DoS).
        $this->db->prepare(
            'UPDATE invoice_payment_links SET last_accessed_at = ? WHERE id = ?'
            . ' AND (last_accessed_at IS NULL OR last_accessed_at < ?)'
        )->execute([
            date('Y-m-d H:i:s'),
            (int) $row['id'],
            date('Y-m-d H:i:s', time() - 300),
        ]);
        return (int) $row['invoice_id'];
    }

    /**
     * Minimale publieke payload (puur/testbaar). Bewust géén
     * klantgegevens: alleen wat nodig is om te betalen.
     *
     * @param array<string, mixed> $invoice invoices-rij
     * @param array<string, mixed> $company company_settings-rij
     * @return array<string, mixed>
     */
    public static function publicPayload(array $invoice, array $company): array
    {
        $status = (string) ($invoice['payment_status'] ?? 'open');
        $total = round((float) ($invoice['total'] ?? 0), 2);
        // Alleen het restbedrag: al betaalde delen (CODA/kasboek, door
        // de caller aangeleverd als paid_amount) tellen niet opnieuw.
        // Betaald/geannuleerd/concept is nooit (meer) betaalbaar, ook
        // niet als de link vóór de annulering is aangemaakt.
        $paidAmount = max(0.0, round((float) ($invoice['paid_amount'] ?? 0), 2));
        $amountDue = in_array($status, ['betaald', 'geannuleerd', 'concept'], true)
            ? 0.0
            : max(0.0, round($total - $paidAmount, 2));
        $reference = (string) ($invoice['structured_reference'] ?? '');
        // GP-006: een concept heeft nog geen OGM; id-fallback
        // alleen voor legacy uitgegeven facturen.
        if ($reference === '' && !empty($invoice['id']) && $status !== 'concept') {
            $reference = BelgianInvoice::structuredReference((int) $invoice['id']);
        }
        $epcPayload = null;
        if ($amountDue > 0) {
            $epc = BelgianInvoice::epcPayload(
                (string) ($company['company_name'] ?? ''),
                (string) ($company['iban'] ?? ''),
                $amountDue,
                $reference,
                (string) ($company['bic'] ?? '')
            );
            $epcPayload = $epc['payload'] !== '' ? $epc['payload'] : null;
        }
        return [
            'invoice_number' => (string) ($invoice['invoice_number'] ?? ''),
            'amount_due' => $amountDue,
            'currency' => 'EUR',
            'structured_communication' => $reference,
            'epc_payload' => $epcPayload,
            'status' => $status,
            'due_date' => $invoice['due_date'] ?? null,
            'company_name' => (string) ($company['company_name'] ?? ''),
        ];
    }
}
