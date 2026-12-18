<?php

declare(strict_types=1);

namespace GaragePro\Services;

use GaragePro\Core\Service;
use GaragePro\Core\Auth;
use GaragePro\Core\Database;
use GaragePro\Services\GmailService;

/**
 * QuotePortalService — Automatische klantenportaal-integratie bij offertes.
 *
 * Wanneer een offerte wordt aangemaakt of verzonden:
 * 1. Check of de klant al een portaalaccount heeft
 * 2. Zo niet: maak automatisch een account aan met een tijdelijk wachtwoord
 * 3. Maak de offerte zichtbaar in het portaal
 * 4. Verstuur een professionele email met portaallink + inloggegevens
 *
 * Beveiligingsmaatregelen:
 * - Wachtwoorden worden gegenereerd met cryptografisch veilige random bytes
 * - Wachtwoord wordt gehasht met bcrypt (cost 12) opgeslagen in DB
 * - must_change_password flag dwingt wachtwoordwijziging af bij eerste inlog
 * - Alle acties worden gelogd in customer_portal_log en quote_portal_emails
 * - Anti-spam: voorkomt dubbele emails voor dezelfde offerte
 */
class QuotePortalService extends Service
{
    private Auth $auth;
    private GmailService $gmail;

    /** Admin user ID voor Gmail verzending */
    private const GMAIL_SENDER_USER_ID = 2;

    /** Wachtwoord lengte voor gegenereerde wachtwoorden */
    private const PASSWORD_LENGTH = 12;

    /** Portaal URL basis */
    private function portalUrl(): string
    {
        return rtrim($_ENV['APP_URL'] ?? 'http://127.0.0.1:8099', '/') . '/app/portaal/';
    }

    public function __construct()
    {
        parent::__construct();
        $this->auth = new Auth();
        $this->gmail = new GmailService();
    }

    /**
     * Verwerk een offerte voor het klantenportaal.
     */
    public function processQuoteForPortal(int $invoiceId, ?int $triggeredByUserId = null): array
    {
        try {
            $invoice = Database::fetchOne(
                'SELECT * FROM invoices WHERE id = ? AND type = "offerte" AND deleted_at IS NULL',
                [$invoiceId]
            );

            if (!$invoice) {
                return ['success' => false, 'message' => 'Offerte niet gevonden'];
            }

            $customerId = (int)$invoice['customer_id'];
            if (!$customerId) {
                return ['success' => false, 'message' => 'Offerte heeft geen klant gekoppeld'];
            }

            $customer = Database::fetchOne(
                'SELECT * FROM customers WHERE id = ? AND deleted_at IS NULL',
                [$customerId]
            );

            if (!$customer) {
                return ['success' => false, 'message' => 'Klant niet gevonden'];
            }

            $customerEmail = trim($customer['email'] ?? '');
            if (!$customerEmail || !filter_var($customerEmail, FILTER_VALIDATE_EMAIL)) {
                $this->logWarning('Klant heeft geen geldig emailadres voor portaal', [
                    'customer_id' => $customerId,
                    'invoice_id' => $invoiceId,
                ]);
                return ['success' => false, 'message' => 'Klant heeft geen geldig emailadres'];
            }

            // Anti-spam: check of er al een email is verstuurd voor deze offerte
            $existingEmail = Database::fetchOne(
                'SELECT id FROM quote_portal_emails WHERE invoice_id = ?',
                [$invoiceId]
            );

            if ($existingEmail) {
                return ['success' => true, 'message' => 'Portaal email was al verstuurd voor deze offerte', 'email_sent' => false];
            }

            // Check/maak portaalaccount
            $accountResult = $this->ensurePortalAccount($customerId, $customerEmail);

            // Maak offerte zichtbaar in portaal
            Database::execute(
                'UPDATE invoices SET portal_visible = 1 WHERE id = ?',
                [$invoiceId]
            );

            // Verstuur email
            $emailResult = $this->sendQuoteEmail($invoice, $customer, $accountResult, $triggeredByUserId);

            // Log de email verzending
            if ($emailResult['success']) {
                Database::execute(
                    'INSERT INTO quote_portal_emails (invoice_id, customer_id, portal_account_id, email_to, email_type, sent_by_user_id) VALUES (?, ?, ?, ?, ?, ?)',
                    [
                        $invoiceId,
                        $customerId,
                        $accountResult['portal_account_id'],
                        $customerEmail,
                        $accountResult['is_new'] ? 'new_account' : 'existing_account',
                        $triggeredByUserId,
                    ]
                );
            }

            return [
                'success' => $emailResult['success'],
                'message' => $emailResult['success']
                    ? 'Offerte portaal email verstuurd naar ' . $customerEmail
                    : 'Portaalaccount aangemaakt maar email verzending mislukt: ' . ($emailResult['error'] ?? 'onbekend'),
                'account_created' => $accountResult['is_new'],
                'email_sent' => $emailResult['success'],
                'portal_email' => $customerEmail,
            ];
        } catch (\Exception $e) {
            $this->logError('QuotePortalService fout', [
                'invoice_id' => $invoiceId,
                'error' => $e->getMessage(),
            ]);
            return ['success' => false, 'message' => 'Interne fout bij portaal verwerking'];
        }
    }

