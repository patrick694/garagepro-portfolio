<?php

declare(strict_types=1);

namespace GaragePro\Services\Peppol;

use GaragePro\Services\BelgianInvoice;
use GaragePro\Services\TotpService;
use PDO;

/**
 * SmpLookupService — echte Peppol-registratiecheck via SML/SMP.
 *
 * Flow (OpenPeppol SML 1.3 / BDXL):
 * 1. Participant-id "0208:<ondernemingsnummer>" (BE), lowercase,
 *    SHA-256, base32 zonder padding → DNS-naam
 *    "<hash>.iso6523-actorid-upis.<SML-zone>".
 * 2. U-NAPTR-record (service Meta:SMP) geeft de SMP-basis-URL.
 *    Geen record = niet geregistreerd.
 * 3. GET <SMP>/iso6523-actorid-upis%3A%3A0208%3A<nummer>
 *    (ServiceGroup): 200 = geregistreerd, 404 = niet.
 *
 * Eerlijke fallback: elke netwerk-/DNS-fout geeft
 * registered=null, source='unknown' — nooit een verzonnen
 * true/false. Resultaten worden gecached (peppol_smp_cache):
 * positief 24u, negatief 1u; onbekend wordt niet gecached.
 * Timeouts zijn kort (DNS via resolver, HTTPS 4s) zodat een
 * offline demo niet hangt.
 *
 * SML-zone: productie is sinds 2026 de OpenPeppol-zone
 * participant.sml.prod.tech.peppol.org (oud: edelivery.tech.ec.europa.eu).
 * Overschrijfbaar via env PEPPOL_SML_ZONE.
 */
class SmpLookupService
{
    public const DEFAULT_ZONE = 'participant.sml.prod.tech.peppol.org';
    public const SCHEME = '0208';
    private const HTTP_TIMEOUT_SECONDS = 4;
    private const CACHE_TTL_POSITIVE = 86400;
    private const CACHE_TTL_NEGATIVE = 3600;

    /** @var callable(string): (array<int, array<string, mixed>>|false) */
    private $dnsResolver;
    /** @var callable(string): array{status: int, body: string} */
    private $httpGet;

    /**
     * @param callable(string): (array<int, array<string, mixed>>|false)|null $dnsResolver
     *        NAPTR-records voor een DNS-naam; false = resolverfout.
     * @param callable(string): array{status: int, body: string}|null $httpGet
     *        HTTPS GET; status 0 = netwerkfout/timeout.
     */
    public function __construct(
        private ?PDO $db = null,
        ?callable $dnsResolver = null,
        ?callable $httpGet = null,
        private ?string $zone = null
    ) {
        $this->dnsResolver = $dnsResolver ?? static function (string $name): array|false {
            $records = @dns_get_record($name, DNS_NAPTR);
            return $records === false ? false : $records;
        };
        $this->httpGet = $httpGet ?? static fn(string $url): array => self::curlGet($url);
        $envZone = trim((string) ($_ENV['PEPPOL_SML_ZONE'] ?? ''));
        $this->zone = $zone ?? ($envZone !== '' ? $envZone : self::DEFAULT_ZONE);
    }

    /** DNS-naam in de SML-zone voor een participant-id "0208:0123456749". */
    public static function smlDnsName(string $participantId, string $zone = self::DEFAULT_ZONE): string
    {
        $hash = TotpService::base32Encode(hash('sha256', strtolower(trim($participantId)), true));
        return strtolower($hash) . '.iso6523-actorid-upis.' . trim($zone, '.');
    }

    /** Haal de SMP-URL uit NAPTR-records (regexp "!.*!https://.../!"). */
    public static function smpUrlFromNaptr(array $records): ?string
    {
        foreach ($records as $record) {
            // PHP dns_get_record gebruikt 'services'/'regex',
            // andere resolvers 'service'/'regexp': accepteer beide.
            $service = strtolower((string) ($record['services'] ?? $record['service'] ?? ''));
            if ($service !== '' && !str_contains($service, 'meta:smp')) {
                continue;
            }
            $regexp = (string) ($record['regex'] ?? $record['regexp'] ?? '');
            if (preg_match('#!(?:[^!]*)!(https://[^!]+)!#', $regexp, $m) === 1) {
                $url = self::safeSmpUrl($m[1]);
                if ($url !== null) {
                    return $url;
                }
                continue;
            }
            // Sommige resolvers leveren de URL kaal in 'target'/'regexp'.
            if (preg_match('#(https://[^\s!]+)#', $regexp, $m) === 1) {
                $url = self::safeSmpUrl($m[1]);
                if ($url !== null) {
                    return $url;
                }
            }
        }
        return null;
    }

