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

    /** Server-side queryparameter forceren (bv. ownership-filter). */
    public function setQueryParam(string $key, string $value): void
    {
        $this->query[$key] = $value;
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

    /**
     * True als de body wél gevuld is maar geen JSON-object is
     * (kapotte JSON, een JSON-lijst of een scalar zoals "tekst"/42).
     * Zonder deze controle wordt zo'n body stil [] en krijgt de
     * gebruiker een misleidende "veld is verplicht"-melding.
     * Multipart-uploads hebben geen JSON-body en tellen niet mee.
     */
    public function hasInvalidJsonBody(): bool
    {
        if ($this->body === null || trim($this->body) === '') {
            return false;
        }
        $contentType = $this->getHeader('Content-Type') ?? '';
        if (str_contains($contentType, 'multipart/form-data')) {
            return false;
        }
        // UBL-import stuurt ruwe XML (Peppol incoming).
        if (str_contains($contentType, 'xml')) {
            return false;
        }
        $decoded = json_decode($this->body, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
            return true;
        }
        // Een niet-lege JSON-lijst is geen object met veldnamen.
        return $decoded !== [] && array_is_list($decoded);
    }

    /**
     * Eerste queryparameter met een array-waarde (?q[]=x), of null.
     * Alle endpoints verwachten scalars; een array gaf per endpoint
     * een andere uitkomst (TypeError, "Array"-string of stil 1).
     */
    public function arrayQueryParam(): ?string
    {
        foreach ($this->query as $key => $value) {
            if (is_array($value)) {
                return (string) $key;
            }
        }
        return null;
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
        // Content-Type/Length staan in $_SERVER zonder HTTP_-prefix;
        // zonder deze regels ziet getHeader('Content-Type') altijd null
        // (breekt o.a. UBL-import en multipart-detectie).
        if (!empty($_SERVER['CONTENT_TYPE'])) {
            $headers['CONTENT_TYPE'] = $_SERVER['CONTENT_TYPE'];
        }
        if (!empty($_SERVER['CONTENT_LENGTH'])) {
            $headers['CONTENT_LENGTH'] = $_SERVER['CONTENT_LENGTH'];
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