    /**
     * Zorg ervoor dat de klant een actief portaalaccount heeft.
     */
    private function ensurePortalAccount(int $customerId, string $email): array
    {
        $existing = Database::fetchOne(
            'SELECT id, email, is_active FROM customer_portal_accounts WHERE customer_id = ?',
            [$customerId]
        );

        if ($existing && $existing['is_active']) {
            return [
                'portal_account_id' => (int)$existing['id'],
                'is_new' => false,
                'email' => $existing['email'],
            ];
        }

        $tempPassword = $this->generateSecurePassword();
        $passwordHash = $this->auth->hashPassword($tempPassword);

        if ($existing) {
            Database::execute(
                'UPDATE customer_portal_accounts 
                 SET email = ?, password_hash = ?, is_active = 1, 
                     must_change_password = 1, auto_generated = 1,
                     invite_token = NULL, invite_expires = NULL
                 WHERE id = ?',
                [$email, $passwordHash, $existing['id']]
            );
            $accountId = (int)$existing['id'];
        } else {
            Database::execute(
                'INSERT INTO customer_portal_accounts 
                 (customer_id, email, password_hash, is_active, must_change_password, auto_generated) 
                 VALUES (?, ?, ?, 1, 1, 1)',
                [$customerId, $email, $passwordHash]
            );
            $accountId = (int)Database::lastInsertId();
        }

        $this->logPortalAction($accountId, $customerId, 'auto_account_created');

        return [
            'portal_account_id' => $accountId,
            'is_new' => true,
            'temp_password' => $tempPassword,
            'email' => $email,
        ];
    }

    /**
     * Verstuur de offerte-notificatie email naar de klant.
     */
    private function sendQuoteEmail(array $invoice, array $customer, array $accountResult, ?int $triggeredByUserId): array
    {
        $bedrijf = Database::fetchOne("SELECT * FROM company_settings WHERE id = 1");
        $bedrijfNaam = $bedrijf['company_name'] ?? 'GaragePro Demo';

        $klantNaam = $customer['company_name']
            ?: trim(($customer['first_name'] ?? '') . ' ' . ($customer['name'] ?? ''));

        $invoiceNumber = $invoice['invoice_number'] ?? '';
        $totalAmount = number_format((float)($invoice['total_amount'] ?? 0), 2, ',', '.');

        $subject = "Nieuwe offerte {$invoiceNumber} — {$bedrijfNaam}";

        if ($accountResult['is_new']) {
            $plainBody = $this->buildNewAccountPlainEmail(
                $klantNaam,
                $invoiceNumber,
                $totalAmount,
                $accountResult['email'],
                $accountResult['temp_password'],
                $bedrijfNaam
            );
            $htmlBody = $this->buildNewAccountHtmlEmail(
                $klantNaam,
                $invoiceNumber,
                $totalAmount,
                $accountResult['email'],
                $accountResult['temp_password'],
                $bedrijfNaam,
                $bedrijf
            );
        } else {
            $plainBody = $this->buildExistingAccountPlainEmail(
                $klantNaam,
                $invoiceNumber,
                $totalAmount,
                $bedrijfNaam
            );
            $htmlBody = $this->buildExistingAccountHtmlEmail(
                $klantNaam,
                $invoiceNumber,
                $totalAmount,
                $bedrijfNaam,
                $bedrijf
            );
        }

        return $this->gmail->sendEmail(
            self::GMAIL_SENDER_USER_ID,
            $accountResult['email'],
            $subject,
            $plainBody,
            $htmlBody
        );
    }

    /**
     * Genereer een cryptografisch veilig tijdelijk wachtwoord.
     */
    private function generateSecurePassword(): string
    {
        $uppercase = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        $lowercase = 'abcdefghjkmnpqrstuvwxyz';
        $digits = '23456789';
        $special = '!@#$%&*';

        $password = '';
        $password .= $uppercase[random_int(0, strlen($uppercase) - 1)];
        $password .= $lowercase[random_int(0, strlen($lowercase) - 1)];
        $password .= $digits[random_int(0, strlen($digits) - 1)];
        $password .= $special[random_int(0, strlen($special) - 1)];

        $allChars = $uppercase . $lowercase . $digits . $special;
        for ($i = 4; $i < self::PASSWORD_LENGTH; $i++) {
            $password .= $allChars[random_int(0, strlen($allChars) - 1)];
        }

        $chars = str_split($password);
        for ($i = count($chars) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
        }

        return implode('', $chars);
    }

