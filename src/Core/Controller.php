<?php

declare(strict_types=1);

namespace GaragePro\Core;

use GaragePro\Config\Config;
use GaragePro\Config\Permissions;

/**
 * Base Controller - Abstract class for all controllers
 */
abstract class Controller
{
    protected Request $request;
    protected Response $response;
    protected Logger $logger;

    public function __construct(?Request $request = null)
    {
        $this->request = $request ?? new Request();
        $this->response = new Response();
        $this->logger = new Logger();
    }

    /**
     * Get request object
     */
    protected function getRequest(): Request
    {
        return $this->request;
    }

    /**
     * Get response object
     */
    protected function getResponse(): Response
    {
        return $this->response;
    }

    /**
     * Get logger object
     */
    protected function getLogger(): Logger
    {
        return $this->logger;
    }

    /**
     * Send successful response
     */
    protected function success(mixed $data = null, int $statusCode = 200): Response
    {
        return $this->response->success($data, $statusCode);
    }

    /**
     * Send not found response
     */
    protected function notFound(string $message = 'Niet gevonden'): Response
    {
        return $this->response->notFound($message);
    }

    /**
     * Send unauthorized response
     */
    protected function unauthorized(string $message = 'Niet ingelogd of sessie verlopen'): Response
    {
        return $this->response->unauthorized($message);
    }

    /**
     * Send forbidden response
     */
    protected function forbidden(string $message = 'Geen toegang tot deze actie'): Response
    {
        return $this->response->forbidden($message);
    }

    /**
     * Send error response
     */
    protected function error(string $message, string $code = 'ERROR', array $details = [], int $statusCode = 400): Response
    {
        return $this->response->error($message, $code, $details, $statusCode);
    }

    /**
     * Send validation error
     */
    protected function validationError(array $errors): Response
    {
        return $this->response->validationError($errors);
    }

    /**
     * Velden in $data die niet in $allowedFields staan.
     *
     * @param array<string, mixed> $data
     * @param string[] $allowedFields
     * @return string[]
     */
    public static function unknownFields(array $data, array $allowedFields): array
    {
        return array_values(array_diff(array_keys($data), $allowedFields));
    }

    /**
     * Strikte payload-controle: onbekende velden geven 422 i.p.v. stil
     * gedropt te worden. Zo valt een typefout in een veldnaam (of een
     * frontend-veld dat de backend niet kent) meteen op, in plaats van
     * data die schijnbaar opgeslagen wordt maar verdwijnt.
     *
     * @param array<string, mixed> $data
     * @param string[] $allowedFields
     */
    protected function unknownFieldsError(array $data, array $allowedFields): ?Response
    {
        $unknown = self::unknownFields($data, $allowedFields);
        if ($unknown === []) {
            return null;
        }
        return $this->error(
            'Onbekende velden: ' . implode(', ', $unknown),
            'VALIDATION_ERROR',
            array_fill_keys($unknown, 'Onbekend veld'),
            422
        );
    }

    /**
     * Require authentication.
     *
     * Haalt de auth-context op die door AuthMiddleware is gezet.
     * Fall-back: verificeer JWT opnieuw (voor legacy/edge-cases).
     */
    protected function requireAuth(): array
    {
        $ctx = $this->request->getAuthContext();
        if (!empty($ctx)) {
            return $ctx;
        }

        // Fall-back: middleware niet doorlopen (CLI/tests)
        $auth = new Auth();
        $token = $this->request->getAuthToken();

        if (!$token) {
            throw new \GaragePro\Exceptions\AuthenticationException('Niet ingelogd of sessie verlopen');
        }

        $payload = $auth->verifyToken($token);
        if (!$payload || !empty($payload['portal'])) {
            throw new \GaragePro\Exceptions\AuthenticationException('Niet ingelogd of sessie verlopen');
        }

        // Zelfde DB-check als AuthMiddleware: publieke prefixen
        // (automation/jobs/reminders) mogen gedeactiveerde users of een
        // verouderde rol uit het token niet blijven accepteren.
        $user = Database::fetchOne(
            'SELECT id, email, role, is_active FROM users WHERE id = ? LIMIT 1',
            [(int) ($payload['user_id'] ?? 0)]
        );
        if (!$user || !$user['is_active']) {
            throw new \GaragePro\Exceptions\AuthenticationException('Niet ingelogd of sessie verlopen');
        }

        return [
            'user_id' => (int) $user['id'],
            'role' => $user['role'],
            'email' => $user['email'],
            'name' => $payload['name'] ?? null,
        ];
    }

