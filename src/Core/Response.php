<?php

declare(strict_types=1);

namespace GaragePro\Core;

use GaragePro\Config\Config;
use GaragePro\Utils\SecurityHelper;

/**
 * HTTP Response Handler
 */
class Response
{
    private int $statusCode = 200;
    private array $headers = [];
    private mixed $data = null;
    private bool $sent = false;

    public function __construct(mixed $data = null, int $statusCode = 200)
    {
        $this->data = $data;
        $this->statusCode = $statusCode;
        $this->setDefaultHeaders();
    }

    private function setDefaultHeaders(): void
    {
        $this->headers['Content-Type'] = 'application/json';
        // Geauthenticeerde API-data hoort in geen enkele cache;
        // expliciet no-store in plaats van heuristische caching.
        // CSV/PDF-downloads overschrijven dit waar nodig.
        $this->headers['Cache-Control'] = 'no-store';

        // CORS headers — valideer origin tegen whitelist
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
        if ($origin) {
            $allowedOrigins = Config::getInstance()->get('cors.allowed_origins', []);
            if (in_array($origin, $allowedOrigins, true)) {
                $this->headers['Access-Control-Allow-Origin'] = $origin;
                $this->headers['Access-Control-Allow-Methods'] = 'GET, POST, PUT, PATCH, DELETE, OPTIONS';
                $this->headers['Access-Control-Allow-Headers'] = 'Content-Type, Authorization, X-Request-ID';
                $this->headers['Access-Control-Allow-Credentials'] = 'true';
                $this->headers['Access-Control-Max-Age'] = '86400';
            }
            // Vary: Origin zodat caches niet fout origin serveren
            $this->headers['Vary'] = 'Origin';
        }

        // Security headers
        $secureHeaders = SecurityHelper::getSecurityHeaders();
        $this->headers = array_merge($this->headers, $secureHeaders);
    }

    public function setStatus(int $code): self
    {
        $this->statusCode = $code;
        return $this;
    }

    public function setData(mixed $data): self
    {
        $this->data = $data;
        return $this;
    }

    public function setHeader(string $key, string $value): self
    {
        $this->headers[$key] = $value;
        return $this;
    }

    public function json(mixed $data, int $statusCode = 200): self
    {
        $this->statusCode = $statusCode;
        $this->data = $data;
        return $this;
    }

    public function success(mixed $data = null, int $statusCode = 200): self
    {
        return $this->json([
            'success' => true,
            'data' => $data,
            'timestamp' => date('c'),
        ], $statusCode);
    }

    public function error(string $message, string $code = 'ERROR', array $details = [], int $statusCode = 400): self
    {
        return $this->json([
            'success' => false,
            'error' => [
                'code' => $code,
                'message' => $message,
                'details' => $details,
            ],
            'timestamp' => date('c'),
        ], $statusCode);
    }

    public function notFound(string $message = 'Niet gevonden'): self
    {
        return $this->error($message, 'NOT_FOUND', [], 404);
    }

    public function unauthorized(string $message = 'Niet ingelogd of sessie verlopen'): self
    {
        return $this->error($message, 'UNAUTHORIZED', [], 401);
    }

    public function forbidden(string $message = 'Geen toegang tot deze actie'): self
    {
        return $this->error($message, 'FORBIDDEN', [], 403);
    }

    public function validationError(array $errors): self
    {
        // 422 zoals alle andere validatiefouten in de API (was 400).
        return $this->error('Validatie mislukt', 'VALIDATION_ERROR', $errors, 422);
    }

    /**
     * Stuur een CSV-bestand als download.
     *
     * Overschrijft Content-Type naar text/csv en voegt Content-Disposition header toe
     * zodat de browser het bestand direct kan downloaden.
     * send() geeft daarna de ruwe $content-string direct uit (geen json_encode).
     *
     * @param string $content  De CSV-inhoud (mag UTF-8 BOM bevatten)
     * @param string $filename Gewenste bestandsnaam voor de download (bijv. 'report-2026-02.csv')
     */
    public function csv(string $content, string $filename = 'export.csv'): self
    {
        $this->headers['Content-Type']        = 'text/csv; charset=UTF-8';
        // Alleen veilige tekens in de downloadnaam: geen quotes/CRLF
        // waarmee een bestandsnaam headers zou kunnen injecteren.
        $safeFilename = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($filename)) ?: 'export.csv';
        $this->headers['Content-Disposition'] = 'attachment; filename="' . $safeFilename . '"';
        $this->headers['Cache-Control']       = 'no-cache, no-store, must-revalidate';
        $this->data = $content;
        $this->statusCode = 200;
        return $this;
    }

    /**
     * Binaire download/inline-bestand (bv. inspectiefoto).
     * send() geeft de ruwe bytes uit voor image/* content-types.
     */
    public function binary(string $content, string $mime, string $filename): self
    {
        $this->headers['Content-Type'] = $mime;
        $safeFilename = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($filename)) ?: 'file';
        $this->headers['Content-Disposition'] = 'inline; filename="' . $safeFilename . '"';
        $this->headers['Cache-Control'] = 'private, no-store';
        $this->data = $content;
        $this->statusCode = 200;
        return $this;
    }

    public function send(): void
    {
        if ($this->sent) {
            return;
        }

        http_response_code($this->statusCode);
        foreach ($this->headers as $key => $value) {
            header("{$key}: {$value}");
        }

        if ($this->data !== null) {
            // CSV-responses sturen ruwe string, JSON-responses encoderen array/object
            if (str_starts_with($this->headers['Content-Type'] ?? '', 'text/csv') || str_starts_with($this->headers['Content-Type'] ?? '', 'application/pdf') || str_starts_with($this->headers['Content-Type'] ?? '', 'text/plain') || str_starts_with($this->headers['Content-Type'] ?? '', 'application/xml') || str_starts_with($this->headers['Content-Type'] ?? '', 'image/')) {
                echo $this->data;
            } else {
                echo json_encode($this->data);
            }
        }

        $this->sent = true;
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    public function getHeaders(): array
    {
        return $this->headers;
    }

    public function getData(): mixed
    {
        return $this->data;
    }
}
