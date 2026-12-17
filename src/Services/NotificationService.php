<?php

declare(strict_types=1);

namespace GaragePro\Services;

use GaragePro\Core\Database;
use GaragePro\Core\Service;
use GaragePro\Services\KeuringReminderService;

/**
 * NotificationService — Automated email notifications via Gmail
 *
 * 1) Keuring reminder: 1 maand voor keuring vervalt → mail naar klant
 * 2) Werkorder status updates: mail bij statuswijziging
 *
 * Logs alles naar notifications_log tabel.
 */
class NotificationService extends Service
{
    private GmailService $gmail;
    private KeuringReminderService $keuringReminder;

    /** User ID met Gmail tokens (admin-account) */
    private int $gmailUserId;

    /** Bedrijfsgegevens — geladen vanuit company_settings tabel */
    private ?array $bedrijf = null;

    public function __construct(int $gmailUserId = 2)
    {
        parent::__construct();
        $this->gmail           = new GmailService();
        $this->gmailUserId     = $gmailUserId;
        $this->keuringReminder = new KeuringReminderService($gmailUserId);
    }

    /**
     * Laad bedrijfsgegevens uit de database (cached per request).
     */
    private function getBedrijf(): array
    {
        if ($this->bedrijf === null) {
            $row = Database::fetchOne("SELECT * FROM company_settings WHERE id = 1");
            if ($row) {
                $this->bedrijf = [
                    'naam'       => $row['company_name'] ?? '',
                    'rechtsvorm' => $row['legal_form'] ?? '',
                    'adres'      => $row['address'] ?? '',
                    'postcode'   => $row['postal_code'] ?? '',
                    'stad'       => $row['city'] ?? '',
                    'tel'        => $row['phone'] ?? '',
                    'email'      => $row['email'] ?? '',
                    'btw'        => $row['vat_number'] ?? '',
                    'iban'       => $row['iban'] ?? '',
                ];
            } else {
                // Fallback als tabel nog niet bestaat of leeg is
                $this->bedrijf = [
                    'naam' => '', 'rechtsvorm' => '', 'adres' => '',
                    'postcode' => '', 'stad' => '', 'tel' => '',
                    'email' => '', 'btw' => '', 'iban' => '',
                ];
                $this->logger->warning('company_settings tabel is leeg — voer migration_v11 uit');
            }
        }
        return $this->bedrijf;
    }

    // ========================================================================
    // 1) KEURING REMINDERS — 1 maand voor vervaldatum
    // ========================================================================

    /**
     * @return array{sent: int, skipped: int, errors: int, details: array}
     */
    public function processReminders(): array
    {
        return $this->keuringReminder->processReminders();
    }

    /**
     * @deprecated Delegeert naar KeuringReminderService::processReminders()
     *
     * @return array{sent: int, skipped: int, errors: int, details: array}
     */
    public function processKeuringReminders(): array
    {
        return $this->processReminders();
    }

