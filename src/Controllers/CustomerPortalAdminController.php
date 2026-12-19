<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Controller;
use GaragePro\Core\Response;
use GaragePro\Core\Database;
use GaragePro\Core\Auth;
use GaragePro\Core\Request;

class CustomerPortalAdminController extends Controller
{
    public function __construct(?Request $request = null)
    {
        parent::__construct($request);
    }

    public function invite(): Response
    {
        $this->requirePermission('customer_portal', 'store');
        try {
            $data = $this->getRequest()->getJson();
            if ($unknownError = $this->unknownFieldsError($data, ['customer_id', 'email'])) {
                return $unknownError;
            }
            // Geen (int)-cast op een array/bool: dat werd klant 1.
            $rawCustomerId = $data['customer_id'] ?? null;
            if (!is_int($rawCustomerId) && !(is_string($rawCustomerId) && ctype_digit($rawCustomerId))) {
                return $this->error('customer_id is verplicht', 'VALIDATION_ERROR', [], 422);
            }
            $customerId = (int) $rawCustomerId;
            if (isset($data['email']) && !is_string($data['email'])) {
                return $this->error('Geldig emailadres is verplicht', 'VALIDATION_ERROR', [], 422);
            }
            $email = trim($data['email'] ?? '');

            if (!$customerId) {
                return $this->error('customer_id is verplicht', 'VALIDATION_ERROR', [], 422);
            }

            $customer = Database::fetchOne('SELECT * FROM customers WHERE id = ?', [$customerId]);
            if (!$customer) {
                return $this->notFound('Klant niet gevonden');
            }

            if (!$email) {
                $email = $customer['email'] ?? '';
            }
            if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return $this->error('Geldig emailadres is verplicht', 'VALIDATION_ERROR', [], 422);
            }

            $existing = Database::fetchOne(
                'SELECT id, is_active FROM customer_portal_accounts WHERE customer_id = ?',
                [$customerId]
            );

            if ($existing && $existing['is_active']) {
                return $this->error('Deze klant heeft al een actief portaal account', 'ALREADY_EXISTS', [], 409);
            }

            $inviteToken = bin2hex(random_bytes(64));
            $inviteExpires = date('Y-m-d H:i:s', strtotime('+7 days'));

            if ($existing) {
                Database::execute(
                    'UPDATE customer_portal_accounts SET email = ?, invite_token = ?, invite_expires = ?, is_active = 0, reset_token = NULL, reset_expires = NULL, token_version = token_version + 1 WHERE id = ?',
                    [$email, hash('sha256', $inviteToken), $inviteExpires, $existing['id']]
                );
            } else {
                Database::execute(
                    'INSERT INTO customer_portal_accounts (customer_id, email, password_hash, is_active, invite_token, invite_expires) VALUES (?, ?, ?, 0, ?, ?)',
                    [$customerId, $email, '', hash('sha256', $inviteToken), $inviteExpires]
                );
            }

            $inviteLink = rtrim($_ENV['APP_URL'] ?? 'http://127.0.0.1:8099', '/') . "/app/portaal/activeren?token={$inviteToken}";

            return $this->success([
                'message' => 'Uitnodiging aangemaakt',
                'email' => $email,
                'invite_token' => $inviteToken,
                'invite_link' => $inviteLink,
                'expires' => $inviteExpires,
            ]);
        } catch (\Exception $e) {
            $this->getLogger()->error('Portal invite error', ['error' => $e->getMessage()]);
            return $this->error('Er is een fout opgetreden', 'INTERNAL_ERROR', [], 500);
        }
    }

    public function accounts(): Response
    {
        $this->requirePermission('customer_portal', 'index');
        try {
            $accounts = Database::fetchAll(
                'SELECT cpa.id, cpa.customer_id, cpa.email, cpa.is_active, cpa.last_login,
                        cpa.login_count, cpa.created_at,
                        c.name as customer_name, c.first_name, c.company_name
                 FROM customer_portal_accounts cpa
                 JOIN customers c ON c.id = cpa.customer_id
                 ORDER BY cpa.created_at DESC'
            );
            return $this->success(['accounts' => $accounts]);
        } catch (\Exception $e) {
            $this->getLogger()->error('Portal accounts list error', ['error' => $e->getMessage()]);
            return $this->error('Er is een fout opgetreden', 'INTERNAL_ERROR', [], 500);
        }
    }

    public function deactivateAccount(int $id): Response
    {
        $this->requirePermission('customer_portal', 'destroy');
        try {
            $account = Database::fetchOne('SELECT * FROM customer_portal_accounts WHERE id = ?', [$id]);
            if (!$account) {
                return $this->notFound('Portaal account niet gevonden');
            }

            Database::execute('UPDATE customer_portal_accounts SET is_active = 0 WHERE id = ?', [$id]);
            return $this->success(['message' => 'Account gedeactiveerd']);
        } catch (\Exception $e) {
            $this->getLogger()->error('Portal deactivate error', ['error' => $e->getMessage()]);
            return $this->error('Er is een fout opgetreden', 'INTERNAL_ERROR', [], 500);
        }
    }

    public function requestSignature(int $invoiceId): Response
    {
        $this->requirePermission('customer_portal', 'store');
        try {
            $data = $this->getRequest()->getJson();
            if ($unknownError = $this->unknownFieldsError($data, [])) {
                return $unknownError;
            }
            $invoice = Database::fetchOne(
                'SELECT * FROM invoices WHERE id = ? AND type = "offerte" AND deleted_at IS NULL',
                [$invoiceId]
            );
            if (!$invoice) {
                return $this->notFound('Offerte niet gevonden');
            }
            if ($invoice['signature_received_at']) {
                return $this->error('Deze offerte is al ondertekend', 'ALREADY_SIGNED', [], 409);
            }

            $portalAccount = Database::fetchOne(
                'SELECT id, email, is_active FROM customer_portal_accounts WHERE customer_id = ?',
                [$invoice['customer_id']]
            );
            if (!$portalAccount || !$portalAccount['is_active']) {
                return $this->error('Deze klant heeft geen actief portaal account. Stuur eerst een uitnodiging.', 'NO_PORTAL_ACCOUNT', [], 422);
            }

            $now = date('Y-m-d H:i:s');
            Database::execute(
                'UPDATE invoices SET signature_requested = 1, signature_requested_at = ?, portal_visible = 1 WHERE id = ?',
                [$now, $invoiceId]
            );

            return $this->success([
                'message' => 'Handtekening aangevraagd',
                'invoice_number' => $invoice['invoice_number'],
                'requested_at' => $now,
                'portal_email' => $portalAccount['email'],
            ]);
        } catch (\Exception $e) {
            $this->getLogger()->error('Request signature error', ['error' => $e->getMessage()]);
            return $this->error('Er is een fout opgetreden', 'INTERNAL_ERROR', [], 500);
        }
    }

    public function toggleVisibility(int $id): Response
    {
        $this->requirePermission('customer_portal', 'update');
        try {
            $data = $this->getRequest()->getJson();
            if ($unknownError = $this->unknownFieldsError($data, ['visible'])) {
                return $unknownError;
            }
            if (!array_key_exists('visible', $data) || !is_bool($data['visible'])) {
                return $this->error('visible moet true of false zijn', 'VALIDATION_ERROR', [], 422);
            }
            $visible = $data['visible'];

            $invoice = Database::fetchOne(
                'SELECT id, invoice_number FROM invoices WHERE id = ? AND deleted_at IS NULL',
                [$id]
            );
            if (!$invoice) {
                return $this->notFound('Factuur/offerte niet gevonden');
            }

            Database::execute('UPDATE invoices SET portal_visible = ? WHERE id = ?', [$visible ? 1 : 0, $id]);

            return $this->success([
                'message' => $visible ? 'Zichtbaar in portaal' : 'Verborgen in portaal',
                'invoice_number' => $invoice['invoice_number'],
                'portal_visible' => $visible,
            ]);
        } catch (\Exception $e) {
            $this->getLogger()->error('Toggle visibility error', ['error' => $e->getMessage()]);
            return $this->error('Er is een fout opgetreden', 'INTERNAL_ERROR', [], 500);
        }
    }

    public function getSignature(int $invoiceId): Response
    {
        $this->requirePermission('customer_portal', 'index');
        try {
            $signature = Database::fetchOne(
                'SELECT qs.*, i.invoice_number, (SELECT name FROM customers WHERE id = i.customer_id) AS customer_name, i.total AS total_amount,
                        c.name, c.first_name, c.company_name, c.email as customer_email
                 FROM quote_signatures qs
                 JOIN invoices i ON i.id = qs.invoice_id
                 JOIN customers c ON c.id = qs.customer_id
                 WHERE qs.invoice_id = ?',
                [$invoiceId]
            );
            if (!$signature) {
                return $this->notFound('Geen handtekening gevonden voor deze offerte');
            }
            return $this->success(['signature' => $signature]);
        } catch (\Exception $e) {
            $this->getLogger()->error('Get signature error', ['error' => $e->getMessage()]);
            return $this->error('Er is een fout opgetreden', 'INTERNAL_ERROR', [], 500);
        }
    }

    public function activityLog(): Response
    {
        $this->requirePermission('customer_portal', 'index');
        try {
            $pagination = $this->getPaginationParams();
            $logs = Database::fetchAll(
                'SELECT cpl.*, cpa.email as portal_email,
                        c.name as customer_name, c.first_name, c.company_name
                 FROM customer_portal_log cpl
                 JOIN customer_portal_accounts cpa ON cpa.id = cpl.portal_account_id
                 JOIN customers c ON c.id = cpl.customer_id
                 ORDER BY cpl.created_at DESC LIMIT ? OFFSET ?',
                [$pagination['per_page'], $pagination['offset']]
            );
            $total = Database::fetchOne('SELECT COUNT(*) as count FROM customer_portal_log');
            return $this->success([
                'log' => $logs,
                'pagination' => ['page' => $pagination['page'], 'per_page' => $pagination['per_page'], 'total' => (int)$total['count']],
            ]);
        } catch (\Exception $e) {
            $this->getLogger()->error('Portal log error', ['error' => $e->getMessage()]);
            return $this->error('Er is een fout opgetreden', 'INTERNAL_ERROR', [], 500);
        }
    }
}