    /**
     * Valideer een SMP-URL uit een NAPTR-record. Het record is door de
     * participant geregistreerd en dus niet vertrouwd: zonder deze
     * check kon een registratie de server naar een intern adres laten
     * GET'en (SSRF), bv. https://169.254.169.254/ of een LAN-host.
     * Alleen https, geen credentials in de URL, geen localhost/
     * .local/.internal en geen private/reserved IP-literals.
     * (DNS-rebinding van een publieke naam blijft een rest-risico;
     * de response wordt verder nergens vertrouwd of teruggegeven.)
     */
    public static function safeSmpUrl(string $url): ?string
    {
        $url = rtrim(trim($url), '/');
        $parts = parse_url($url);
        if ($parts === false || ($parts['scheme'] ?? '') !== 'https') {
            return null;
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }
        $host = strtolower((string) ($parts['host'] ?? ''));
        if (
            $host === '' || $host === 'localhost'
            || str_ends_with($host, '.local') || str_ends_with($host, '.internal')
        ) {
            return null;
        }
        $ip = trim($host, '[]');
        if (
            filter_var($ip, FILTER_VALIDATE_IP) !== false
            && filter_var(
                $ip,
                FILTER_VALIDATE_IP,
                FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
            ) === false
        ) {
            return null;
        }
        // Host-normalisatie: lowercase host, geen trailing dot,
        // standaardpoort 443 weg — cache/vergelijking stabiel.
        $host = rtrim($host, '.');
        $port = $parts['port'] ?? null;
        $normalized = 'https://' . $host
            . ($port !== null && $port !== 443 ? ':' . $port : '')
            . ($parts['path'] ?? '');
        return rtrim($normalized, '/');
    }

    /**
     * Lookup op btw-/ondernemingsnummer.
     *
     * @return array{vat_number: string, format_valid: bool, enterprise_number: ?string,
     *               endpoint_scheme: ?string, endpoint_id: ?string,
     *               registered: ?bool, source: string, smp_url: ?string, errors: string[]}
     *         source: smp | cache | unknown | format_check
     */
    public function lookup(string $vatNumber): array
    {
        $errors = BelgianInvoice::validateBelgianVat($vatNumber);
        $enterprise = BelgianInvoice::enterpriseNumber($vatNumber);
        $base = [
            'vat_number' => BelgianInvoice::normalizeVat($vatNumber),
            'format_valid' => $errors === [],
            'enterprise_number' => $enterprise,
            'endpoint_scheme' => $enterprise !== null ? self::SCHEME : null,
            'endpoint_id' => $enterprise,
            'registered' => null,
            'source' => 'unknown',
            'smp_url' => null,
            'errors' => $errors,
        ];
        if ($enterprise === null || $errors !== []) {
            $base['source'] = 'format_check';
            return $base;
        }

        $participantId = self::SCHEME . ':' . $enterprise;
        $cached = $this->readCache($participantId);
        if ($cached !== null) {
            $base['registered'] = $cached['registered'];
            $base['smp_url'] = $cached['smp_url'];
            $base['source'] = 'cache';
            return $base;
        }

        try {
            $records = ($this->dnsResolver)(self::smlDnsName($participantId, (string) $this->zone));
        } catch (\Throwable) {
            $records = false;
        }
        if ($records === false) {
            // Resolverfout (offline/timeout): eerlijk onbekend.
            return $base;
        }
        if ($records === []) {
            // Geen NAPTR-record: participant staat niet in de SML.
            $base['registered'] = false;
            $base['source'] = 'smp';
            $this->writeCache($participantId, false, null);
            return $base;
        }
        $smpUrl = self::smpUrlFromNaptr($records);
        if ($smpUrl === null) {
            return $base; // record onleesbaar: onbekend, niet raden
        }
        $base['smp_url'] = $smpUrl;

        $serviceGroupUrl = $smpUrl . '/' . rawurlencode('iso6523-actorid-upis::' . $participantId);
        try {
            $response = ($this->httpGet)($serviceGroupUrl);
        } catch (\Throwable) {
            return $base;
        }
        $status = (int) $response['status'];
        if ($status === 200) {
            $base['registered'] = true;
            $base['source'] = 'smp';
            $this->writeCache($participantId, true, $smpUrl);
            return $base;
        }
        if ($status === 404) {
            $base['registered'] = false;
            $base['source'] = 'smp';
            $this->writeCache($participantId, false, $smpUrl);
            return $base;
        }
        // 5xx/timeout/andere status: onbekend.
        return $base;
    }