    /** @internal Legacy implementatie aanwezig maar nu gedelegeerd — zie KeuringReminderService */
    private function _legacyProcessKeuringReminders(): array
    {
        $stats = ['sent' => 0, 'skipped' => 0, 'errors' => 0, 'details' => []];

        $vehicles = Database::fetchAll("
            SELECT
                v.id AS vehicle_id,
                v.license_plate,
                v.make,
                v.model,
                v.keurings_datum,
                c.id AS customer_id,
                c.name AS customer_name,
                c.first_name AS customer_first_name,
                c.email AS customer_email
            FROM vehicles v
            JOIN customers c ON v.customer_id = c.id
            WHERE v.keurings_datum IS NOT NULL
              AND v.keurings_datum BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
              AND v.is_active = 1
              AND c.is_active = 1
              AND c.email IS NOT NULL
              AND c.email != ''
        ");

        if (!$vehicles) {
            $this->logInfo('Keuring reminders: geen voertuigen gevonden');
            return $stats;
        }

        foreach ($vehicles as $vehicle) {
            // Check of we al een herinnering stuurden voor deze keuringsdatum
            $alreadySent = Database::fetchOne("
                SELECT id FROM notifications_log
                WHERE event_type = 'keuring_reminder'
                  AND reference_type = 'vehicle'
                  AND reference_id = ?
                  AND subject LIKE ?
                  AND status IN ('SENT', 'DELIVERED')
            ", [
                $vehicle['vehicle_id'],
                '%' . $vehicle['keurings_datum'] . '%',
            ]);

            if ($alreadySent) {
                $stats['skipped']++;
                continue;
            }

            $daysUntil = max(0, (int) ((strtotime($vehicle['keurings_datum']) - time()) / 86400) + 1);
            $voertuigNaam = trim($vehicle['make'] . ' ' . $vehicle['model']);
            $klantNaam = trim(($vehicle['customer_first_name'] ?? '') . ' ' . $vehicle['customer_name']);

            $subject = "Herinnering: Keuring {$vehicle['license_plate']} vervalt op {$vehicle['keurings_datum']}";
            $body = $this->buildKeuringText($klantNaam, $voertuigNaam, $vehicle['license_plate'], $vehicle['keurings_datum'], $daysUntil);
            $html = $this->buildKeuringHtml($klantNaam, $voertuigNaam, $vehicle['license_plate'], $vehicle['keurings_datum'], $daysUntil);

            $logId = $this->logNotification($vehicle['customer_email'], 'keuring_reminder', $subject, $body, 'vehicle', (int) $vehicle['vehicle_id']);

            $result = $this->gmail->sendEmail($this->gmailUserId, $vehicle['customer_email'], $subject, $body, $html);

            if ($result['success']) {
                $this->updateNotificationStatus($logId, 'SENT', null);
                $stats['sent']++;
                $stats['details'][] = [
                    'to' => $vehicle['customer_email'],
                    'vehicle' => $vehicle['license_plate'],
                    'keuring_datum' => $vehicle['keurings_datum'],
                    'days_until' => $daysUntil,
                ];
                $this->logInfo("Keuring reminder verstuurd", ['to' => $vehicle['customer_email'], 'vehicle' => $vehicle['license_plate']]);
            } else {
                $this->updateNotificationStatus($logId, 'FAILED', $result['error'] ?? 'Unknown error');
                $stats['errors']++;
                $this->logError("Keuring reminder mislukt", ['to' => $vehicle['customer_email'], 'error' => $result['error'] ?? '']);
            }
        }

        return $stats;
    }

    // ========================================================================
    // 2) WERKORDER STATUS UPDATES
    // ========================================================================

