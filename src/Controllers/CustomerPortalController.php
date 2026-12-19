<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Controller;
use GaragePro\Core\Response;
use GaragePro\Core\Database;
use GaragePro\Core\Request;

class CustomerPortalController extends Controller
{
    public function __construct(?Request $request = null)
    {
        parent::__construct($request);
    }

    public function dashboard(): Response
    {
        $ctx = $this->requirePortalAuth();
        try {
            $invoiceStats = Database::fetchOne(
                'SELECT COUNT(*) as total_invoices,
                    SUM(CASE WHEN payment_status = "betaald" THEN 1 ELSE 0 END) as paid,
                    SUM(CASE WHEN payment_status IN ("open","verstuurd","deels_betaald","vervallen") THEN 1 ELSE 0 END) as open,
                    COALESCE(SUM(CASE WHEN payment_status IN ("open","verstuurd","deels_betaald","vervallen") THEN total ELSE 0 END), 0) as open_amount
                 FROM invoices WHERE customer_id = ? AND type = "factuur" AND portal_visible = 1 AND deleted_at IS NULL',
                [$ctx['customer_id']]
            );
            $quoteStats = Database::fetchOne(
                'SELECT COUNT(*) as total_quotes,
                    SUM(CASE WHEN signature_received_at IS NOT NULL THEN 1 ELSE 0 END) as signed,
                    SUM(CASE WHEN signature_requested = 1 AND signature_received_at IS NULL THEN 1 ELSE 0 END) as awaiting_signature
                 FROM invoices WHERE customer_id = ? AND type = "offerte" AND portal_visible = 1 AND deleted_at IS NULL',
                [$ctx['customer_id']]
            );
            $customer = Database::fetchOne(
                'SELECT name, first_name, company_name, email, phone FROM customers WHERE id = ?',
                [$ctx['customer_id']]
            );
            $this->logAction($ctx, 'view_dashboard');
            return $this->success(['customer' => $customer, 'invoices' => $invoiceStats, 'quotes' => $quoteStats]);
        } catch (\Exception $e) {
            $this->getLogger()->error('Portal dashboard error', ['error' => $e->getMessage()]);
            return $this->error('Er is een fout opgetreden', 'INTERNAL_ERROR', [], 500);
        }
    }

    public function invoices(): Response
    {
        $ctx = $this->requirePortalAuth();
        try {
            $invoices = Database::fetchAll(
                'SELECT id, invoice_number, type, subtotal, vat_amount, total AS total_amount,
                        payment_status, issue_date, due_date, paid_date, notes
                 FROM invoices WHERE customer_id = ? AND type = "factuur" AND portal_visible = 1 AND deleted_at IS NULL
                 ORDER BY issue_date DESC',
                [$ctx['customer_id']]
            );
            $this->logAction($ctx, 'view_invoices');
            return $this->success(['invoices' => $invoices]);
        } catch (\Exception $e) {
            $this->getLogger()->error('Portal invoices error', ['error' => $e->getMessage()]);
            return $this->error('Er is een fout opgetreden', 'INTERNAL_ERROR', [], 500);
        }
    }

    public function invoiceDetail(int $id): Response
    {
        $ctx = $this->requirePortalAuth();
        try {
            $invoice = Database::fetchOne(
                'SELECT id, invoice_number, type, (SELECT name FROM customers WHERE id = invoices.customer_id) AS customer_name, subtotal, vat_amount, total AS total_amount,
                        payment_status, payment_type, issue_date, due_date, paid_date, sent_date, notes
                 FROM invoices WHERE id = ? AND customer_id = ? AND type = "factuur" AND portal_visible = 1 AND deleted_at IS NULL',
                [$id, $ctx['customer_id']]
            );
            if (!$invoice) {
                return $this->notFound('Factuur niet gevonden');
            }

            $lines = Database::fetchAll(
                'SELECT id, description, quantity, unit_price, vat_percentage AS vat_rate, vat_amount, total AS line_total
                 FROM invoice_lines WHERE invoice_id = ? ORDER BY id ASC',
                [$id]
            );
            $invoice['lines'] = $lines;
            $this->logAction($ctx, 'view_invoice', 'invoice', $id);
            return $this->success(['invoice' => $invoice]);
        } catch (\Exception $e) {
            $this->getLogger()->error('Portal invoice detail error', ['error' => $e->getMessage()]);
            return $this->error('Er is een fout opgetreden', 'INTERNAL_ERROR', [], 500);
        }
    }