    private function logPortalAction(int $portalAccountId, int $customerId, string $action): void
    {
        try {
            Database::execute(
                'INSERT INTO customer_portal_log (portal_account_id, customer_id, action, ip_address, user_agent) VALUES (?, ?, ?, ?, ?)',
                [$portalAccountId, $customerId, $action, $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1', 'QuotePortalService']
            );
        } catch (\Exception $e) {
            $this->logWarning('Kon portaalactie niet loggen', ['error' => $e->getMessage()]);
        }
    }

    // ═══════════════════════════════════════════════════════════════════
    // EMAIL TEMPLATES
    // ═══════════════════════════════════════════════════════════════════

    private function buildNewAccountPlainEmail(string $klantNaam, string $invoiceNumber, string $totalAmount, string $email, string $tempPassword, string $bedrijfNaam): string
    {
        $portalUrl = $this->portalUrl();
        return "Geachte {$klantNaam},\n\n"
            . "Er staat een nieuwe offerte voor u klaar in ons klantenportaal.\n\n"
            . "OFFERTE DETAILS\n"
            . "Offertenummer: {$invoiceNumber}\n"
            . "Totaalbedrag:  EUR {$totalAmount}\n\n"
            . "KLANTENPORTAAL TOEGANG\n"
            . "Om uw offerte te bekijken en digitaal te ondertekenen, kunt u inloggen op ons klantenportaal:\n\n"
            . "Portaal:    {$portalUrl}\n"
            . "E-mail:     {$email}\n"
            . "Wachtwoord: {$tempPassword}\n\n"
            . "BELANGRIJK: Wijzig uw wachtwoord na de eerste inlog voor uw veiligheid.\n\n"
            . "Via het klantenportaal kunt u:\n"
            . "- Uw offertes bekijken en digitaal ondertekenen\n"
            . "- Uw facturen en betalingsstatus inzien\n"
            . "- Uw gegevens beheren\n\n"
            . "Heeft u vragen over de offerte? Neem gerust contact met ons op.\n\n"
            . "Met vriendelijke groeten,\n{$bedrijfNaam}";
    }

    private function buildNewAccountHtmlEmail(string $klantNaam, string $invoiceNumber, string $totalAmount, string $email, string $tempPassword, string $bedrijfNaam, ?array $bedrijf): string
    {
        $portalUrl = $this->portalUrl();
        $adres = trim(($bedrijf['address'] ?? '') . ', ' . ($bedrijf['postal_code'] ?? '') . ' ' . ($bedrijf['city'] ?? ''), ', ');
        $tel = htmlspecialchars($bedrijf['phone'] ?? '', ENT_QUOTES, 'UTF-8');
        $mail = htmlspecialchars($bedrijf['email'] ?? '', ENT_QUOTES, 'UTF-8');
        $kn = htmlspecialchars($klantNaam, ENT_QUOTES, 'UTF-8');
        $in = htmlspecialchars($invoiceNumber, ENT_QUOTES, 'UTF-8');
        $em = htmlspecialchars($email, ENT_QUOTES, 'UTF-8');
        $tp = htmlspecialchars($tempPassword, ENT_QUOTES, 'UTF-8');
        $bn = htmlspecialchars($bedrijfNaam, ENT_QUOTES, 'UTF-8');
        $ad = htmlspecialchars($adres, ENT_QUOTES, 'UTF-8');

        return '<!DOCTYPE html><html lang="nl"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0"></head>'
            . '<body style="margin:0;padding:0;background:#F1F5F9;font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,sans-serif;">'
            . '<table width="100%" cellpadding="0" cellspacing="0" style="background:#F1F5F9;padding:20px;"><tr><td align="center">'
            . '<table width="600" cellpadding="0" cellspacing="0" style="background:white;border-radius:12px;overflow:hidden;box-shadow:0 2px 8px rgba(0,0,0,0.08);">'
            . '<tr><td style="background:#1E40AF;padding:30px 40px;text-align:center;">'
            . '<h1 style="margin:0;color:white;font-size:22px;">' . $bn . '</h1>'
            . '<p style="margin:8px 0 0;color:#93C5FD;font-size:14px;">Klantenportaal</p></td></tr>'
            . '<tr><td style="padding:32px 40px;">'
            . '<h2 style="margin:0 0 16px;color:#1E293B;font-size:20px;">Nieuwe offerte beschikbaar</h2>'
            . '<p style="font-size:15px;color:#334155;line-height:1.6;">Geachte ' . $kn . ',</p>'
            . '<p style="font-size:15px;color:#334155;line-height:1.6;">Er staat een nieuwe offerte voor u klaar in ons klantenportaal. Via het portaal kunt u de offerte bekijken en digitaal ondertekenen.</p>'
            . '<div style="background:#F0F9FF;border:1px solid #BAE6FD;border-radius:8px;padding:16px 20px;margin:20px 0;">'
            . '<table width="100%" cellpadding="0" cellspacing="0">'
            . '<tr><td style="font-size:14px;color:#64748B;padding:4px 0;">Offertenummer:</td><td style="font-size:14px;color:#1E293B;font-weight:600;text-align:right;padding:4px 0;">' . $in . '</td></tr>'
            . '<tr><td style="font-size:14px;color:#64748B;padding:4px 0;">Totaalbedrag:</td><td style="font-size:14px;color:#1E293B;font-weight:600;text-align:right;padding:4px 0;">&euro;' . $totalAmount . '</td></tr>'
            . '</table></div>'
            . '<div style="background:#F0FDF4;border:1px solid #86EFAC;border-radius:8px;padding:16px 20px;margin:20px 0;">'
            . '<h3 style="margin:0 0 12px;color:#166534;font-size:16px;">Uw inloggegevens</h3>'
            . '<table width="100%" cellpadding="0" cellspacing="0">'
            . '<tr><td style="font-size:14px;color:#64748B;padding:4px 0;width:100px;">E-mail:</td><td style="font-size:14px;color:#1E293B;font-weight:600;padding:4px 0;">' . $em . '</td></tr>'
            . '<tr><td style="font-size:14px;color:#64748B;padding:4px 0;">Wachtwoord:</td><td style="font-size:14px;padding:4px 0;"><code style="background:#E2E8F0;padding:4px 10px;border-radius:4px;font-size:15px;font-family:monospace;color:#1E293B;letter-spacing:1px;">' . $tp . '</code></td></tr>'
            . '</table></div>'
            . '<div style="text-align:center;margin:28px 0;">'
            . '<a href="' . $portalUrl . '" style="display:inline-block;background:#2563EB;color:white;padding:14px 32px;border-radius:8px;text-decoration:none;font-size:16px;font-weight:600;">Ga naar het klantenportaal</a></div>'
            . '<div style="background:#FEF3C7;border:1px solid #F59E0B;border-radius:8px;padding:12px 16px;margin:20px 0;">'
            . '<p style="margin:0;font-size:13px;color:#92400E;"><strong>&#x1f512; Beveiligingstip:</strong> Wijzig uw wachtwoord na de eerste inlog. Deel uw inloggegevens niet met derden.</p></div>'
            . '<p style="font-size:14px;color:#64748B;line-height:1.6;margin-top:20px;">Via het klantenportaal kunt u:</p>'
            . '<ul style="font-size:14px;color:#64748B;line-height:1.8;padding-left:20px;">'
            . '<li>Uw offertes bekijken en digitaal ondertekenen</li>'
            . '<li>Uw facturen en betalingsstatus inzien</li>'
            . '<li>Uw gegevens beheren</li></ul></td></tr>'
            . '<tr><td style="background:#F8FAFC;padding:20px 40px;border-top:1px solid #E2E8F0;text-align:center;">'
            . '<p style="margin:0 0 4px;font-size:13px;color:#64748B;">' . $bn . '</p>'
            . '<p style="margin:0 0 4px;font-size:12px;color:#94A3B8;">' . $ad . ' | Tel: ' . $tel . '</p>'
            . '<p style="margin:0;font-size:12px;color:#94A3B8;">' . $mail . '</p></td></tr>'
            . '</table></td></tr></table></body></html>';
    }

    private function buildExistingAccountPlainEmail(string $klantNaam, string $invoiceNumber, string $totalAmount, string $bedrijfNaam): string
    {
        $portalUrl = $this->portalUrl();
        return "Geachte {$klantNaam},\n\n"
            . "Er staat een nieuwe offerte voor u klaar in ons klantenportaal.\n\n"
            . "OFFERTE DETAILS\n"
            . "Offertenummer: {$invoiceNumber}\n"
            . "Totaalbedrag:  EUR {$totalAmount}\n\n"
            . "U kunt de offerte bekijken en digitaal ondertekenen via ons klantenportaal:\n"
            . "{$portalUrl}\n\n"
            . "Log in met uw bekende inloggegevens. Wachtwoord vergeten?\n"
            . "Gebruik de \"Wachtwoord vergeten\" functie op de inlogpagina.\n\n"
            . "Met vriendelijke groeten,\n{$bedrijfNaam}";
    }

    private function buildExistingAccountHtmlEmail(string $klantNaam, string $invoiceNumber, string $totalAmount, string $bedrijfNaam, ?array $bedrijf): string
    {
        $portalUrl = $this->portalUrl();
        $adres = trim(($bedrijf['address'] ?? '') . ', ' . ($bedrijf['postal_code'] ?? '') . ' ' . ($bedrijf['city'] ?? ''), ', ');
        $tel = htmlspecialchars($bedrijf['phone'] ?? '', ENT_QUOTES, 'UTF-8');
        $mail = htmlspecialchars($bedrijf['email'] ?? '', ENT_QUOTES, 'UTF-8');
        $kn = htmlspecialchars($klantNaam, ENT_QUOTES, 'UTF-8');
        $in = htmlspecialchars($invoiceNumber, ENT_QUOTES, 'UTF-8');
        $bn = htmlspecialchars($bedrijfNaam, ENT_QUOTES, 'UTF-8');
        $ad = htmlspecialchars($adres, ENT_QUOTES, 'UTF-8');

        return '<!DOCTYPE html><html lang="nl"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0"></head>'
            . '<body style="margin:0;padding:0;background:#F1F5F9;font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,sans-serif;">'
            . '<table width="100%" cellpadding="0" cellspacing="0" style="background:#F1F5F9;padding:20px;"><tr><td align="center">'
            . '<table width="600" cellpadding="0" cellspacing="0" style="background:white;border-radius:12px;overflow:hidden;box-shadow:0 2px 8px rgba(0,0,0,0.08);">'
            . '<tr><td style="background:#1E40AF;padding:30px 40px;text-align:center;">'
            . '<h1 style="margin:0;color:white;font-size:22px;">' . $bn . '</h1>'
            . '<p style="margin:8px 0 0;color:#93C5FD;font-size:14px;">Klantenportaal</p></td></tr>'
            . '<tr><td style="padding:32px 40px;">'
            . '<h2 style="margin:0 0 16px;color:#1E293B;font-size:20px;">Nieuwe offerte beschikbaar</h2>'
            . '<p style="font-size:15px;color:#334155;line-height:1.6;">Geachte ' . $kn . ',</p>'
            . '<p style="font-size:15px;color:#334155;line-height:1.6;">Er staat een nieuwe offerte voor u klaar in ons klantenportaal. Via het portaal kunt u de offerte bekijken en digitaal ondertekenen.</p>'
            . '<div style="background:#F0F9FF;border:1px solid #BAE6FD;border-radius:8px;padding:16px 20px;margin:20px 0;">'
            . '<table width="100%" cellpadding="0" cellspacing="0">'
            . '<tr><td style="font-size:14px;color:#64748B;padding:4px 0;">Offertenummer:</td><td style="font-size:14px;color:#1E293B;font-weight:600;text-align:right;padding:4px 0;">' . $in . '</td></tr>'
            . '<tr><td style="font-size:14px;color:#64748B;padding:4px 0;">Totaalbedrag:</td><td style="font-size:14px;color:#1E293B;font-weight:600;text-align:right;padding:4px 0;">&euro;' . $totalAmount . '</td></tr>'
            . '</table></div>'
            . '<div style="text-align:center;margin:28px 0;">'
            . '<a href="' . $portalUrl . '" style="display:inline-block;background:#2563EB;color:white;padding:14px 32px;border-radius:8px;text-decoration:none;font-size:16px;font-weight:600;">Bekijk offerte in portaal</a></div>'
            . '<p style="font-size:14px;color:#64748B;line-height:1.6;">Log in met uw bekende inloggegevens. Wachtwoord vergeten? Gebruik de "Wachtwoord vergeten" functie op de inlogpagina.</p>'
            . '</td></tr>'
            . '<tr><td style="background:#F8FAFC;padding:20px 40px;border-top:1px solid #E2E8F0;text-align:center;">'
            . '<p style="margin:0 0 4px;font-size:13px;color:#64748B;">' . $bn . '</p>'
            . '<p style="margin:0 0 4px;font-size:12px;color:#94A3B8;">' . $ad . ' | Tel: ' . $tel . '</p>'
            . '<p style="margin:0;font-size:12px;color:#94A3B8;">' . $mail . '</p></td></tr>'
            . '</table></td></tr></table></body></html>';
    }
}
