<?php

declare(strict_types=1);

namespace GaragePro\Services;

use GaragePro\Core\Database;
use GaragePro\Core\Service;

/**
 * KeuringReminderService
 *
 * Verwerkt automatische keuringsherinneringen: 30 dagen vóór de vervaldatum
 * stuurt de service een e-mail naar de klant via Gmail.
 *
 * Geëxtraheerd uit NotificationService voor betere testbaarheid en SRP.
 */
class KeuringReminderService extends Service
{
    private GmailService $gmail;
    private int $gmailUserId;
    private ?array $bedrijf = null;

    /**
     * @param int               $gmailUserId  Gebruikers-ID voor de Gmail API.
     * @param GmailService|null $gmailService Injecteerbaar voor unit-tests (mock).
     */
    public function __construct(int $gmailUserId = 2, ?GmailService $gmailService = null)
    {
        parent::__construct();
        $this->gmailUserId = $gmailUserId;
        $this->gmail       = $gmailService ?? new GmailService();
    }

    // ── Public API ────────────────────────────────────────────────────

    /**
     * Verwerk alle keuringsherinneringen voor voertuigen die binnen 30 dagen
     * hun keuring verliezen.
     *
     * Overgeslagen als:
     *  - Er al een herinnering verstuurd werd voor deze keuringsdatum, OF
     *  - Er al een actieve werkorder (OPEN/IN_PROGRESS/WAITING_*) bestaat voor
     *    dit voertuig (keuring is al ingepland).
     *
     * @return array{sent: int, skipped: int, errors: int, details: array}
     */
    public function processReminders(): array
    {
        $stats = ['sent' => 0, 'skipped' => 0, 'errors' => 0, 'details' => []];

        $vehicles = $this->fetchDueVehicles();

        if (!$vehicles) {
            $this->logInfo('Keuring reminders: geen voertuigen gevonden in de komende 30 dagen');
            return $stats;
        }

        foreach ($vehicles as $vehicle) {
            // ── Check 1: al een herinnering verstuurd voor deze keuringsdatum ─
            if ($this->hasReminderAlreadySent((int) $vehicle['vehicle_id'], $vehicle['keurings_datum'])) {
                $stats['skipped']++;
                $this->logInfo('Keuring reminder overgeslagen (al verstuurd)', [
                    'vehicle' => $vehicle['license_plate'],
                    'datum'   => $vehicle['keurings_datum'],
                ]);
                continue;
            }

            // ── Check 2: actieve werkorder (keuring al ingepland) ─────────────
            if ($this->hasActiveWorkorder((int) $vehicle['vehicle_id'])) {
                $stats['skipped']++;
                $this->logInfo('Keuring reminder overgeslagen (actieve werkorder)', [
                    'vehicle' => $vehicle['license_plate'],
                ]);
                continue;
            }

            $daysUntil    = max(0, (int) ((strtotime($vehicle['keurings_datum']) - time()) / 86400) + 1);
            $voertuigNaam = trim($vehicle['make'] . ' ' . $vehicle['model']);
            $klantNaam    = trim(($vehicle['customer_first_name'] ?? '') . ' ' . $vehicle['customer_name']);

            $subject = "Herinnering: Keuring {$vehicle['license_plate']} vervalt op {$vehicle['keurings_datum']}";
            $body    = $this->buildText($klantNaam, $voertuigNaam, $vehicle['license_plate'], $vehicle['keurings_datum'], $daysUntil);
            $html    = $this->buildHtml($klantNaam, $voertuigNaam, $vehicle['license_plate'], $vehicle['keurings_datum'], $daysUntil);

            $logId  = $this->logNotification($vehicle['customer_email'], 'keuring_reminder', $subject, $body, 'vehicle', (int) $vehicle['vehicle_id']);
            $result = $this->gmail->sendEmail($this->gmailUserId, $vehicle['customer_email'], $subject, $body, $html);

            if ($result['success']) {
                $this->updateStatus($logId, 'SENT', null);
                $stats['sent']++;
                $stats['details'][] = [
                    'to'            => $vehicle['customer_email'],
                    'vehicle'       => $vehicle['license_plate'],
                    'keuring_datum' => $vehicle['keurings_datum'],
                    'days_until'    => $daysUntil,
                ];
                $this->logInfo('Keuring reminder verstuurd', [
                    'to'      => $vehicle['customer_email'],
                    'vehicle' => $vehicle['license_plate'],
                ]);
            } else {
                $this->updateStatus($logId, 'FAILED', $result['error'] ?? 'Onbekende fout');
                $stats['errors']++;
                $this->logError('Keuring reminder mislukt', [
                    'to'    => $vehicle['customer_email'],
                    'error' => $result['error'] ?? '',
                ]);
            }
        }

        return $stats;
    }