    /**
     * Stuur status update email bij werkorder statuswijziging.
     *
     * @param int    $werkorderId  Werkorder ID
     * @param string $newStatus    Nieuwe status (DB enum)
     * @param string|null $oldStatus Vorige status (voor context)
     * @return array{success: bool, message?: string, error?: string}
     */
    public function sendWerkorderStatusEmail(int $werkorderId, string $newStatus, ?string $oldStatus = null): array
    {
        $wo = Database::fetchOne("
            SELECT
                w.id, w.workorder_number, w.customer_id, w.customer_name,
                w.vehicle_info, w.description, w.status,
                w.planned_date, w.expected_completion,
                c.name AS cust_name, c.first_name AS cust_first_name, c.email AS cust_email
            FROM workorders w
            LEFT JOIN customers c ON w.customer_id = c.id
            WHERE w.id = ?
        ", [$werkorderId]);

        if (!$wo) {
            return ['success' => false, 'error' => "Werkorder {$werkorderId} niet gevonden"];
        }
        if (empty($wo['cust_email'])) {
            return ['success' => false, 'error' => "Geen email adres voor klant van werkorder {$wo['workorder_number']}"];
        }

        $klantNaam = trim(($wo['cust_first_name'] ?? '') . ' ' . ($wo['cust_name'] ?? $wo['customer_name'] ?? ''));
        $statusLabel = $this->statusLabel($newStatus);

        $subject = "Werkorder {$wo['workorder_number']} — {$statusLabel}";
        $body = $this->buildWerkorderText($klantNaam, $wo['workorder_number'], $wo['vehicle_info'] ?? '', $newStatus, $statusLabel, $wo['expected_completion'] ?? null);
        $html = $this->buildWerkorderHtml($klantNaam, $wo['workorder_number'], $wo['vehicle_info'] ?? '', $newStatus, $statusLabel, $wo['expected_completion'] ?? null);

        $logId = $this->logNotification($wo['cust_email'], 'werkorder_status', $subject, $body, 'workorder', $werkorderId);

        $result = $this->gmail->sendEmail($this->gmailUserId, $wo['cust_email'], $subject, $body, $html);

        if ($result['success']) {
            $this->updateNotificationStatus($logId, 'SENT', null);
            $this->logInfo("Werkorder status email verstuurd", ['werkorder' => $wo['workorder_number'], 'to' => $wo['cust_email'], 'status' => $newStatus]);
            return ['success' => true, 'message' => "Status email verstuurd naar {$wo['cust_email']}"];
        }

        $this->updateNotificationStatus($logId, 'FAILED', $result['error'] ?? 'Unknown');
        return ['success' => false, 'error' => $result['error'] ?? 'Verzenden mislukt'];
    }

    // ========================================================================
    // KEURING EMAIL TEMPLATES
    // ========================================================================

    private function buildKeuringText(string $klantNaam, string $voertuig, string $nummerplaat, string $keuringsDatum, int $daysUntil): string
    {
        $dagLabel = $daysUntil === 1 ? '1 dag' : "{$daysUntil} dagen";
        $b = $this->getBedrijf();

        return "Geachte {$klantNaam},

We willen u er vriendelijk aan herinneren dat de technische keuring van uw voertuig binnenkort vervalt.

Voertuig: {$voertuig}
Nummerplaat: {$nummerplaat}
Keuringsdatum: {$keuringsDatum}
Nog {$dagLabel} geldig

Het is belangrijk om uw keuring tijdig te vernieuwen om boetes te vermijden en veilig op de weg te blijven.

Wilt u een afspraak maken? Neem dan gerust contact met ons op:
- Telefonisch: {$b['tel']}
- Per e-mail: {$b['email']}
- Langskomen: {$b['adres']}, {$b['postcode']} {$b['stad']}

Wij helpen u graag met de voorbereiding van uw keuring!

Met vriendelijke groeten,
{$b['naam']}
{$b['adres']}, {$b['postcode']} {$b['stad']}
Tel: {$b['tel']}
{$b['email']}
BTW: {$b['btw']}
IBAN: {$b['iban']}

---
U ontvangt deze e-mail omdat uw voertuig geregistreerd staat bij {$b['naam']}.
Wilt u geen herinneringen meer ontvangen? Neem contact op via {$b['email']} of {$b['tel']} om uw voorkeuren aan te passen.
Privacybeleid: Wij verwerken uw gegevens conform de AVG/GDPR. U heeft recht op inzage, correctie en verwijdering van uw persoonsgegevens.";
    }

    private function buildKeuringHtml(string $klantNaam, string $voertuig, string $nummerplaat, string $keuringsDatum, int $daysUntil): string
    {
        $dagLabel = $daysUntil === 1 ? '1 dag' : "{$daysUntil} dagen";
        $urgentColor = $daysUntil <= 14 ? '#EF4444' : '#F59E0B';
        $urgentLabel = $daysUntil <= 14 ? 'Dringend!' : 'Binnenkort';
        $b = $this->getBedrijf();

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
  <p style="font-size:15px;color:#334155;line-height:1.6;">Geachte {$klantNaam},</p>
  <p style="font-size:15px;color:#334155;line-height:1.6;">We willen u er vriendelijk aan herinneren dat de <strong>technische keuring</strong> van uw voertuig binnenkort vervalt.</p>
  <table width="100%" style="background:#F8FAFC;border:1px solid #E2E8F0;border-radius:8px;margin:16px 0;" cellpadding="12" cellspacing="0">
    <tr><td style="border-bottom:1px solid #E2E8F0;"><strong style="color:#64748B;font-size:12px;">VOERTUIG</strong><br><span style="color:#1E293B;font-size:15px;">{$voertuig}</span></td></tr>
    <tr><td style="border-bottom:1px solid #E2E8F0;"><strong style="color:#64748B;font-size:12px;">NUMMERPLAAT</strong><br><span style="color:#1E293B;font-size:15px;font-weight:600;">{$nummerplaat}</span></td></tr>
    <tr><td><strong style="color:#64748B;font-size:12px;">KEURING VERVALT OP</strong><br><span style="color:{$urgentColor};font-size:15px;font-weight:700;">{$keuringsDatum}</span></td></tr>
  </table>
  <p style="font-size:15px;color:#334155;line-height:1.6;">Het is belangrijk om uw keuring tijdig te vernieuwen om boetes te vermijden en veilig op de weg te blijven.</p>
  <p style="font-size:15px;color:#334155;line-height:1.6;"><strong>Wilt u een afspraak maken?</strong> Neem dan gerust contact met ons op:</p>
  <table cellpadding="4" cellspacing="0" style="margin:12px 0;">
    <tr><td style="color:#334155;font-size:14px;">Tel: {$b['tel']}</td></tr>
    <tr><td style="color:#334155;font-size:14px;">Email: {$b['email']}</td></tr>
    <tr><td style="color:#334155;font-size:14px;">Adres: {$b['adres']}, {$b['postcode']} {$b['stad']}</td></tr>
  </table>
  <p style="font-size:15px;color:#334155;line-height:1.6;">Wij helpen u graag met de voorbereiding van uw keuring!</p>
</td></tr>
<tr><td style="background:#F8FAFC;padding:20px 40px;border-top:1px solid #E2E8F0;text-align:center;">
  <p style="margin:0;color:#64748B;font-size:13px;">Met vriendelijke groeten,</p>
  <p style="margin:4px 0 0;color:#1E293B;font-size:14px;font-weight:600;">{$b['naam']}</p>
  <p style="margin:4px 0 0;color:#94A3B8;font-size:12px;">{$b['adres']}, {$b['postcode']} {$b['stad']} | Tel: {$b['tel']}</p>
  <p style="margin:4px 0 0;color:#94A3B8;font-size:12px;">BTW: {$b['btw']} | IBAN: {$b['iban']}</p>
</td></tr>
</table>
<table width="600" cellpadding="0" cellspacing="0" style="margin-top:8px;">
<tr><td style="padding:12px 40px;text-align:center;">
  <p style="margin:0;color:#94A3B8;font-size:11px;line-height:1.5;">U ontvangt deze e-mail omdat uw voertuig geregistreerd staat bij {$b['naam']}.<br>
  Wilt u geen herinneringen meer ontvangen? Neem contact op via <a href="mailto:{$b['email']}" style="color:#94A3B8;">{$b['email']}</a> of bel {$b['tel']}.<br>
  Wij verwerken uw gegevens conform de AVG/GDPR. U heeft recht op inzage, correctie en verwijdering van uw persoonsgegevens.</p>
</td></tr></table>
</td></tr></table>
</body></html>
HTML;
    }

    // ========================================================================
    // WERKORDER STATUS EMAIL TEMPLATES
    // ========================================================================

    private function buildWerkorderText(string $klantNaam, string $werkorderNr, string $voertuigInfo, string $status, string $statusLabel, ?string $verwachteOplevering): string
    {
        $statusMsg = $this->statusMessage($status);
        $oplevering = $verwachteOplevering ? "\nVerwachte oplevering: {$verwachteOplevering}" : '';
        $b = $this->getBedrijf();

        return "Geachte {$klantNaam},

Wij informeren u over de stand van zaken van uw werkorder.

Werkorder: {$werkorderNr}
Voertuig: {$voertuigInfo}
Status: {$statusLabel}{$oplevering}

{$statusMsg}

Heeft u vragen over uw werkorder? Neem gerust contact met ons op.

Met vriendelijke groeten,
{$b['naam']}
{$b['adres']}, {$b['postcode']} {$b['stad']}
Tel: {$b['tel']}
{$b['email']}
BTW: {$b['btw']}
IBAN: {$b['iban']}

---
U ontvangt deze e-mail omdat er een werkorder op uw naam staat bij {$b['naam']}.
Wilt u geen statusupdates meer ontvangen? Neem contact op via {$b['email']} of {$b['tel']} om uw voorkeuren aan te passen.
Privacybeleid: Wij verwerken uw gegevens conform de AVG/GDPR. U heeft recht op inzage, correctie en verwijdering van uw persoonsgegevens.";
    }

    private function buildWerkorderHtml(string $klantNaam, string $werkorderNr, string $voertuigInfo, string $status, string $statusLabel, ?string $verwachteOplevering): string
    {
        $statusMsg = $this->statusMessage($status);
        $statusColor = $this->statusColor($status);
        $statusIcon = $this->statusIcon($status);
        $b = $this->getBedrijf();
        $opleveringRow = $verwachteOplevering
            ? "<tr><td><strong style=\"color:#64748B;font-size:12px;\">VERWACHTE OPLEVERING</strong><br><span style=\"color:#1E293B;font-size:15px;\">{$verwachteOplevering}</span></td></tr>"
            : '';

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
  <p style="margin:8px 0 0;color:#93C5FD;font-size:14px;">Werkorder Update</p>
</td></tr>
<tr><td style="padding:24px 40px 0;text-align:center;">
  <span style="display:inline-block;background:{$statusColor};color:white;padding:8px 20px;border-radius:20px;font-size:14px;font-weight:600;">{$statusIcon} {$statusLabel}</span>
</td></tr>
<tr><td style="padding:24px 40px;">
  <p style="font-size:15px;color:#334155;line-height:1.6;">Geachte {$klantNaam},</p>
  <p style="font-size:15px;color:#334155;line-height:1.6;">Wij informeren u over de stand van zaken van uw werkorder.</p>
  <table width="100%" style="background:#F8FAFC;border:1px solid #E2E8F0;border-radius:8px;margin:16px 0;" cellpadding="12" cellspacing="0">
    <tr><td style="border-bottom:1px solid #E2E8F0;"><strong style="color:#64748B;font-size:12px;">WERKORDER</strong><br><span style="color:#1E293B;font-size:15px;font-weight:600;">{$werkorderNr}</span></td></tr>
    <tr><td style="border-bottom:1px solid #E2E8F0;"><strong style="color:#64748B;font-size:12px;">VOERTUIG</strong><br><span style="color:#1E293B;font-size:15px;">{$voertuigInfo}</span></td></tr>
    <tr><td style="border-bottom:1px solid #E2E8F0;"><strong style="color:#64748B;font-size:12px;">STATUS</strong><br><span style="color:{$statusColor};font-size:15px;font-weight:700;">{$statusIcon} {$statusLabel}</span></td></tr>
    {$opleveringRow}
  </table>
  <p style="font-size:15px;color:#334155;line-height:1.6;">{$statusMsg}</p>
  <p style="font-size:15px;color:#334155;line-height:1.6;">Heeft u vragen? Neem gerust contact met ons op:</p>
  <table cellpadding="4" cellspacing="0" style="margin:12px 0;">
    <tr><td style="color:#334155;font-size:14px;">Tel: {$b['tel']}</td></tr>
    <tr><td style="color:#334155;font-size:14px;">Email: {$b['email']}</td></tr>
  </table>
</td></tr>
<tr><td style="background:#F8FAFC;padding:20px 40px;border-top:1px solid #E2E8F0;text-align:center;">
  <p style="margin:0;color:#64748B;font-size:13px;">Met vriendelijke groeten,</p>
  <p style="margin:4px 0 0;color:#1E293B;font-size:14px;font-weight:600;">{$b['naam']}</p>
  <p style="margin:4px 0 0;color:#94A3B8;font-size:12px;">{$b['adres']}, {$b['postcode']} {$b['stad']} | Tel: {$b['tel']}</p>
  <p style="margin:4px 0 0;color:#94A3B8;font-size:12px;">BTW: {$b['btw']} | IBAN: {$b['iban']}</p>
</td></tr>
</table>
<table width="600" cellpadding="0" cellspacing="0" style="margin-top:8px;">
<tr><td style="padding:12px 40px;text-align:center;">
  <p style="margin:0;color:#94A3B8;font-size:11px;line-height:1.5;">U ontvangt deze e-mail omdat er een werkorder op uw naam staat bij {$b['naam']}.<br>
  Wilt u geen statusupdates meer ontvangen? Neem contact op via <a href="mailto:{$b['email']}" style="color:#94A3B8;">{$b['email']}</a> of bel {$b['tel']}.<br>
  Wij verwerken uw gegevens conform de AVG/GDPR. U heeft recht op inzage, correctie en verwijdering van uw persoonsgegevens.</p>
</td></tr></table>
</td></tr></table>
</body></html>
HTML;
    }

    // ========================================================================
    // HELPERS
    // ========================================================================

    private function statusLabel(string $s): string
    {
        return match ($s) {
            'OPEN'             => 'Nieuw',
            'IN_PROGRESS'      => 'In behandeling',
            'WAITING_PARTS'    => 'Wacht op onderdelen',
            'WAITING_APPROVAL' => 'Wacht op goedkeuring',
            'COMPLETED'        => 'Afgerond',
            'INVOICED'         => 'Gefactureerd',
            'CANCELLED'        => 'Geannuleerd',
            default            => $s,
        };
    }

    private function statusMessage(string $s): string
    {
        return match ($s) {
            'OPEN'             => 'Uw werkorder is geregistreerd en staat in de planning. We nemen contact met u op zodra we starten.',
            'IN_PROGRESS'      => 'Goed nieuws! We zijn gestart met de werkzaamheden aan uw voertuig. We werken er hard aan om alles zo snel mogelijk af te ronden.',
            'WAITING_PARTS'    => 'We hebben een onderdeel moeten bestellen bij onze leverancier. De verwachte levertijd is 2-5 werkdagen. We houden u op de hoogte zodra alles binnen is.',
            'WAITING_APPROVAL' => 'We hebben uw goedkeuring nodig om verder te gaan met de werkzaamheden. Neem contact met ons op om de details te bespreken.',
            'COMPLETED'        => 'Uw voertuig is klaar! U kunt het komen ophalen tijdens onze openingsuren. Vergeet uw sleutels niet mee te brengen.',
            'INVOICED'         => 'De werkzaamheden zijn afgerond en de factuur is opgemaakt. U vindt de factuur in een apart bericht.',
            'CANCELLED'        => 'De werkorder is geannuleerd. Neem contact met ons op als u vragen heeft.',
            default            => 'De status van uw werkorder is gewijzigd.',
        };
    }

    private function statusColor(string $s): string
    {
        return match ($s) {
            'OPEN' => '#3B82F6', 'IN_PROGRESS' => '#F59E0B', 'WAITING_PARTS' => '#8B5CF6',
            'WAITING_APPROVAL' => '#EC4899', 'COMPLETED' => '#10B981', 'INVOICED' => '#06B6D4',
            'CANCELLED' => '#EF4444', default => '#64748B',
        };
    }

    private function statusIcon(string $s): string
    {
        return match ($s) {
            'OPEN' => '&#128203;', 'IN_PROGRESS' => '&#128295;', 'WAITING_PARTS' => '&#128230;',
            'WAITING_APPROVAL' => '&#9995;', 'COMPLETED' => '&#9989;', 'INVOICED' => '&#128196;',
            'CANCELLED' => '&#10060;', default => '&#128204;',
        };
    }

    private function logNotification(string $email, string $eventType, string $subject, string $body, string $refType, int $refId): int
    {
        Database::execute("
            INSERT INTO notifications_log (recipient_email, event_type, subject, body, channel, status, reference_type, reference_id)
            VALUES (?, ?, ?, ?, 'EMAIL', 'PENDING', ?, ?)
        ", [$email, $eventType, $subject, $body, $refType, $refId]);

        return (int) Database::lastInsertId();
    }

    private function updateNotificationStatus(int $logId, string $status, ?string $error = null): void
    {
        $sentAt = in_array($status, ['SENT', 'DELIVERED']) ? date('Y-m-d H:i:s') : null;
        $errorMsg = $error ? substr($error, 0, 512) : null;

        Database::execute("
            UPDATE notifications_log SET status = ?, error_message = ?, sent_at = ?, updated_at = NOW() WHERE id = ?
        ", [$status, $errorMsg, $sentAt, $logId]);
    }

    /**
     * Notificatie-history opvragen voor een entity
     */
    public function getNotificationHistory(string $refType, int $refId, int $limit = 20): array
    {
        return Database::fetchAll("
            SELECT id, recipient_email, event_type, subject, status, error_message, sent_at, created_at
            FROM notifications_log
            WHERE reference_type = ? AND reference_id = ?
            ORDER BY created_at DESC
            LIMIT ?
        ", [$refType, $refId, $limit]) ?: [];
    }

    // ========================================================================
    // WORKORDER REVISION EMAIL NOTIFICATIONS
    // ========================================================================

    /**
     * Send revision approval request email to customer.
     * Called when monteur discovers extra damage and creates a revision.
     */
    public function sendRevisionApprovalEmail(int $werkorderId, int $revisionId): array
    {
        $wo = Database::fetchOne("
            SELECT
                w.id, w.workorder_number, w.customer_id, w.customer_name,
                w.vehicle_info, w.description,
                c.name AS cust_name, c.first_name AS cust_first_name, c.email AS cust_email
            FROM workorders w
            LEFT JOIN customers c ON w.customer_id = c.id
            WHERE w.id = ?
        ", [$werkorderId]);

        if (!$wo) {
            return ['success' => false, 'error' => "Werkorder {$werkorderId} niet gevonden"];
        }
        if (empty($wo['cust_email'])) {
            return ['success' => false, 'error' => "Geen email adres voor klant"];
        }

        $revision = Database::fetchOne("
            SELECT * FROM workorder_revisions WHERE id = ?
        ", [$revisionId]);

        if (!$revision) {
            return ['success' => false, 'error' => "Revisie niet gevonden"];
        }

        $klantNaam = trim(($wo['cust_first_name'] ?? '') . ' ' . ($wo['cust_name'] ?? $wo['customer_name'] ?? ''));
        $b = $this->getBedrijf();

        $subject = "Goedkeuring vereist — Extra werkzaamheden werkorder {$wo['workorder_number']}";
        
        $body = "Geachte {$klantNaam},

Tijdens de reparatie van uw voertuig ({$wo['vehicle_info']}) hebben we aanvullende schade ontdekt die aandacht vereist.

Werkorder: {$wo['workorder_number']}
Revisie #{$revision['revision_number']}

Omschrijving extra werkzaamheden:
{$revision['description']}

Geschatte extra kosten: € " . number_format($revision['additional_cost_estimate'], 2, ',', '.') . "

Wij vragen uw goedkeuring om met deze extra werkzaamheden door te gaan. 
U kunt de revisie goedkeuren of afwijzen via het klantportaal, of neem contact met ons op.

Neem contact met ons op voor vragen:
- Telefonisch: {$b['tel']}
- Per e-mail: {$b['email']}

Met vriendelijke groeten,
{$b['naam']}
{$b['tel']}";

        $html = $this->buildRevisionApprovalHtml($klantNaam, $wo, $revision, $b);

        $logId = $this->logNotification($wo['cust_email'], 'revision_approval', $subject, $body, 'workorder', $werkorderId);

        $result = $this->gmail->sendEmail($this->gmailUserId, $wo['cust_email'], $subject, $body, $html);

        if ($result['success']) {
            $this->updateNotificationStatus($logId, 'SENT', null);
            $this->logInfo("Revision approval email sent", ['werkorder' => $wo['workorder_number'], 'revision' => $revisionId]);
            return ['success' => true, 'message' => "Goedkeuringsmail verstuurd naar {$wo['cust_email']}"];
        }

        $this->updateNotificationStatus($logId, 'FAILED', $result['error'] ?? 'Unknown');
        return ['success' => false, 'error' => $result['error'] ?? 'Verzenden mislukt'];
    }

    /**
     * Send notification to garage when customer approves revision.
     */
    public function sendRevisionApprovedEmail(int $werkorderId, int $revisionId): array
    {
        $wo = Database::fetchOne("
            SELECT w.*, c.name AS cust_name, c.email AS cust_email
            FROM workorders w
            LEFT JOIN customers c ON w.customer_id = c.id
            WHERE w.id = ?
        ", [$werkorderId]);

        if (!$wo) {
            return ['success' => false, 'error' => "Werkorder {$werkorderId} niet gevonden"];
        }

        $revision = Database::fetchOne("SELECT * FROM workorder_revisions WHERE id = ?", [$revisionId]);
        if (!$revision) {
            return ['success' => false, 'error' => "Revisie niet gevonden"];
        }

        $b = $this->getBedrijf();
        $subject = "Klant heeft revisie goedgekeurd — Werkorder {$wo['workorder_number']}";
        
        $body = "Goedkeuring ontvangen voor revisie #{$revision['revision_number']}

Werkorder: {$wo['workorder_number']}
Klant: {$wo['cust_name']}
Voertuig: {$wo['vehicle_info']}

Extra werkzaamheden:
{$revision['description']}

Kosten: € " . number_format($revision['additional_cost_estimate'], 2, ',', '.') . "

De werkorder kan nu worden voortgezet met de extra werkzaamheden.

---
{$b['naam']}";

        $logId = $this->logNotification($b['email'], 'revision_approved', $subject, $body, 'workorder', $werkorderId);
        $result = $this->gmail->sendEmail($this->gmailUserId, $b['email'], $subject, $body);

        if ($result['success']) {
            $this->updateNotificationStatus($logId, 'SENT', null);
            $this->logInfo("Revision approved notification sent", ['werkorder' => $wo['workorder_number'], 'revision' => $revisionId]);
            return ['success' => true];
        }

        $this->updateNotificationStatus($logId, 'FAILED', $result['error'] ?? 'Unknown');
        return ['success' => false, 'error' => $result['error'] ?? 'Verzenden mislukt'];
    }

    /**
     * Send notification to garage when customer rejects revision.
     */
    public function sendRevisionRejectedEmail(int $werkorderId, int $revisionId, string $reason): array
    {
        $wo = Database::fetchOne("
            SELECT w.*, c.name AS cust_name, c.email AS cust_email
            FROM workorders w
            LEFT JOIN customers c ON w.customer_id = c.id
            WHERE w.id = ?
        ", [$werkorderId]);

        if (!$wo) {
            return ['success' => false, 'error' => "Werkorder {$werkorderId} niet gevonden"];
        }

        $revision = Database::fetchOne("SELECT * FROM workorder_revisions WHERE id = ?", [$revisionId]);
        if (!$revision) {
            return ['success' => false, 'error' => "Revisie niet gevonden"];
        }

        $b = $this->getBedrijf();
        $subject = "Klant heeft revisie AFGEWEZEN — Werkorder {$wo['workorder_number']} — Actie vereist";
        
        $body = "De klant heeft revisie #{$revision['revision_number']} AFGEWEZEN

Werkorder: {$wo['workorder_number']}
Klant: {$wo['cust_name']}
Voertuig: {$wo['vehicle_info']}

Extra werkzaamheden (afgewezen):
{$revision['description']}

Kosten: € " . number_format($revision['additional_cost_estimate'], 2, ',', '.') . "

Reden van afwijzing:
{$reason}

ACTIE VEREIST: Neem contact op met de klant om alternatieven te bespreken.
Klant e-mail: {$wo['cust_email']}

---
{$b['naam']}";

        $logId = $this->logNotification($b['email'], 'revision_rejected', $subject, $body, 'workorder', $werkorderId);
        $result = $this->gmail->sendEmail($this->gmailUserId, $b['email'], $subject, $body);

        if ($result['success']) {
            $this->updateNotificationStatus($logId, 'SENT', null);
            $this->logInfo("Revision rejected notification sent", ['werkorder' => $wo['workorder_number'], 'revision' => $revisionId]);
            return ['success' => true];
        }

        $this->updateNotificationStatus($logId, 'FAILED', $result['error'] ?? 'Unknown');
        return ['success' => false, 'error' => $result['error'] ?? 'Verzenden mislukt'];
    }

    /**
     * Build HTML for revision approval email.
     */
    private function buildRevisionApprovalHtml(string $klantNaam, array $wo, array $revision, array $b): string
    {
        $amount = number_format($revision['additional_cost_estimate'], 2, ',', '.');
        
        return "<!DOCTYPE html>
<html>
<head>
    <meta charset='UTF-8'>
    <style>
        body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
        .container { max-width: 600px; margin: 0 auto; padding: 20px; }
        .header { background-color: #2c3e50; color: white; padding: 20px; text-align: center; }
        .content { background-color: #f9f9f9; padding: 20px; border: 1px solid #ddd; }
        .info-box { background-color: #fff; padding: 15px; margin: 15px 0; border-left: 4px solid #3498db; }
        .cost-box { background-color: #fffacd; padding: 15px; margin: 15px 0; border: 2px solid #ffd700; font-size: 1.2em; font-weight: bold; }
        .footer { margin-top: 20px; padding-top: 20px; border-top: 1px solid #ddd; font-size: 0.9em; color: #666; }
    </style>
</head>
<body>
    <div class='container'>
        <div class='header'>
            <h2>Goedkeuring Vereist</h2>
            <p>Extra werkzaamheden ontdekt</p>
        </div>
        <div class='content'>
            <p>Geachte {$klantNaam},</p>
            <p>Tijdens de reparatie van uw voertuig hebben we aanvullende schade ontdekt die aandacht vereist.</p>
            
            <div class='info-box'>
                <strong>Werkorder:</strong> {$wo['workorder_number']}<br>
                <strong>Voertuig:</strong> {$wo['vehicle_info']}<br>
                <strong>Revisie:</strong> #{$revision['revision_number']}
            </div>
            
            <div class='info-box'>
                <strong>Omschrijving extra werkzaamheden:</strong><br>
                {$revision['description']}
            </div>
            
            <div class='cost-box'>
                Geschatte extra kosten: € {$amount}
            </div>
            
            <p><strong>Wij vragen uw goedkeuring om met deze extra werkzaamheden door te gaan.</strong></p>
            <p>U kunt de revisie goedkeuren of afwijzen via het klantportaal, of neem contact met ons op.</p>
        </div>
        <div class='footer'>
            <p><strong>{$b['naam']}</strong><br>
            {$b['adres']}, {$b['postcode']} {$b['stad']}<br>
            Tel: {$b['tel']}<br>
            Email: {$b['email']}</p>
        </div>
    </div>
</body>
</html>";
    }
}

