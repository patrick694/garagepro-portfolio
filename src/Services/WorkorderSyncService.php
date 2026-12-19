<?php

declare(strict_types=1);

namespace GaragePro\Services;

use GaragePro\Core\Database;

/**
 * WorkorderSyncService — backend-contracten voor de frontend-acties
 * "auto klaar", "betaallink kopiëren" en "digitale inspectie".
 *
 * Bewust eerlijk over wat er echt gebeurt:
 * - notify-ready verstuurt alleen bij COMPLETED/INVOICED en meldt
 *   queued=false + reden als er geen e-mailkanaal beschikbaar is
 *   (geen vals succes); elke poging wordt gelogd in notifications_log.
 * - payment-link geeft een portaal-loginlink voor de laatste factuur
 *   van de werkbon. Er bestaat geen publiek betaaltoken-mechanisme
 *   (invite/reset-tokens zijn eenmalig en worden hier NIET hergebruikt);
 *   de klant logt in op het portaal. De factuur wordt daarbij
 *   portal_visible=1 gezet, anders zou de link naar niets leiden.
 * - inspection bewaart checklist + notitie + foto's in
 *   workorder_inspections (migratie v40) en zet de werkbon op
 *   WAITING_APPROVAL als er extra werk/aandachtspunten zijn en de
 *   transitie dat toelaat.
 */
class WorkorderSyncService
{
    /** Statussen waarbij "auto klaar" verstuurd mag worden. */
    public const READY_STATUSES = ['COMPLETED', 'INVOICED'];

    /** Toegestane inspectie-resultaten (frontend-contract). */
    public const INSPECTION_RESULTS = ['ok', 'aandacht', 'actie'];

    public const MAX_INSPECTION_ITEMS = 50;
    public const MAX_PHOTOS = 10;
    public const MAX_PHOTO_BYTES = 10 * 1024 * 1024;

    /** @var array<string, string[]> extensie => toegestane MIME-types */
    public const PHOTO_MIME_BY_EXT = [
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'webp' => ['image/webp'],
        'gif' => ['image/gif'],
    ];

    // ── Pure beslissingen (unit-testbaar zonder DB) ─────────────────

    public static function canNotifyReady(?string $status): bool
    {
        return in_array(strtoupper((string) $status), self::READY_STATUSES, true);
    }