    public function quotes(): Response
    {
        $ctx = $this->requirePortalAuth();
        try {
            $quotes = Database::fetchAll(
                'SELECT i.id, i.invoice_number, i.subtotal, i.vat_amount, i.total AS total_amount,
                        i.payment_status, i.issue_date, i.notes,
                        i.signature_requested, i.signature_requested_at, i.signature_received_at,
                        qs.signer_name, qs.signed_at as signature_date
                 FROM invoices i LEFT JOIN quote_signatures qs ON qs.invoice_id = i.id
                 WHERE i.customer_id = ? AND i.type = "offerte" AND i.portal_visible = 1 AND i.deleted_at IS NULL
                 ORDER BY i.issue_date DESC',
                [$ctx['customer_id']]
            );
            $this->logAction($ctx, 'view_quotes');
            return $this->success(['quotes' => $quotes]);
        } catch (\Exception $e) {
            $this->getLogger()->error('Portal quotes error', ['error' => $e->getMessage()]);
            return $this->error('Er is een fout opgetreden', 'INTERNAL_ERROR', [], 500);
        }
    }

    public function quoteDetail(int $id): Response
    {
        $ctx = $this->requirePortalAuth();
        try {
            $quote = Database::fetchOne(
                'SELECT i.id, i.invoice_number, (SELECT name FROM customers WHERE id = i.customer_id) AS customer_name, i.subtotal, i.vat_amount, i.total AS total_amount,
                        i.payment_status, i.issue_date, i.notes,
                        i.signature_requested, i.signature_requested_at, i.signature_received_at
                 FROM invoices i WHERE i.id = ? AND i.customer_id = ? AND i.type = "offerte" AND i.portal_visible = 1 AND i.deleted_at IS NULL',
                [$id, $ctx['customer_id']]
            );
            if (!$quote) {
                return $this->notFound('Offerte niet gevonden');
            }

            $lines = Database::fetchAll(
                'SELECT id, description, quantity, unit_price, vat_percentage AS vat_rate, vat_amount, total AS line_total
                 FROM invoice_lines WHERE invoice_id = ? ORDER BY id ASC',
                [$id]
            );
            $quote['lines'] = $lines;

            $signature = Database::fetchOne(
                'SELECT signer_name, signed_at FROM quote_signatures WHERE invoice_id = ?',
                [$id]
            );
            $quote['signature'] = $signature;
            $this->logAction($ctx, 'view_quote', 'quote', $id);
            return $this->success(['quote' => $quote]);
        } catch (\Exception $e) {
            $this->getLogger()->error('Portal quote detail error', ['error' => $e->getMessage()]);
            return $this->error('Er is een fout opgetreden', 'INTERNAL_ERROR', [], 500);
        }
    }