    /**
     * Require specific role (legacy — prefer requirePermission())
     */
    /** Huidige rol uit de auth-context ('' als onbekend). */
    protected function currentRole(): string
    {
        $ctx = $this->request->getAuthContext();
        return is_string($ctx['role'] ?? null) ? $ctx['role'] : '';
    }

    /**
     * Veld-allowlist per rol: verwijder gevoelige velden voor rollen
     * die ze niet mogen zien. Admin ziet alles.
     *
     * @param array<string, mixed> $row
     * @param array<string, string[]> $sensitive veld => toegestane rollen (naast admin)
     * @return array<string, mixed>
     */
    protected function filterFieldsForRole(array $row, array $sensitive): array
    {
        $role = $this->currentRole();
        if ($role === 'admin' || $sensitive === []) {
            return $row;
        }
        foreach ($sensitive as $field => $roles) {
            if (!in_array($role, $roles, true)) {
                unset($row[$field]);
            }
        }
        return $row;
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @param array<string, string[]> $sensitive
     * @return array<int, array<string, mixed>>
     */
    protected function filterRowsForRole(array $rows, array $sensitive): array
    {
        return array_map(
            fn(array $row): array => $this->filterFieldsForRole($row, $sensitive),
            $rows
        );
    }

    /**
     * Step-up re-auth: het huidige wachtwoord van de ingelogde
     * gebruiker moet kloppen. Voor acties waar een gestolen
     * access-token alleen niet genoeg mag zijn (2FA-wijzigingen,
     * backup-export/restore, wachtwoordwijziging).
     */
    protected function verifyCurrentPassword(int $userId, mixed $password): bool
    {
        if (!is_string($password) || $password === '') {
            return false;
        }
        $user = Database::fetchOne(
            'SELECT password_hash FROM users WHERE id = ? LIMIT 1',
            [$userId]
        );
        return $user !== null
            && (new Auth())->verifyPassword($password, (string) $user['password_hash']);
    }

    /** Standaard 401-response bij mislukte step-up re-auth. */
    protected function reauthRequired(): Response
    {
        return $this->error(
            'Huidig wachtwoord is verplicht en moet kloppen',
            'REAUTH_REQUIRED',
            [],
            401
        );
    }

    /** 429 met Retry-After, gedeeld door rate-limited acties. */
    protected function rateLimited(int $retryAfter): Response
    {
        return $this->error(
            'Te veel pogingen. Probeer later opnieuw.',
            'RATE_LIMITED',
            ['retry_after' => $retryAfter],
            429
        )->setHeader('Retry-After', (string) $retryAfter);
    }

    protected function requireRole(string $role): array
    {
        $payload = $this->requireAuth();

        if (($payload['role'] ?? null) !== $role) {
            throw new \GaragePro\Exceptions\AuthorizationException('Geen toegang tot deze actie');
        }

        return $payload;
    }

    /**
     * Require one of the given roles.
     */
    protected function requireRoles(array $roles): array
    {
        $payload = $this->requireAuth();
        $userRole = $payload['role'] ?? null;

        if (!in_array($userRole, $roles, true)) {
            throw new \GaragePro\Exceptions\AuthorizationException(
                'Geen toegang tot deze actie'
            );
        }

        return $payload;
    }

    /**
     * Require permission via the RBAC matrix.
     *
     * @param string $resource  bijv. 'invoice', 'supplier', 'sepay'
     * @param string $action    bijv. 'index', 'store', 'destroy', 'credentials'
     */
    protected function requirePermission(string $resource, string $action): array
    {
        $payload = $this->requireAuth();
        $userRole = $payload['role'] ?? '';

        if (!Permissions::check($resource, $action, $userRole)) {
            $this->logger->warning("RBAC denied: {$userRole} → {$resource}.{$action}", [
                'user_id' => $payload['user_id'] ?? null,
            ]);
            throw new \GaragePro\Exceptions\AuthorizationException(
                'Geen toegang tot deze actie'
            );
        }

        return $payload;
    }

    /**
     * Get paginated parameters
     */
    protected function getPaginationParams(): array
    {
        $page = (int)($this->request->getQuery('page', 1));
        $perPage = (int)($this->request->getQuery('per_page', 50));

        $config = Config::getInstance();
        $maxPerPage = $config->get('pagination.max_per_page', 100);

        // Bovengrens op page: een absurde page-waarde liet de offset
        // overlopen naar float en gaf een SQL-fout (500) i.p.v. een
        // lege pagina.
        $page = min(max(1, $page), 1000000);
        $perPage = min(max(1, $perPage), $maxPerPage);

        return [
            'page' => $page,
            'per_page' => $perPage,
            'offset' => ($page - 1) * $perPage,
        ];
    }

    /**
     * Get search parameters
     */
    protected function getSearchParams(): array
    {
        return [
            'q' => $this->request->getQuery('q'),
            'sort' => $this->request->getQuery('sort'),
            'order' => $this->request->getQuery('order', 'asc'),
        ];
    }

    /**
     * Handle unexpected/internal exceptions safely.
     *
     * Logs the real error details (message, class, file, line) and returns
     * a generic error response so that no database internals, stack traces,
     * or implementation details leak to API consumers.
     */
    /**
     * Cron-key (X-Cron-Key, hash_equals) OF admin-JWT.
     * Mislukte cron-key-pogingen worden per IP gerate-limit (10/5min);
     * geldige cron-calls (o.a. healthcheck) tellen niet mee.
     */
    protected function verifyCronOrAdmin(): bool
    {
        $cronKey = $_SERVER['HTTP_X_CRON_KEY'] ?? '';
        $expectedKey = (string) Config::getInstance()->get('security.cron_secret', '');
        if (is_string($cronKey) && $cronKey !== '') {
            if ($expectedKey !== '' && hash_equals($expectedKey, $cronKey)) {
                return true;
            }
            $ip = \GaragePro\Utils\SecurityHelper::getClientIp();
            [$allowed] = \GaragePro\Utils\RateLimiter::check("cron-fail:{$ip}", 10, 300, failClosed: true);
            if (!$allowed) {
                $this->logger->warning('Cron-key rate limit bereikt', ['ip' => $ip]);
                return false;
            }
            // Foute key: val niet terug op JWT, anders omzeilt een
            // gecompromitteerde staff-token de cron-rate-limit.
            return false;
        }
        try {
            $payload = $this->requireRole('admin');
            return !empty($payload['user_id']);
        } catch (\Exception) {
            return false;
        }
    }

    protected function handleInternalError(string $context, \Throwable $e): Response
    {
        if (
            $e instanceof \GaragePro\Exceptions\AuthorizationException
            || $e instanceof \GaragePro\Exceptions\AuthenticationException
        ) {
            throw $e;
        }
        if ($e instanceof \TypeError) {
            // Type-confusie in client-payload (bv. array waar string hoort)
            // is een clientfout, geen 500.
            $this->logger->warning($context . ': ongeldig type in payload', [
                'error' => $e->getMessage(),
            ]);
            return $this->error('Ongeldige invoer: verkeerd type', 'VALIDATION_ERROR', [], 422);
        }
        $this->logger->error($context, [
            'error' => $e->getMessage(),
            'class' => get_class($e),
            'file'  => $e->getFile(),
            'line'  => $e->getLine(),
        ]);
        return $this->error('Interne fout', 'INTERNAL_ERROR', [], 500);
    }
}
