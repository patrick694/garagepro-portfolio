<?php

declare(strict_types=1);

namespace GaragePro\Middleware;

use GaragePro\Core\Request;
use GaragePro\Core\Response;
use GaragePro\Core\Logger;

/**
 * CORS Middleware
 */
class CorsMiddleware
{
    private Logger $logger;

    public function __construct()
    {
        $this->logger = new Logger();
    }

    public function handle(Request $request): ?Response
    {
        $origin = $_SERVER['HTTP_ORIGIN'] ?? null;
        $this->logger->debug('CORS check', ['origin' => $origin]);

        // Check if origin is allowed
        if (!$this->isOriginAllowed($origin)) {
            $response = new Response();
            return $response->error('Origin not allowed', 'CORS_ERROR', [], 403);
        }

        // Handle preflight requests
        if ($request->getMethod() === 'OPTIONS') {
            $response = new Response();
            $response->setHeader('Access-Control-Allow-Origin', $origin);
            $response->setHeader('Access-Control-Allow-Methods', 'GET, POST, PUT, PATCH, DELETE, OPTIONS');
            $response->setHeader('Access-Control-Allow-Headers', 'Content-Type, Authorization, X-Request-ID');
            $response->setHeader('Access-Control-Max-Age', '86400');

            return $response;
        }

        return null;
    }

    private function isOriginAllowed(?string $origin): bool
    {
        if (!$origin) {
            return true;
        }

        $config = \GaragePro\Config\Config::getInstance();
        $allowedOrigins = $config->get('cors.allowed_origins', []);

        return in_array($origin, $allowedOrigins, true);
    }
}