    // ── Protected DB helpers (overridable in unit-tests) ──────────────

    /**
     * Haal voertuigen op waarvan de keuring binnen 30 dagen vervalt.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function fetchDueVehicles(): array
    {
        return Database::fetchAll("
            SELECT
                v.id            AS vehicle_id,
                v.license_plate,
                v.make,
                v.model,
                v.keurings_datum,
                c.id            AS customer_id,
                c.name          AS customer_name,
                c.first_name    AS customer_first_name,
                c.email         AS customer_email
            FROM vehicles v
            JOIN customers c ON v.customer_id = c.id
            WHERE v.keurings_datum IS NOT NULL
              AND v.keurings_datum BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
              AND v.is_active = 1
              AND c.is_active = 1
              AND c.email IS NOT NULL
              AND c.email != ''
        ") ?: [];
    }

    /**
     * Controleer of er al een keuring-herinnering verstuurd werd voor dit voertuig + datum.
     */
    protected function hasReminderAlreadySent(int $vehicleId, string $keuringsDatum): bool
    {
        $row = Database::fetchOne("
            SELECT id FROM notifications_log
            WHERE event_type      = 'keuring_reminder'
              AND reference_type  = 'vehicle'
              AND reference_id    = ?
              AND subject LIKE ?
              AND status IN ('SENT', 'DELIVERED')
            LIMIT 1
        ", [$vehicleId, '%' . $keuringsDatum . '%']);

        return $row !== null && $row !== false;
    }

    /**
     * Controleer of er al een actieve werkorder bestaat voor dit voertuig.
     * Als dat zo is, is de keuring al ingepland en hoeven we geen mail te sturen.
     *
     * LET OP: Werkorders met status CANCELLED of GEANNULEERD worden NIET als
     * "actief" beschouwd. Een voertuig met alleen een geannuleerde werkorder
     * krijgt WEL een APK-herinnering — dat is gewenst gedrag.
     *
     * Actieve statussen: OPEN, IN_PROGRESS, WAITING_PARTS, WAITING_APPROVAL
     */
    protected function hasActiveWorkorder(int $vehicleId): bool
    {
        $row = Database::fetchOne("
            SELECT id FROM workorders
            WHERE vehicle_id = ?
              AND status IN ('OPEN', 'IN_PROGRESS', 'WAITING_PARTS', 'WAITING_APPROVAL')
              AND deleted_at IS NULL
            LIMIT 1
        ", [$vehicleId]);

        return $row !== null && $row !== false;
    }

    // ── Private helpers ───────────────────────────────────────────────

    private function getBedrijf(): array
    {
        if ($this->bedrijf === null) {
            $row = Database::fetchOne("SELECT * FROM company_settings WHERE id = 1");
            $this->bedrijf = $row ? [
                'naam'       => $row['company_name']  ?? '',
                'rechtsvorm' => $row['legal_form']     ?? '',
                'adres'      => $row['address']        ?? '',
                'postcode'   => $row['postal_code']    ?? '',
                'stad'       => $row['city']           ?? '',
                'tel'        => $row['phone']          ?? '',
                'email'      => $row['email']          ?? '',
                'btw'        => $row['vat_number']     ?? '',
                'iban'       => $row['iban']           ?? '',
            ] : [
                'naam' => '', 'rechtsvorm' => '', 'adres' => '', 'postcode' => '',
                'stad' => '', 'tel' => '', 'email' => '', 'btw' => '', 'iban' => '',
            ];
        }
        return $this->bedrijf;
    }

    private function buildText(string $klantNaam, string $voertuig, string $nummerplaat, string $keuringsDatum, int $daysUntil): string
    {
        $dagLabel = $daysUntil === 1 ? '1 dag' : "{$daysUntil} dagen";
        $b = $this->getBedrijf();

        return "Geachte {$klantNaam},

We willen u er vriendelijk aan herinneren dat de technische keuring van uw voertuig binnenkort vervalt.

Voertuig:      {$voertuig}
Nummerplaat:   {$nummerplaat}
Keuringsdatum: {$keuringsDatum}
Nog {$dagLabel} geldig

Het is belangrijk om uw keuring tijdig te vernieuwen om boetes te vermijden en veilig op de weg te blijven.

Wilt u een afspraak maken? Neem dan gerust contact met ons op:
- Telefonisch: {$b['tel']}
- Per e-mail:  {$b['email']}
- Langskomen:  {$b['adres']}, {$b['postcode']} {$b['stad']}

Wij helpen u graag met de voorbereiding van uw keuring!

Met vriendelijke groeten,
{$b['naam']}
{$b['adres']}, {$b['postcode']} {$b['stad']}
Tel: {$b['tel']} | {$b['email']}
BTW: {$b['btw']} | IBAN: {$b['iban']}";
    }

    private function buildHtml(string $klantNaam, string $voertuig, string $nummerplaat, string $keuringsDatum, int $daysUntil): string
    {
        $dagLabel    = $daysUntil === 1 ? '1 dag' : "{$daysUntil} dagen";
        $urgentColor = $daysUntil <= 14 ? '#EF4444' : '#F59E0B';
        $urgentLabel = $daysUntil <= 14 ? 'Dringend!' : 'Binnenkort';
        $b           = $this->getBedrijf();

        return <<<HTML
<!DOCTYPE html>
<html lang="nl">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0"></head>
<body style="margin:0;padding:0;background:#F1F5F9;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;">
<table width="100%" cellpadding="0" cellspacing="0" style="background:#F1F5F9;padding:20px;">
<tr><td align="center">
<table width="600" cellpadding="0" cellspacing="0" style="background:white;border-radius:12px;overflow:hidden;box-shadow:0 2px 8px rgba(0,0,0,0.08);">
<tr><td style="background:#1E40AF;padding:30px 40px;text-align:center;">
  <h1 style="margin:0;color:white;font-size:22px;">{$b['naam']}</h1>
  <p style="margin:8px 0 0;color:#93C5FD;font-size:14px;">Keuring Herinnering</p>
</td></tr>
<tr><td style="padding:24px 40px 0;text-align:center;">
  <span style="display:inline-block;background:{$urgentColor};color:white;padding:6px 16px;border-radius:20px;font-size:13px;font-weight:600;">{$urgentLabel} &mdash; nog {$dagLabel}</span>
</td></tr>
<tr><td style="padding:24px 40px;">
  <p style="font-size:15px;color:#334155;">Geachte {$klantNaam},</p>
  <p style="font-size:15px;color:#334155;">De technische keuring van uw voertuig vervalt binnenkort.</p>
  <table width="100%" style="background:#F8FAFC;border:1px solid #E2E8F0;border-radius:8px;margin:16px 0;" cellpadding="12" cellspacing="0">
    <tr><td style="border-bottom:1px solid #E2E8F0;"><strong style="color:#64748B;font-size:12px;">VOERTUIG</strong><br><span style="color:#1E293B;">{$voertuig}</span></td></tr>
    <tr><td style="border-bottom:1px solid #E2E8F0;"><strong style="color:#64748B;font-size:12px;">NUMMERPLAAT</strong><br><span style="color:#1E293B;font-weight:600;">{$nummerplaat}</span></td></tr>
    <tr><td><strong style="color:#64748B;font-size:12px;">KEURING VERVALT OP</strong><br><span style="color:{$urgentColor};font-weight:700;">{$keuringsDatum}</span></td></tr>
  </table>
  <p style="font-size:14px;color:#334155;">Neem contact op: Tel {$b['tel']} | {$b['email']}</p>
</td></tr>
<tr><td style="background:#F8FAFC;padding:16px 40px;border-top:1px solid #E2E8F0;text-align:center;">
  <p style="margin:0;color:#64748B;font-size:13px;">Met vriendelijke groeten &mdash; {$b['naam']}</p>
  <p style="margin:4px 0 0;color:#94A3B8;font-size:11px;">BTW: {$b['btw']} | IBAN: {$b['iban']}</p>
</td></tr>
</table>
</td></tr></table>
</body></html>
HTML;
    }

    protected function logNotification(string $email, string $eventType, string $subject, string $body, string $refType, int $refId): int
    {
        Database::execute("
            INSERT INTO notifications_log (recipient_email, event_type, subject, body, channel, status, reference_type, reference_id)
            VALUES (?, ?, ?, ?, 'EMAIL', 'PENDING', ?, ?)
        ", [$email, $eventType, $subject, $body, $refType, $refId]);

        return (int) Database::lastInsertId();
    }

    protected function updateStatus(int $logId, string $status, ?string $error): void
    {
        $sentAt   = in_array($status, ['SENT', 'DELIVERED']) ? date('Y-m-d H:i:s') : null;
        $errorMsg = $error ? substr($error, 0, 512) : null;

        Database::execute("
            UPDATE notifications_log
            SET status = ?, error_message = ?, sent_at = ?, updated_at = NOW()
            WHERE id = ?
        ", [$status, $errorMsg, $sentAt, $logId]);
    }
}
