<?php

declare(strict_types=1);

namespace GaragePro\Core;

/**
 * HTTP Request Handler
 */
class Request
{
    private string $method;
    private string $path;
    private array $query;
    private array $post;
    private array $headers;
    private ?string $body = null;
    private array $params = [];
    private array $authContext = [];

    public function __construct()
    {
        $this->method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
        // Strip the /garagepro sub-path prefix added by Apache Alias
        $basePath = '/garagepro';
        if (str_starts_with($path, $basePath)) {
            $path = substr($path, strlen($basePath));
        }
        $this->path = $path ?: '/';
        $this->query = $_GET;
        $this->post = $_POST;
        $this->headers = $this->parseHeaders();
        $this->body = file_get_contents('php://input') ?: null;
    }

    public function getMethod(): string
    {
        return $this->method;
    }

    public function getPath(): string
    {
        return $this->path;
    }

    public function getQuery(?string $key = null, mixed $default = null): mixed
    {
        if ($key === null) {
            return $this->query;
        }
        return $this->query[$key] ?? $default;
    }

    public function getPost(?string $key = null, mixed $default = null): mixed
    {
        if ($key === null) {
            return $this->post;
        }
        return $this->post[$key] ?? $default;
    }

    public function getJson(): array
    {
        if ($this->body === null || empty($this->body)) {
            return [];
        }
                $decoded = json_decode($this->body, true);
        return is_array($decoded) ? $decoded : [];
    }

    public function getHeader(string $key): ?string
    {
        $key = strtoupper(str_replace('-', '_', $key));
        return $this->headers[$key] ?? null;
    }

    public function getHeaders(): array
    {
        return $this->headers;
    }

    public function getBody(): ?string
    {
        return $this->body;
    }

    public function setParams(array $params): void
    {
        $this->params = $params;
    }

    public function getParam(string $key, mixed $default = null): mixed
    {
        return $this->params[$key] ?? $default;
    }

    public function getParams(): array
    {
        return $this->params;
    }

    /**
     * Set authenticated user context (from middleware, NOT user-controlled)
     */
    public function setAuthContext(array $context): void
    {
        $this->authContext = $context;
    }

    /**
     * Get authenticated user ID
     */
    public function getAuthUserId(): ?int
    {
        return isset($this->authContext['user_id']) ? (int) $this->authContext['user_id'] : null;
    }

    /**
     * Get authenticated user role
     */
    public function getAuthRole(): ?string
    {
        return $this->authContext['role'] ?? null;
    }

    /**
     * Get authenticated user email
     */
    public function getAuthEmail(): ?string
    {
        return $this->authContext['email'] ?? null;
    }

    /**
     * Get full auth context
     */
    public function getAuthContext(): array
    {
        return $this->authContext;
    }

    private function parseHeaders(): array
    {
        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (strpos($key, 'HTTP_') === 0) {
                $header = str_replace('HTTP_', '', $key);
                $headers[$header] = $value;
            }
        }
        // Apache may strip Authorization; check fallbacks
        if (empty($headers['AUTHORIZATION'])) {
            if (!empty($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
                $headers['AUTHORIZATION'] = $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
            } elseif (!empty($_SERVER['HTTP_AUTHORIZATION'])) {
                $headers['AUTHORIZATION'] = $_SERVER['HTTP_AUTHORIZATION'];
            } elseif (function_exists('apache_request_headers')) {
                $apacheHeaders = apache_request_headers();
                if (!empty($apacheHeaders['Authorization'])) {
                    $headers['AUTHORIZATION'] = $apacheHeaders['Authorization'];
                }
            }
        }
        return $headers;
    }

    public function getAuthToken(): ?string
    {
        $authHeader = $this->getHeader('Authorization');
        if ($authHeader && preg_match('/Bearer\s+(.+)/', $authHeader, $matches)) {
            return $matches[1];
        }
        return null;
    }

    public function isJson(): bool
    {
        return strpos($this->getHeader('Content-Type') ?? '', 'application/json') !== false;
    }
}
