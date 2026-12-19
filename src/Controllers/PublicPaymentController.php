<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Controller;
use GaragePro\Core\Database;
use GaragePro\Core\Response;
use GaragePro\Services\PaymentLinkService;
use GaragePro\Utils\RateLimiter;
use GaragePro\Utils\SecurityHelper;

/**
 * PublicPaymentController — anonieme betaalpagina (v41).
 *
 *   POST   /api/v1/invoices/{id}/payment-link  (auth) {ttl_days?}
 *          → {url, token, token_expires_at} (nieuwe link trekt oude in)
 *   DELETE /api/v1/invoices/{id}/payment-link  (auth) → {revoked: true}
 *   GET    /api/v1/public/payment/{token}      (publiek, rate-limited)
 *   POST   /api/v1/public/payment {token}      (voorkeur: token niet in URL)
 *          → minimale factuurinfo, geen klant-PII
 */
class PublicPaymentController extends Controller
{
    private function service(): PaymentLinkService
    {
        return new PaymentLinkService(Database::getInstance());
    }

    public function createLink(): Response
    {
        $auth = $this->requirePermission('invoice', 'update');
        $invoiceId = (int) $this->getRequest()->getParam('id');
        $data = $this->getRequest()->getJson();
        if ($unknownError = $this->unknownFieldsError($data, ['ttl_days'])) {
            return $unknownError;
        }
        $ttlDays = PaymentLinkService::DEFAULT_TTL_DAYS;
        if (array_key_exists('ttl_days', $data)) {
            if (
                !is_int($data['ttl_days']) || $data['ttl_days'] < 1
                || $data['ttl_days'] > PaymentLinkService::MAX_TTL_DAYS
            ) {
                return $this->error(
                    'ttl_days moet een geheel getal tussen 1 en '
                    . PaymentLinkService::MAX_TTL_DAYS . ' zijn',
                    'VALIDATION_ERROR',
                    [],
                    422
                );
            }
            $ttlDays = $data['ttl_days'];
        }
        $invoice = Database::fetchOne(
            'SELECT id, payment_status FROM invoices WHERE id = ? AND deleted_at IS NULL LIMIT 1',
            [$invoiceId]
        );
        if (!$invoice) {
            return $this->notFound('Factuur niet gevonden');
        }
        if (($invoice['payment_status'] ?? '') === 'concept') {
            return $this->error(
                'Een conceptfactuur heeft nog geen betaallink; geef de factuur eerst uit',
                'VALIDATION_ERROR',
                [],
                422
            );
        }
        if (($invoice['payment_status'] ?? '') === 'geannuleerd') {
            return $this->error(
                'Een geannuleerde factuur kan niet meer betaald worden',
                'VALIDATION_ERROR',
                [],
                422
            );
        }
        $link = $this->service()->create($invoiceId, (int) $auth['user_id'], $ttlDays);
        return $this->success([
            // Fragment-contract: token in #token= zodat het nooit in
            // server-/proxy-logs of Referer belandt. De publieke API
            // blijft GET /api/v1/public/payment/{token}.
            'url' => '/betaal#token=' . $link['token'],
            'token' => $link['token'],
            'token_expires_at' => $link['expires_at'],
        ], 201);
    }

    public function revokeLink(): Response
    {
        $this->requirePermission('invoice', 'update');
        $invoiceId = (int) $this->getRequest()->getParam('id');
        $invoice = Database::fetchOne(
            'SELECT id FROM invoices WHERE id = ? AND deleted_at IS NULL LIMIT 1',
            [$invoiceId]
        );
        if (!$invoice) {
            return $this->notFound('Factuur niet gevonden');
        }
        $revoked = $this->service()->revoke($invoiceId);
        return $this->success(['revoked' => true, 'revoked_count' => $revoked]);
    }

    /** GET /api/v1/public/payment/{token} — anoniem, minimale info. */
    public function show(): Response
    {
        $ip = SecurityHelper::getClientIp();
        [$allowed, , $retryAfter] = RateLimiter::check("public-payment:{$ip}", 60, 300);
        if (!$allowed) {
            return $this->error(
                'Te veel verzoeken. Probeer later opnieuw.',
                'RATE_LIMITED',
                ['retry_after' => $retryAfter],
                429
            )->setHeader('Retry-After', (string) $retryAfter);
        }
        // Token bij voorkeur uit POST-body of header (niet in URL-logs);
        // GET-pad blijft voor bestaande links werken.
        $body = $this->getRequest()->getJson();
        $token = (string) ($body['token']
            ?? ($_SERVER['HTTP_X_PAYMENT_TOKEN'] ?? '')
            ?: $this->getRequest()->getParam('token'));
        $invoiceId = $this->service()->resolve($token);
        if ($invoiceId === null) {
            return $this->notFound('Betaallink niet gevonden of verlopen');
        }
        $invoice = Database::fetchOne(
            'SELECT id, invoice_number, total, payment_status, due_date,
                    structured_reference
             FROM invoices WHERE id = ? AND deleted_at IS NULL LIMIT 1',
            [$invoiceId]
        );
        if (!$invoice) {
            return $this->notFound('Betaallink niet gevonden of verlopen');
        }
        $invoice['paid_amount'] = $this->paidAmount($invoice);
        $company = Database::fetchOne(
            'SELECT company_name, iban, bic FROM company_settings WHERE id = 1'
        ) ?: [];
        return $this->success(PaymentLinkService::publicPayload($invoice, $company));
    }

    /**
     * Al betaald bedrag op deze factuur: gereconcilieerde CODA-
     * betalingen + handmatige kasboek-ontvangsten die niet al aan een
     * CODA-transactie hangen (zelfde som als
     * CodaService::recalculateInvoicePaymentStatus). Zonder dit vroeg
     * de betaalpagina bij deels_betaald opnieuw het volledige totaal.
     *
     * @param array<string, mixed> $invoice
     */
    private function paidAmount(array $invoice): float
    {
        $coda = Database::fetchOne(
            'SELECT COALESCE(SUM(amount), 0) AS paid FROM coda_transactions
             WHERE matched_invoice_id = ? AND is_reconciled = 1 AND amount > 0',
            [(int) $invoice['id']]
        );
        $paid = (float) ($coda['paid'] ?? 0);
        if (!empty($invoice['invoice_number'])) {
            $manual = Database::fetchOne(
                "SELECT COALESCE(SUM(CASE WHEN type = 'uit' THEN -amount ELSE amount END), 0) AS net
                 FROM cashbook_entries
                 WHERE reference = ? AND category = 'factuur_betaling' AND deleted_at IS NULL
                   AND id NOT IN (
                       SELECT cashbook_entry_id FROM coda_transactions
                       WHERE cashbook_entry_id IS NOT NULL AND is_reconciled = 1
                   )",
                [(string) $invoice['invoice_number']]
            );
            $paid += max(0.0, (float) ($manual['net'] ?? 0));
        }
        return $paid;
    }
}