    public function signQuote(int $id): Response
    {
        $ctx = $this->requirePortalAuth();
        try {
            $data = $this->getRequest()->getJson();
            if ($unknownError = $this->unknownFieldsError($data, ['signature_data', 'signer_name'])) {
                return $unknownError;
            }
            if (!is_string($data['signature_data'] ?? null) || !is_string($data['signer_name'] ?? null)) {
                return $this->error('Handtekening en naam zijn verplicht', 'VALIDATION_ERROR', [], 422);
            }
            $signatureData = $data['signature_data'];
            $signerName = trim($data['signer_name']);

            if (!$signatureData || !$signerName) {
                return $this->error('Handtekening en naam zijn verplicht', 'VALIDATION_ERROR', [], 422);
            }
            if (mb_strlen($signerName) > 255) {
                return $this->error('Naam mag maximaal 255 tekens bevatten', 'VALIDATION_ERROR', [], 422);
            }
            // Handtekening-canvas is klein; een payload van meerdere MB
            // is geen handtekening maar DB-vulling.
            if (strlen($signatureData) > 2000000) {
                return $this->error('Handtekening is te groot', 'VALIDATION_ERROR', [], 413);
            }
            if (!preg_match('/^data:image\/png;base64,[A-Za-z0-9+\/=]+$/', $signatureData)) {
                return $this->error('Ongeldig handtekeningformaat', 'VALIDATION_ERROR', [], 422);
            }
            $base64Part = substr($signatureData, strpos($signatureData, ',') + 1);
            if (strlen($base64Part) < 500) {
                return $this->error('De handtekening lijkt leeg. Teken uw handtekening in het veld.', 'VALIDATION_ERROR', [], 422);
            }

            $quote = Database::fetchOne(
                'SELECT id, invoice_number, signature_requested, signature_received_at
                 FROM invoices WHERE id = ? AND customer_id = ? AND type = "offerte" AND portal_visible = 1 AND deleted_at IS NULL',
                [$id, $ctx['customer_id']]
            );
            if (!$quote) {
                return $this->notFound('Offerte niet gevonden');
            }
            if (!$quote['signature_requested']) {
                return $this->error('Er is geen handtekening gevraagd voor deze offerte', 'NOT_REQUESTED', [], 409);
            }
            if ($quote['signature_received_at']) {
                return $this->error('Deze offerte is al ondertekend', 'ALREADY_SIGNED', [], 409);
            }

            $ip = \GaragePro\Utils\SecurityHelper::getClientIp();
            $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';
            $now = date('Y-m-d H:i:s');

            // Atomair claimen + invoegen in één transactie: twee
            // gelijktijdige ondertekeningen geven één succes en één
            // nette 409, geen duplicate-key-500 of halve toestand.
            Database::beginTransaction();
            try {
                $claim = Database::execute(
                    'UPDATE invoices SET signature_received_at = ?
                     WHERE id = ? AND customer_id = ? AND signature_received_at IS NULL',
                    [$now, $id, $ctx['customer_id']]
                );
                if ($claim->rowCount() === 0) {
                    Database::rollback();
                    return $this->error('Deze offerte is al ondertekend', 'ALREADY_SIGNED', [], 409);
                }
                Database::execute(
                    'INSERT INTO quote_signatures (invoice_id, customer_id, portal_account_id, signature_data, signer_name, signer_ip, user_agent, signed_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                    [$id, $ctx['customer_id'], $ctx['portal_account_id'], $signatureData, $signerName, $ip, $userAgent, $now]
                );
                Database::commit();
            } catch (\GaragePro\Exceptions\DatabaseException | \PDOException $e) {
                if (Database::inTransaction()) {
                    Database::rollback();
                }
                $sqlState = $e instanceof \GaragePro\Exceptions\DatabaseException
                    ? $e->sqlState()
                    : (string) $e->getCode();
                if ($sqlState === '23000') {
                    return $this->error('Deze offerte is al ondertekend', 'ALREADY_SIGNED', [], 409);
                }
                throw $e;
            }

            $this->logAction($ctx, 'sign_quote', 'quote', $id);
            $this->getLogger()->info('Offerte ondertekend via portaal', [
                'invoice_id' => $id, 'invoice_number' => $quote['invoice_number'],
                'customer_id' => $ctx['customer_id'], 'signer_name' => $signerName, 'ip' => $ip,
            ]);

            return $this->success([
                'message' => 'Offerte succesvol ondertekend',
                'invoice_number' => $quote['invoice_number'],
                'signed_at' => $now, 'signer_name' => $signerName,
            ]);
        } catch (\Exception $e) {
            $this->getLogger()->error('Portal sign quote error', ['error' => $e->getMessage()]);
            return $this->error('Er is een fout opgetreden bij het ondertekenen', 'INTERNAL_ERROR', [], 500);
        }
    }

    public function profile(): Response
    {
        $ctx = $this->requirePortalAuth();
        try {
            $customer = Database::fetchOne(
                'SELECT c.id, c.name, c.first_name, c.company_name, c.email, c.phone,
                        c.address, c.city, c.postal_code, c.country, c.vat_number,
                        cpa.email as portal_email, cpa.last_login, cpa.login_count
                 FROM customers c JOIN customer_portal_accounts cpa ON cpa.customer_id = c.id
                 WHERE c.id = ? AND cpa.id = ?',
                [$ctx['customer_id'], $ctx['portal_account_id']]
            );
            if (!$customer) {
                return $this->notFound('Klantprofiel niet gevonden');
            }
            return $this->success(['profile' => $customer]);
        } catch (\Exception $e) {
            $this->getLogger()->error('Portal profile error', ['error' => $e->getMessage()]);
            return $this->error('Er is een fout opgetreden', 'INTERNAL_ERROR', [], 500);
        }
    }

