<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Controller;
use GaragePro\Core\Response;
use GaragePro\Core\Auth;
use GaragePro\Core\Database;
use GaragePro\Core\Request;
use GaragePro\Services\GmailService;

class CustomerPortalAuthController extends Controller
{
    private Auth $auth;

    public function __construct(?Request $request = null)
    {
        parent::__construct($request);
        $this->auth = new Auth();
    }

    public function login(): Response
    {
        try {
            $ip = \GaragePro\Utils\SecurityHelper::getClientIp();
            $data = $this->getRequest()->getJson();
            if ($unknownError = $this->unknownFieldsError($data, ['email', 'password'])) {
                return $unknownError;
            }
            if (!is_string($data['email'] ?? null) || !is_string($data['password'] ?? null)) {
                return $this->error('Email en wachtwoord zijn verplicht', 'VALIDATION_ERROR', [], 422);
            }
            $email = trim($data['email']);
            $password = $data['password'];

            if (!$email || !$password) {
                return $this->error('Email en wachtwoord zijn verplicht', 'VALIDATION_ERROR', [], 422);
            }

            // Zelfde throttle als staff-login (GP-065): paar-
            // (IP+e-mail), IP- en e-mailteller vóór de lookup,
            // progressieve vertraging, alleen paar-reset na succes.
            $ip = \GaragePro\Utils\SecurityHelper::getClientIp();
            $keys = \GaragePro\Utils\LoginThrottle::keys('portal_login', $ip, $email);
            $window = \GaragePro\Utils\LoginThrottle::WINDOW_SECONDS;
            [$pairOk, $pairRemaining, $pairRetry] = \GaragePro\Utils\RateLimiter::check(
                $keys['pair'],
                \GaragePro\Utils\LoginThrottle::PAIR_MAX,
                $window,
                failClosed: true
            );
            [$ipOk, , $ipRetry] = \GaragePro\Utils\RateLimiter::check(
                $keys['ip'],
                \GaragePro\Utils\LoginThrottle::IP_MAX,
                $window,
                failClosed: true
            );
            [$emailOk, $emailRemaining, $emailRetry] = \GaragePro\Utils\RateLimiter::check(
                $keys['email'],
                \GaragePro\Utils\LoginThrottle::EMAIL_MAX,
                $window,
                failClosed: true
            );
            if (!$pairOk || !$ipOk || !$emailOk) {
                $retryAfter = max($pairRetry, $ipRetry, $emailRetry);
                return $this->error(
                    'Te veel inlogpogingen. Probeer later opnieuw.',
                    'RATE_LIMITED',
                    ['retry_after' => $retryAfter],
                    429
                )->setHeader('Retry-After', (string) $retryAfter);
            }
            \GaragePro\Utils\LoginThrottle::sleep(
                \GaragePro\Utils\LoginThrottle::delaySeconds(
                    \GaragePro\Utils\LoginThrottle::attempts(
                        \GaragePro\Utils\LoginThrottle::PAIR_MAX,
                        $pairRemaining
                    ),
                    \GaragePro\Utils\LoginThrottle::attempts(
                        \GaragePro\Utils\LoginThrottle::EMAIL_MAX,
                        $emailRemaining
                    )
                )
            );

            $account = Database::fetchOne(
                'SELECT cpa.*, c.name as customer_name, c.first_name, c.company_name
                 FROM customer_portal_accounts cpa
                 JOIN customers c ON c.id = cpa.customer_id
                 WHERE cpa.email = ? AND cpa.is_active = 1
                 LIMIT 1',
                [$email]
            );

            // Dummy-hash verify bij onbekend account: uniforme timing
            $hash = $account['password_hash']
                ?? '$2y$12$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';
            $passwordOk = $this->auth->verifyPassword($password, (string) $hash);
            if (!$account || !$passwordOk) {
                return $this->error('Ongeldige inloggegevens', 'AUTH_ERROR', [], 401);
            }
            // Alleen de paar-teller resetten (GP-065, zie
            // LoginThrottle): IP/e-mail niet volledig resetten.
            \GaragePro\Utils\RateLimiter::reset($keys['pair']);

            Database::execute(
                'UPDATE customer_portal_accounts SET last_login = NOW(), login_count = login_count + 1 WHERE id = ?',
                [$account['id']]
            );

            $payload = [
                'portal'            => true,
                'portal_account_id' => (int)$account['id'],
                'customer_id'       => (int)$account['customer_id'],
                'email'             => $account['email'],
                'tv'                => (int) ($account['token_version'] ?? 0),
            ];

            $token = $this->auth->generateToken($payload, 7200);

            $this->logPortalAction((int)$account['id'], (int)$account['customer_id'], 'login');

            $displayName = $account['company_name'] ?: trim(($account['first_name'] ?? '') . ' ' . $account['customer_name']);

            return $this->success([
                'token' => $token,
                'customer' => [
                    'id'    => (int)$account['customer_id'],
                    'name'  => $displayName,
                    'email' => $account['email'],
                ],
            ]);
        } catch (\Exception $e) {
            $this->getLogger()->error('Portal login error', ['error' => $e->getMessage()]);
            return $this->error('Er is een fout opgetreden', 'INTERNAL_ERROR', [], 500);
        }
    }