    /**
     * Valideer + normaliseer inspectie-items uit de multipart-body.
     * Frontend stuurt items als JSON-string:
     *   [{"item":"Remmen","result":"ok|aandacht|actie"}, ...]
     * Een al gedecodeerde array (JSON-body) wordt ook aanvaard.
     *
     * @return array{items: array<int, array{item: string, result: string}>, errors: string[]}
     */
    public static function parseInspectionItems(mixed $raw): array
    {
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) {
                return ['items' => [], 'errors' => ['items moet een JSON-lijst zijn']];
            }
            $raw = $decoded;
        }
        if (!is_array($raw) || $raw === [] || !array_is_list($raw)) {
            return ['items' => [], 'errors' => ['items is verplicht (minstens één checklistpunt)']];
        }
        if (count($raw) > self::MAX_INSPECTION_ITEMS) {
            return [
                'items' => [],
                'errors' => ['Te veel inspectiepunten (max ' . self::MAX_INSPECTION_ITEMS . ')'],
            ];
        }
        $items = [];
        $errors = [];
        foreach ($raw as $i => $entry) {
            if (!is_array($entry)) {
                $errors[] = 'Inspectiepunt ' . ($i + 1) . ' is ongeldig';
                continue;
            }
            $item = $entry['item'] ?? null;
            $result = $entry['result'] ?? null;
            if (!is_string($item) || trim($item) === '' || mb_strlen(trim($item)) > 100) {
                $errors[] = 'Inspectiepunt ' . ($i + 1) . ': item is verplicht (max 100 tekens)';
                continue;
            }
            if (!is_string($result) || !in_array(strtolower(trim($result)), self::INSPECTION_RESULTS, true)) {
                $errors[] = 'Inspectiepunt ' . ($i + 1) . ': result moet ok, aandacht of actie zijn';
                continue;
            }
            $items[] = ['item' => trim($item), 'result' => strtolower(trim($result))];
        }
        return ['items' => $errors === [] ? $items : [], 'errors' => $errors];
    }

    /**
     * Extra werk = minstens één aandacht/actie-punt of een notitie.
     * Alleen dan gaat de werkbon naar WAITING_APPROVAL.
     *
     * @param array<int, array{item: string, result: string}> $items
     */
    public static function needsApproval(array $items, string $notes): bool
    {
        if (trim($notes) !== '') {
            return true;
        }
        foreach ($items as $item) {
            if ($item['result'] !== 'ok') {
                return true;
            }
        }
        return false;
    }

    /**
     * Valideer één geüploade foto op structuur, grootte, extensie en
     * MIME (zelfde patroon als ImportController). Geeft de veilige
     * extensie terug of een NL-foutmelding. Raakt het bestandssysteem
     * alleen via finfo op tmp_name; is_uploaded_file wordt door de
     * caller gecontroleerd vóór het verplaatsen.
     *
     * @param array<string, mixed> $file $_FILES-entry (genormaliseerd)
     * @return array{ext: ?string, error: ?string}
     */
    public static function validatePhoto(array $file): array
    {
        $name = $file['name'] ?? null;
        $tmp = $file['tmp_name'] ?? null;
        $error = $file['error'] ?? null;
        $size = $file['size'] ?? null;
        if (!is_string($name) || !is_string($tmp) || !is_int($error) || !is_int($size)) {
            return ['ext' => null, 'error' => 'Ongeldige foto-upload'];
        }
        if ($error !== UPLOAD_ERR_OK) {
            return ['ext' => null, 'error' => 'Foto-upload mislukt (code ' . $error . ')'];
        }
        if ($size <= 0) {
            return ['ext' => null, 'error' => 'Foto is leeg'];
        }
        if ($size > self::MAX_PHOTO_BYTES) {
            return ['ext' => null, 'error' => 'Foto te groot (max 10 MB)'];
        }
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!isset(self::PHOTO_MIME_BY_EXT[$ext])) {
            return [
                'ext' => null,
                'error' => 'Ongeldig fototype. Toegestaan: ' . implode(', ', array_keys(self::PHOTO_MIME_BY_EXT)),
            ];
        }
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo !== false ? finfo_file($finfo, $tmp) : false;
        // Geen finfo_close(): deprecated in PHP 8.5, het object
        // wordt automatisch vrijgegeven.
        if (!is_string($mime) || !in_array($mime, self::PHOTO_MIME_BY_EXT[$ext], true)) {
            return ['ext' => null, 'error' => 'Foto heeft een ongeldig formaat'];
        }
        return ['ext' => $ext, 'error' => null];
    }

    /**
     * Strip EXIF/metadata (o.a. GPS) door hercodering met GD.
     * Oriëntatie wordt eerst toegepast zodat foto's niet kantelen.
     * Zonder GD of bij fout blijft het origineel staan (upload is
     * al gevalideerd); gif wordt overgeslagen (animatie).
     */
    public static function stripExif(string $path, string $ext): bool
    {
        $ext = strtolower($ext);
        if (!extension_loaded('gd') || $ext === 'gif' || !is_file($path)) {
            return false;
        }
        $orientation = 1;
        if (($ext === 'jpg' || $ext === 'jpeg') && function_exists('exif_read_data')) {
            $exif = @exif_read_data($path);
            $orientation = (int) ($exif['Orientation'] ?? 1);
        }
        $image = match ($ext) {
            'jpg', 'jpeg' => @imagecreatefromjpeg($path),
            'png' => @imagecreatefrompng($path),
            'webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
            default => false,
        };
        if ($image === false) {
            return false;
        }
        $angle = match ($orientation) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };
        if ($angle !== 0) {
            $rotated = imagerotate($image, $angle, 0);
            if ($rotated !== false) {
                imagedestroy($image);
                $image = $rotated;
            }
        }
        $tmp = $path . '.stripped';
        $ok = false;
        if ($ext === 'jpg' || $ext === 'jpeg') {
            $ok = imagejpeg($image, $tmp, 88);
        } elseif ($ext === 'png') {
            $ok = imagepng($image, $tmp, 6);
        } elseif (function_exists('imagewebp')) {
            $ok = imagewebp($image, $tmp, 88);
        }
        imagedestroy($image);
        if (!$ok || !is_file($tmp) || filesize($tmp) === 0) {
            @unlink($tmp);
            return false;
        }
        return rename($tmp, $path);
    }

    /**
     * Normaliseer $_FILES['photos'] (photos[] of één bestand) naar een
     * lijst entries. UPLOAD_ERR_NO_FILE-entries worden overgeslagen.
     *
     * @param array<string, mixed>|null $files
     * @return array<int, array<string, mixed>>
     */
    public static function normalizePhotoUploads(?array $files): array
    {
        if ($files === null || $files === []) {
            return [];
        }
        if (!is_array($files['name'] ?? null)) {
            return ($files['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE ? [] : [$files];
        }
        $out = [];
        foreach ($files['name'] as $i => $name) {
            $entry = [
                'name' => $name,
                'type' => $files['type'][$i] ?? null,
                'tmp_name' => $files['tmp_name'][$i] ?? null,
                'error' => $files['error'][$i] ?? null,
                'size' => $files['size'][$i] ?? null,
            ];
            if ($entry['error'] === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $out[] = $entry;
        }
        return $out;
    }

    /**
     * Beslissing voor payment-link op basis van gevonden rijen
     * (pure functie; de controller doet de queries).
     *
     * @param array<string, mixed>|null $invoice laatste factuur van de werkbon
     * @param array<string, mixed>|null $portalAccount portaalaccount van de klant
     * @return array{ok: bool, reason: ?string, message: ?string}
     */
    public static function paymentLinkDecision(?array $invoice, ?array $portalAccount): array
    {
        if ($invoice === null) {
            return [
                'ok' => false,
                'reason' => 'no_invoice',
                'message' => 'Er is nog geen factuur voor deze werkbon — maak eerst de factuur aan.',
            ];
        }
        if ($portalAccount === null || empty($portalAccount['is_active'])) {
            return [
                'ok' => false,
                'reason' => 'no_portal_account',
                'message' => 'De klant heeft nog geen actief portaalaccount — nodig de klant eerst uit voor het portaal.',
            ];
        }
        return ['ok' => true, 'reason' => null, 'message' => null];
    }

    /** Portaal-loginlink naar de factuur (klant logt in; geen publiek token). */
    public static function portalInvoiceLink(string $appUrl, int $invoiceId): string
    {
        return rtrim($appUrl, '/') . '/app/portaal/?invoice=' . $invoiceId;
    }

    // ── DB-acties ────────────────────────────────────────────────────

    /**
     * Log een "auto klaar"-poging die niet verstuurd kon worden
     * (bv. geen klant-e-mail). NotificationService logt zelf zodra er
     * een ontvanger is; dit dekt de rest zodat er altijd een spoor is.
     */
    public function logReadyNotificationFailed(int $workorderId, string $recipient, string $reason): int
    {
        Database::execute(
            "INSERT INTO notifications_log
                (recipient_email, event_type, subject, body, channel, status, error_message, reference_type, reference_id)
             VALUES (?, 'workorder_ready', ?, ?, 'EMAIL', 'FAILED', ?, 'workorder', ?)",
            [
                $recipient,
                'Uw voertuig is klaar',
                'Bericht "auto klaar" kon niet verstuurd worden: ' . $reason,
                mb_substr($reason, 0, 512),
                $workorderId,
            ]
        );
        return (int) Database::lastInsertId();
    }

    /**
     * Bewaar een inspectie + foto's. Foto's worden eerst gevalideerd
     * (caller), daarna verplaatst naar uploads/inspections/ met een
     * onvoorspelbare naam; alleen de bestandsnaam wordt bewaard.
     *
     * @param array<int, array{item: string, result: string}> $items
     * @param array<int, array{tmp_name: string, ext: string, original_name: string}> $photos
     * @return array{id: int, photos: string[]}
     */
    public function storeInspection(
        int $workorderId,
        array $items,
        string $notes,
        array $photos,
        ?int $createdBy,
        bool $approvalRequested
    ): array {
        $stored = [];
        if ($photos !== []) {
            $dir = dirname(__DIR__, 2) . '/uploads/inspections';
            if (!is_dir($dir)) {
                mkdir($dir, 0775, true);
            }
            foreach ($photos as $photo) {
                $filename = date('Ymd_His') . '_' . bin2hex(random_bytes(8)) . '.' . $photo['ext'];
                if (!move_uploaded_file($photo['tmp_name'], $dir . '/' . $filename)) {
                    foreach ($stored as $done) {
                        @unlink($dir . '/' . $done);
                    }
                    throw new \RuntimeException('Foto opslaan mislukt');
                }
                self::stripExif($dir . '/' . $filename, (string) $photo['ext']);
                $stored[] = $filename;
            }
        }
        try {
            Database::execute(
                'INSERT INTO workorder_inspections
                    (workorder_id, items_json, notes, photos_json, approval_status, created_by)
                 VALUES (?, ?, ?, ?, ?, ?)',
                [
                    $workorderId,
                    json_encode($items, JSON_UNESCAPED_UNICODE),
                    $notes !== '' ? $notes : null,
                    json_encode($stored),
                    $approvalRequested ? 'pending' : 'none',
                    $createdBy,
                ]
            );
        } catch (\Throwable $e) {
            $dir = dirname(__DIR__, 2) . '/uploads/inspections';
            foreach ($stored as $done) {
                @unlink($dir . '/' . $done);
            }
            throw $e;
        }
        return ['id' => (int) Database::lastInsertId(), 'photos' => $stored];
    }
}
