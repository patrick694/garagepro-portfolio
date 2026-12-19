<?php

declare(strict_types=1);

namespace GaragePro\Core;

/**
 * Router - Handles HTTP routing
 */
class Router
{
    private array $routes = [];
    private Logger $logger;

    /**
     * Routes die GEEN authenticatie vereisen (deny-by-default).
     * Alle andere routes vereisen een geldig JWT token.
     */
    private array $publicRoutes = [
        '/api/v1/auth/login',
        '/api/v1/auth/refresh',  // Beveiligd via refresh token (rotatie)
        '/api/v1/auth/logout',   // Idempotent, trekt refresh-family in
        '/api/v1/auth/2fa/verify', // Beveiligd via challenge-token + TOTP/recovery
        '/api/v1/public/',         // Anonieme betaalpagina + online boeken (rate-limited)
        '/api/v1/webhooks/',
        '/api/v1/google/callback',
        '/api/v1/notifications/process-reminders',  // Beveiligd via cron secret
        '/api/v1/portal/auth/',                     // Klantenportaal login/registratie
        '/api/v1/health/ping',                      // Liveness check (geen auth)
        '/api/v1/automation/',                       // Beveiligd via X-Cron-Key (verifyCronOrAuth)
        '/api/v1/jobs/',                             // Beveiligd via X-Cron-Key (JobWorkerController)
    ];

    /**
     * Routes die CustomerPortalMiddleware gebruiken i.p.v. AuthMiddleware.
     * JWT moet een portal=true claim bevatten.
     */
    private array $portalRoutes = [
        '/api/v1/portal/dashboard',
        '/api/v1/portal/invoices',
        '/api/v1/portal/quotes',
        '/api/v1/portal/profile',
        '/api/v1/portal/change-password',
    ];

    public function __construct()
    {
        $this->logger = new Logger();
    }

    /**
     * Register GET route
     */
    public function get(string $path, callable|string $handler): void
    {
        $this->addRoute('GET', $path, $handler);
    }

    /**
     * Register POST route
     */
    public function post(string $path, callable|string $handler): void
    {
        $this->addRoute('POST', $path, $handler);
    }

    /**
     * Register PUT route
     */
    public function put(string $path, callable|string $handler): void
    {
        $this->addRoute('PUT', $path, $handler);
    }

    /**
     * Register PATCH route
     */
    public function patch(string $path, callable|string $handler): void
    {
        $this->addRoute('PATCH', $path, $handler);
    }

    /**
     * Register DELETE route
     */
    public function delete(string $path, callable|string $handler): void
    {
        $this->addRoute('DELETE', $path, $handler);
    }

    /**
     * Register OPTIONS route
     */
    public function options(string $path, callable|string $handler): void
    {
        $this->addRoute('OPTIONS', $path, $handler);
    }

    /**
     * Add route
     */
    private function addRoute(string $method, string $path, callable|string $handler): void
    {
        $this->routes[] = [
            'method' => $method,
            'path' => $path,
            'handler' => $handler,
            'pattern' => $this->pathToRegex($path),
        ];
    }

    /**
     * Dispatch request
     */
    public function dispatch(Request $request): Response
    {
        $method = $request->getMethod();
        $path   = $request->getPath();

        // Initialise per-request trace context (generates request_id, starts timer)
        RequestContext::init($method, $path);

        // ── Deny-by-default: valideer JWT tenzij route publiek is ──
        if (!$this->isPublicRoute($path)) {
            if ($this->isPortalRoute($path)) {
                // Klantenportaal: gebruik CustomerPortalMiddleware
                $middleware = new \GaragePro\Middleware\CustomerPortalMiddleware();
            } else {
                // Staff: gebruik standaard AuthMiddleware
                $middleware = new \GaragePro\Middleware\AuthMiddleware();
            }
            $authResponse = $middleware->handle($request);
            if ($authResponse !== null) {
                $this->logger->request($authResponse->getStatusCode(), RequestContext::durationMs());
                return $authResponse;
            }
        }

        // Centrale invoercontrole ná auth (geen info-lek naar
        // ongeauthenticeerde calls), vóór de handler: array-query-
        // parameters en kapotte/non-object JSON geven één duidelijke
        // Nederlandse fout in plaats van per-endpoint TypeErrors of
        // misleidende "verplicht veld"-meldingen op een lege payload.
        if (($arrayParam = $request->arrayQueryParam()) !== null) {
            $response = new Response();
            $response->error(
                "Queryparameter '{$arrayParam}' mag maar één waarde hebben",
                'VALIDATION_ERROR',
                [],
                422
            );
            $this->logger->request($response->getStatusCode(), RequestContext::durationMs());
            return $response;
        }
        if (in_array($method, ['POST', 'PUT', 'PATCH'], true) && $request->hasInvalidJsonBody()) {
            $response = new Response();
            $response->error('Ongeldige JSON in de request-body', 'INVALID_JSON', [], 400);
            $this->logger->request($response->getStatusCode(), RequestContext::durationMs());
            return $response;
        }

        $allowedMethods = [];
        foreach ($this->routes as $route) {
            $matches = [];
            if (!preg_match($route['pattern'], $path, $matches)) {
                continue;
            }
            if ($route['method'] !== $method) {
                $allowedMethods[] = $route['method'];
                continue;
            }
            // Demo-guard op het route-template (niet op het concrete
            // pad): deny-by-default, zie DemoMode. Pas na een echte
            // route-match, zodat onbekende paden gewoon 404/405 geven
            // en parameters als 1abc niet langs een \d+-regex glippen.
            if (\GaragePro\Config\DemoMode::enabled()) {
                $reason = \GaragePro\Config\DemoMode::blockedReason(
                    $method,
                    $route['path'],
                    \GaragePro\Config\DemoMode::bodyKeys($request->getJson())
                );
                if ($reason !== null) {
                    $response = new Response();
                    $response->error($reason, 'DEMO_MODE', [], 403);
                    $this->logger->request($response->getStatusCode(), RequestContext::durationMs());
                    return $response;
                }
            }

            array_shift($matches); // Remove full match

            $request->setParams(
                array_combine(
                    $this->getParamNames($route['path']),
                    $matches
                ) ?: []
            );

            $response = $this->callHandler($route['handler'], $request);
            $this->logger->request($response->getStatusCode(), RequestContext::durationMs());
            return $response;
        }

        // Pad bestaat wel, methode niet: 405 + Allow (i.p.v. 404),
        // zodat API-clients zien welke methode wél kan.
        if ($allowedMethods !== []) {
            $response = new Response();
            $response->error(
                'Methode niet toegestaan voor dit endpoint',
                'METHOD_NOT_ALLOWED',
                [],
                405
            )->setHeader('Allow', implode(', ', array_unique($allowedMethods)));
            $this->logger->request($response->getStatusCode(), RequestContext::durationMs());
            return $response;
        }

        // Route not found (pad niet terugkaatsen in de melding)
        $response = new Response();
        $response->notFound('Route niet gevonden');
        $this->logger->request($response->getStatusCode(), RequestContext::durationMs());
        return $response;
    }