    public function activate(): Response
    {
        try {
            $ip = \GaragePro\Utils\SecurityHelper::getClientIp();
            $data = $this->getRequest()->getJson();
            if ($unknownError = $this->unknownFieldsError($data, ['token', 'password'])) {
                return $unknownError;
            }
            if (!is_string($data['token'] ?? null) || !is_string($data['password'] ?? null)) {
                return $this->error('Token en wachtwoord zijn verplicht', 'VALIDATION_ERROR', [], 422);
            }
            $token = trim($data['token']);
            $password = $data['password'];

            if (!$token || !$password) {
                return $this->error('Token en wachtwoord zijn verplicht', 'VALIDATION_ERROR', [], 422);
            }

            $policyErrors = \GaragePro\Utils\PasswordPolicy::errors($password);
            if ($policyErrors !== []) {
                return $this->error($policyErrors[0], 'VALIDATION_ERROR', [], 422);
            }

            $ip = \GaragePro\Utils\SecurityHelper::getClientIp();
            if (!\GaragePro\Utils\SecurityHelper::checkRateLimit("portal_reset:{$ip}", 10, 600)) {
                return $this->error('Te veel pogingen. Probeer later opnieuw.', 'RATE_LIMITED', [], 429);
            }

            $ip = \GaragePro\Utils\SecurityHelper::getClientIp();
            if (!\GaragePro\Utils\SecurityHelper::checkRateLimit("portal_activate:{$ip}", 10, 600)) {
                return $this->error('Te veel pogingen. Probeer later opnieuw.', 'RATE_LIMITED', [], 429);
            }

            // Hash-only: de DB-waarde zelf is nooit een bruikbaar
            // token (geen legacy plaintext-fallback meer).
            $tokenHash = hash('sha256', $token);
            $account = Database::fetchOne(
                'SELECT * FROM customer_portal_accounts WHERE invite_token = ? AND invite_expires > NOW() LIMIT 1',
                [$tokenHash]
            );

            if (!$account) {
                return $this->error('Ongeldige of verlopen uitnodiging', 'INVALID_TOKEN', [], 422);
            }

            // Atomair consumeren: twee gelijktijdige activaties met
            // hetzelfde token geven één succes, geen dubbele set.
            $claim = Database::execute(
                'UPDATE customer_portal_accounts
                    SET password_hash = ?, invite_token = NULL, invite_expires = NULL,
                        is_active = 1, token_version = token_version + 1,
                        password_changed_at = NOW()
                  WHERE id = ? AND invite_token = ? AND invite_expires > NOW()',
                [$this->auth->hashPassword($password), $account['id'], $tokenHash]
            );
            if ($claim->rowCount() === 0) {
                return $this->error('Ongeldige of verlopen uitnodiging', 'INVALID_TOKEN', [], 422);
            }

            $this->logPortalAction((int)$account['id'], (int)$account['customer_id'], 'account_activated');

            return $this->success(['message' => 'Account geactiveerd. U kunt nu inloggen.']);
        } catch (\Exception $e) {
            $this->getLogger()->error('Portal activate error', ['error' => $e->getMessage()]);
            return $this->error('Er is een fout opgetreden', 'INTERNAL_ERROR', [], 500);
        }
    }