    public function changePassword(): Response
    {
        $ctx = $this->requirePortalAuth();
        try {
            $data = $this->getRequest()->getJson();
            if ($unknownError = $this->unknownFieldsError($data, ['current_password', 'new_password'])) {
                return $unknownError;
            }
            if (!is_string($data['current_password'] ?? null) || !is_string($data['new_password'] ?? null)) {
                return $this->error('Huidig en nieuw wachtwoord zijn verplicht', 'VALIDATION_ERROR', [], 422);
            }
            $currentPassword = $data['current_password'];
            $newPassword = $data['new_password'];

            if (!$currentPassword || !$newPassword) {
                return $this->error('Huidig en nieuw wachtwoord zijn verplicht', 'VALIDATION_ERROR', [], 422);
            }
            $policyErrors = \GaragePro\Utils\PasswordPolicy::errors($newPassword);
            if ($policyErrors !== []) {
                return $this->error($policyErrors[0], 'VALIDATION_ERROR', [], 422);
            }
            if ($newPassword === $currentPassword) {
                return $this->error('Nieuw wachtwoord moet verschillen van het huidige', 'VALIDATION_ERROR', [], 422);
            }

            $account = Database::fetchOne(
                'SELECT password_hash, customer_id, email FROM customer_portal_accounts WHERE id = ?',
                [$ctx['portal_account_id']]
            );
            $auth = new \GaragePro\Core\Auth();
            if (!$account || !$auth->verifyPassword($currentPassword, $account['password_hash'])) {
                return $this->error('Huidig wachtwoord is onjuist', 'AUTH_ERROR', [], 401);
            }

            Database::execute(
                'UPDATE customer_portal_accounts
                    SET password_hash = ?, token_version = token_version + 1,
                        password_changed_at = NOW()
                  WHERE id = ?',
                [$auth->hashPassword($newPassword), $ctx['portal_account_id']]
            );
            $this->logAction($ctx, 'password_change');
            // Oude JWTs zijn dood (token_version); geef deze sessie
            // direct een vers token terug.
            $fresh = Database::fetchOne(
                'SELECT token_version FROM customer_portal_accounts WHERE id = ?',
                [$ctx['portal_account_id']]
            );
            $token = $auth->generateToken([
                'portal' => true,
                'portal_account_id' => (int) $ctx['portal_account_id'],
                'customer_id' => (int) $account['customer_id'],
                'email' => $account['email'],
                'tv' => (int) ($fresh['token_version'] ?? 0),
            ], 7200);
            return $this->success([
                'message' => 'Wachtwoord succesvol gewijzigd',
                'token' => $token,
            ]);
        } catch (\Exception $e) {
            $this->getLogger()->error('Portal change-password error', ['error' => $e->getMessage()]);
            return $this->error('Er is een fout opgetreden', 'INTERNAL_ERROR', [], 500);
        }
    }

    private function requirePortalAuth(): array
    {
        $ctx = $this->getRequest()->getAuthContext();
        if (empty($ctx) || ($ctx['portal'] ?? false) !== true) {
            throw new \GaragePro\Exceptions\AuthenticationException('Niet ingelogd op het klantenportaal');
        }
        return $ctx;
    }

    private function logAction(array $ctx, string $action, ?string $resourceType = null, ?int $resourceId = null): void
    {
        try {
            Database::execute(
                'INSERT INTO customer_portal_log (portal_account_id, customer_id, action, resource_type, resource_id, ip_address, user_agent) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$ctx['portal_account_id'], $ctx['customer_id'], $action, $resourceType, $resourceId,
                 \GaragePro\Utils\SecurityHelper::getClientIp(), $_SERVER['HTTP_USER_AGENT'] ?? null]
            );
        } catch (\Exception $e) {
            $this->getLogger()->error('Portal log failed', ['error' => $e->getMessage()]);
        }
    }
}