    /** @return array{registered: bool, smp_url: ?string}|null */
    private function readCache(string $participantId): ?array
    {
        if ($this->db === null) {
            return null;
        }
        try {
            $stmt = $this->db->prepare(
                'SELECT registered, smp_url, expires_at FROM peppol_smp_cache
                 WHERE participant_id = ? LIMIT 1'
            );
            $stmt->execute([$participantId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row === false || strtotime((string) $row['expires_at']) <= time()) {
                return null;
            }
            return [
                'registered' => (bool) $row['registered'],
                'smp_url' => $row['smp_url'] !== null ? (string) $row['smp_url'] : null,
            ];
        } catch (\Throwable) {
            return null; // cache-tabel nog niet gemigreerd
        }
    }

    private function writeCache(string $participantId, bool $registered, ?string $smpUrl): void
    {
        if ($this->db === null) {
            return;
        }
        $ttl = $registered ? self::CACHE_TTL_POSITIVE : self::CACHE_TTL_NEGATIVE;
        try {
            $this->db->prepare(
                'INSERT INTO peppol_smp_cache (participant_id, registered, smp_url, checked_at, expires_at)
                 VALUES (?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE registered = VALUES(registered),
                     smp_url = VALUES(smp_url), checked_at = VALUES(checked_at),
                     expires_at = VALUES(expires_at)'
            )->execute([
                $participantId,
                $registered ? 1 : 0,
                $smpUrl,
                date('Y-m-d H:i:s'),
                date('Y-m-d H:i:s', time() + $ttl),
            ]);
        } catch (\Throwable) {
            // Cache is best-effort (bv. sqlite in tests / pre-v41 DB).
            try {
                $this->db->prepare(
                    'INSERT OR REPLACE INTO peppol_smp_cache
                        (participant_id, registered, smp_url, checked_at, expires_at)
                     VALUES (?, ?, ?, ?, ?)'
                )->execute([
                    $participantId,
                    $registered ? 1 : 0,
                    $smpUrl,
                    date('Y-m-d H:i:s'),
                    date('Y-m-d H:i:s', time() + $ttl),
                ]);
            } catch (\Throwable) {
                // stil: lookup-resultaat blijft geldig zonder cache
            }
        }
    }

    /** @return array{status: int, body: string} */
    private static function curlGet(string $url): array
    {
        if (self::safeSmpUrl($url) === null) {
            return ['status' => 0, 'body' => ''];
        }
        $ch = curl_init($url);
        if ($ch === false) {
            return ['status' => 0, 'body' => ''];
        }
        // Body begrenzen: een SMP-response is een kleine XML; zonder
        // cap kon een kwaadaardige SMP het geheugen vol streamen.
        $body = '';
        $tooLarge = false;
        curl_setopt_array($ch, [
            CURLOPT_TIMEOUT => self::HTTP_TIMEOUT_SECONDS,
            CURLOPT_CONNECTTIMEOUT => self::HTTP_TIMEOUT_SECONDS,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_HTTPHEADER => ['Accept: application/xml, text/xml'],
            CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk) use (&$body, &$tooLarge): int {
                if (strlen($body) + strlen($chunk) > 1048576) {
                    $tooLarge = true;
                    return 0; // breek de transfer af
                }
                $body .= $chunk;
                return strlen($chunk);
            },
        ]);
        $result = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        unset($ch);
        if ($tooLarge || $error !== '' || $result === false) {
            return ['status' => 0, 'body' => ''];
        }
        return ['status' => $status, 'body' => $body];
    }
}