    public function forgotPassword(): Response
    {
        try {
            $data = $this->getRequest()->getJson();
            if ($unknownError = $this->unknownFieldsError($data, ['email'])) {
                return $unknownError;
            }
            $email = is_string($data['email'] ?? null) ? trim($data['email']) : '';

            if (!$email) {
                return $this->error('Email is verplicht', 'VALIDATION_ERROR', [], 422);
            }

            // Rate-limit per IP én per emailadres: alleen per IP liet
            // toe om met wisselende IP's reset-mails naar één slachtoffer
            // te blijven sturen (en telkens de vorige link te breken).
            // Response blijft in alle gevallen dezelfde generieke tekst.
            $ip = \GaragePro\Utils\SecurityHelper::getClientIp();
            if (!\GaragePro\Utils\SecurityHelper::checkRateLimit("portal_forgot:{$ip}", 3, 600)) {
                return $this->success(['message' => 'Als dit emailadres bekend is, ontvangt u een reset-link.']);
            }
            if (
                !\GaragePro\Utils\SecurityHelper::checkRateLimit(
                    'portal_forgot-email:' . strtolower($email),
                    3,
                    600
                )
            ) {
                return $this->success(['message' => 'Als dit emailadres bekend is, ontvangt u een reset-link.']);
            }

            $account = Database::fetchOne(
                'SELECT cpa.*, c.name as customer_name, c.first_name, c.company_name
                 FROM customer_portal_accounts cpa
                 JOIN customers c ON c.id = cpa.customer_id
                 WHERE cpa.email = ? AND cpa.is_active = 1
                 LIMIT 1',
                [$email]
            );

            if ($account) {
                $resetToken = bin2hex(random_bytes(32));
                Database::execute(
                    'UPDATE customer_portal_accounts SET reset_token = ?, reset_expires = DATE_ADD(NOW(), INTERVAL 1 HOUR) WHERE id = ?',
                    [hash('sha256', $resetToken), $account['id']]
                );

                // Build reset link
                $resetLink = rtrim($_ENV['APP_URL'] ?? 'http://127.0.0.1:8099', '/') . "/app/portaal/?reset={$resetToken}";

                // Klantweergavenaam
                $klantNaam = $account['company_name'] ?: trim(($account['first_name'] ?? '') . ' ' . ($account['customer_name'] ?? ''));

                // Bedrijfsgegevens
                $bedrijf = Database::fetchOne("SELECT * FROM company_settings WHERE id = 1");
                $bedrijfNaam = $bedrijf['company_name'] ?? 'GaragePro Demo';

                // Build email
                $subject = "Wachtwoord resetten — {$bedrijfNaam} Klantenportaal";

                $plainBody = "Geachte {$klantNaam},\n\n"
                    . "U heeft een nieuw wachtwoord aangevraagd voor het klantenportaal.\n\n"
                    . "Klik op de volgende link om uw wachtwoord opnieuw in te stellen:\n"
                    . "{$resetLink}\n\n"
                    . "Deze link is 1 uur geldig.\n\n"
                    . "Heeft u geen wachtwoord-reset aangevraagd? Dan kunt u deze e-mail veilig negeren.\n\n"
                    . "Met vriendelijke groeten,\n{$bedrijfNaam}";

                $htmlBody = $this->buildResetEmailHtml($klantNaam, $resetLink, $bedrijfNaam, $bedrijf);

                // Send via GmailService (user 2 = admin account)
                try {
                    $gmail = new GmailService();
                    $result = $gmail->sendEmail(2, $email, $subject, $plainBody, $htmlBody);
                    if ($result['success']) {
                        $this->getLogger()->info('Portal password reset email sent', ['email' => $email]);
                    } else {
                        $this->getLogger()->error('Portal reset email failed', ['email' => $email, 'error' => $result['error'] ?? 'unknown']);
                    }
                } catch (\Exception $mailEx) {
                    $this->getLogger()->error('Portal reset email exception', ['email' => $email, 'error' => $mailEx->getMessage()]);
                }
            }

            // Anti-enumeration: altijd zelfde response
            return $this->success(['message' => 'Als dit emailadres bekend is, ontvangt u een reset-link.']);
        } catch (\Exception $e) {
            $this->getLogger()->error('Portal forgot-password error', ['error' => $e->getMessage()]);
            return $this->error('Er is een fout opgetreden', 'INTERNAL_ERROR', [], 500);
        }
    }