    /**
     * Call handler
     */
    private function callHandler(callable|string $handler, Request $request): Response
    {
        try {
            if (is_callable($handler)) {
                $response = $handler($request);
            } else {
                if (!str_contains($handler, '@')) {
                    throw new \InvalidArgumentException('Invalid handler format, expected Class@method');
                }
                [$class, $method] = explode('@', $handler);
                $class = "GaragePro\\Controllers\\{$class}";
                $instance = new $class($request);

                // Pass route params as method arguments using reflection
                $params = $request->getParams();
                if (!empty($params)) {
                    $ref = new \ReflectionMethod($instance, $method);
                    $args = [];
                    foreach ($ref->getParameters() as $param) {
                        $name = $param->getName();
                        if (isset($params[$name])) {
                            $type = $param->getType();
                            $value = $params[$name];
                            if ($type instanceof \ReflectionNamedType && $type->getName() === 'int') {
                                $value = (int) $value;
                            }
                            $args[] = $value;
                        } elseif ($param->isDefaultValueAvailable()) {
                            $args[] = $param->getDefaultValue();
                        }
                    }
                    $response = $instance->$method(...$args);
                } else {
                    $response = $instance->$method();
                }
            }

            return $response instanceof Response ? $response : new Response();
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            $response = new Response();
            return $response->unauthorized($e->getMessage());
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            $response = new Response();
            return $response->error($e->getMessage(), $e->errorCode(), [], 403);
        } catch (\GaragePro\Exceptions\ValidationException $e) {
            $response = new Response();
            return $response->error($e->getMessage(), 'VALIDATION_ERROR', [], 422);
        } catch (\GaragePro\Exceptions\ResourceNotFoundException $e) {
            $response = new Response();
            return $response->notFound($e->getMessage());
        } catch (\TypeError $e) {
            // Type-confusie in client-payload (array/object waar scalar
            // hoort e.d.) is een clientfout: 422, geen kale 500.
            $this->logger->warning('Handler type-confusie (422)', [
                'error' => $e->getMessage(),
                'handler' => is_string($handler) ? $handler : 'callable',
            ]);
            $response = new Response();
            return $response->error(
                'Ongeldige invoer: verkeerd type',
                'VALIDATION_ERROR',
                [],
                422
            );
        } catch (\Exception $e) {
            $handlerName = $handler;
            $this->logger->error('Handler execution failed', [
                'error' => $e->getMessage(),
                'handler' => $handlerName,
            ]);

            $response = new Response();
            return $response->error('Interne serverfout', 'INTERNAL_ERROR', [], 500);
        }
    }

    /**
     * Check if a route is public (no auth required)
     */
    private function isPublicRoute(string $path): bool
    {
        foreach ($this->publicRoutes as $route) {
            if ($this->matchesPrefix($path, $route)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Prefix-match op een padgrens: '/api/v1/auth/login' matcht niet
     * '/api/v1/auth/loginextra' en '/api/v1/portal/invoices' matcht
     * wel '/api/v1/portal/invoices/12' maar niet '.../invoicesXYZ'.
     * Zonder grens zou een verzonnen pad onder een publieke prefix
     * de auth-middleware overslaan zodra er ooit een route op past.
     */
    private function matchesPrefix(string $path, string $route): bool
    {
        $route = rtrim($route, '/');
        return $path === $route || str_starts_with($path, $route . '/');
    }

    /**
     * Check if a route uses the customer portal middleware
     */
    private function isPortalRoute(string $path): bool
    {
        foreach ($this->portalRoutes as $route) {
            if ($this->matchesPrefix($path, $route)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Convert path to regex
     */
    private function pathToRegex(string $path): string
    {
        $pattern = preg_replace_callback(
            '/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/',
            // Punt toegestaan voor bestandsnamen (inspectiefoto's);
            // controllers valideren de naam zelf strikt.
            fn($matches) => '([a-zA-Z0-9_.-]+)',
            $path
        );

        return '#^' . $pattern . '$#';
    }

    /**
     * Extract parameter names from path
     */
    private function getParamNames(string $path): array
    {
        preg_match_all('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', $path, $matches);
        return $matches[1];
    }
}