    public function resetPassword(): Response
    {
        try {
            $ip = \GaragePro\Utils\SecurityHelper::getClientIp();
            $data = $this->getRequest()->getJson();
            if ($unknownError = $this->unknownFieldsError($data, ['token', 'password'])) {
                return $unknownError;
            }
            if (!is_string($data['token'] ?? null) || !is_string($data['password'] ?? null)) {
                return $this->error('Token en nieuw wachtwoord zijn verplicht', 'VALIDATION_ERROR', [], 422);
            }
            $token = trim($data['token']);
            $password = $data['password'];

            if (!$token || !$password) {
                return $this->error('Token en nieuw wachtwoord zijn verplicht', 'VALIDATION_ERROR', [], 422);
            }

            $policyErrors = \GaragePro\Utils\PasswordPolicy::errors($password);
            if ($policyErrors !== []) {
                return $this->error($policyErrors[0], 'VALIDATION_ERROR', [], 422);
            }

            if (!\GaragePro\Utils\SecurityHelper::checkRateLimit("portal_reset:{$ip}", 10, 600)) {
                return $this->error('Te veel pogingen. Probeer later opnieuw.', 'RATE_LIMITED', [], 429);
            }

            $tokenHash = hash('sha256', $token);
            $account = Database::fetchOne(
                'SELECT * FROM customer_portal_accounts WHERE reset_token = ? AND reset_expires > NOW() LIMIT 1',
                [$tokenHash]
            );

            if (!$account) {
                return $this->error('Ongeldige of verlopen reset-link. Vraag een nieuwe aan.', 'INVALID_TOKEN', [], 422);
            }

            // Atomair consumeren + token_version verhogen: bestaande
            // portaal-JWTs overleven een reset niet.
            $claim = Database::execute(
                'UPDATE customer_portal_accounts
                    SET password_hash = ?, reset_token = NULL, reset_expires = NULL,
                        token_version = token_version + 1, password_changed_at = NOW()
                  WHERE id = ? AND reset_token = ? AND reset_expires > NOW()',
                [$this->auth->hashPassword($password), $account['id'], $tokenHash]
            );
            if ($claim->rowCount() === 0) {
                return $this->error('Ongeldige of verlopen reset-link. Vraag een nieuwe aan.', 'INVALID_TOKEN', [], 422);
            }

            $this->logPortalAction((int)$account['id'], (int)$account['customer_id'], 'password_reset');

            return $this->success(['message' => 'Wachtwoord succesvol gewijzigd. U kunt nu inloggen.']);
        } catch (\Exception $e) {
            $this->getLogger()->error('Portal reset-password error', ['error' => $e->getMessage()]);
            return $this->error('Er is een fout opgetreden', 'INTERNAL_ERROR', [], 500);
        }
    }

    private function logPortalAction(int $portalAccountId, int $customerId, string $action): void
    {
        try {
            $ip = \GaragePro\Utils\SecurityHelper::getClientIp();
            Database::execute(
                'INSERT INTO customer_portal_log (portal_account_id, customer_id, action, ip_address, user_agent) VALUES (?, ?, ?, ?, ?)',
                [$portalAccountId, $customerId, $action, $ip, $_SERVER['HTTP_USER_AGENT'] ?? '']
            );
        } catch (\Exception $e) {
            $this->getLogger()->warning('Failed to log portal action', ['error' => $e->getMessage()]);
        }
    }

    /**
     * Professionele HTML email voor wachtwoord reset.
     */
    private function buildResetEmailHtml(string $klantNaam, string $resetLink, string $bedrijfNaam, ?array $bedrijf): string
    {
        $adres = ($bedrijf['address'] ?? '') . ', ' . ($bedrijf['postal_code'] ?? '') . ' ' . ($bedrijf['city'] ?? '');
        $tel = $bedrijf['phone'] ?? '';
        $mail = $bedrijf['email'] ?? '';

        return <<<HTML
<!DOCTYPE html>
<html lang="nl">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0"></head>
<body style="margin:0;padding:0;background:#F1F5F9;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;">
<table width="100%" cellpadding="0" cellspacing="0" style="background:#F1F5F9;padding:20px;">
<tr><td align="center">
<table width="600" cellpadding="0" cellspacing="0" style="background:white;border-radius:12px;overflow:hidden;box-shadow:0 2px 8px rgba(0,0,0,0.08);">
<!-- Header -->
<tr><td style="background:#1E40AF;padding:30px 40px;text-align:center;">
  <h1 style="margin:0;color:white;font-size:22px;">{$bedrijfNaam}</h1>
  <p style="margin:8px 0 0;color:#93C5FD;font-size:14px;">Klantenportaal</p>
</td></tr>
<!-- Content -->
<tr><td style="padding:32px 40px;">
  <h2 style="margin:0 0 16px;color:#1E293B;font-size:20px;">Wachtwoord resetten</h2>
  <p style="font-size:15px;color:#334155;line-height:1.6;">Geachte {$klantNaam},</p>
  <p style="font-size:15px;color:#334155;line-height:1.6;">U heeft een nieuw wachtwoord aangevraagd voor uw klantenportaal. Klik op de onderstaande knop om uw wachtwoord opnieuw in te stellen:</p>
  <div style="text-align:center;margin:28px 0;">
    <a href="{$resetLink}" style="display:inline-block;background:#2563EB;color:white;padding:14px 32px;border-radius:8px;text-decoration:none;font-size:16px;font-weight:600;">Wachtwoord resetten</a>
  </div>
  <p style="font-size:13px;color:#64748B;line-height:1.6;">Of kopieer deze link in uw browser:<br>
  <a href="{$resetLink}" style="color:#2563EB;word-break:break-all;font-size:12px;">{$resetLink}</a></p>
  <div style="background:#FEF3C7;border:1px solid #F59E0B;border-radius:8px;padding:12px 16px;margin:20px 0;">
    <p style="margin:0;font-size:13px;color:#92400E;"><strong>⏰ Let op:</strong> Deze link is slechts <strong>1 uur</strong> geldig.</p>
  </div>
  <p style="font-size:14px;color:#64748B;line-height:1.6;">Heeft u geen wachtwoord-reset aangevraagd? Dan kunt u deze e-mail veilig negeren. Uw wachtwoord blijft ongewijzigd.</p>
</td></tr>
<!-- Footer -->
<tr><td style="background:#F8FAFC;padding:20px 40px;border-top:1px solid #E2E8F0;text-align:center;">
  <p style="margin:0 0 4px;font-size:13px;color:#64748B;">{$bedrijfNaam}</p>
  <p style="margin:0 0 4px;font-size:12px;color:#94A3B8;">{$adres} | Tel: {$tel}</p>
  <p style="margin:0;font-size:12px;color:#94A3B8;">{$mail}</p>
</td></tr>
</table>
</td></tr>
</table>
</body>
</html>
HTML;
    }
}
