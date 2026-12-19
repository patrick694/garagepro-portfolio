> **Historisch document (februari 2026).** Dit auditrapport beschrijft de toenmalige WordPress/legacy-opzet en is gearchiveerd; bevindingen en statussen zijn niet meer actueel. De huidige security-beslissingen staan in [`../SECURITY.md`](../SECURITY.md).

# Security Audit — garagepro.local
**Datum:** 2026-02-21 (initieel) · **Laatste update:** 2026-02-27

---

## Samenvatting

| Prioriteit | Bevinding | Status |
|---|---|---|
| KRITIEK | Docker port 8099 publiek bereikbaar | ✅ OPGELOST |
| KRITIEK | phpMyAdmin publiek toegankelijk | ✅ OPGELOST |
| KRITIEK | Geen firewall actief (UFW) | ✅ OPGELOST |
| KRITIEK | Exception message leakage in API (70 catch blocks) | ✅ OPGELOST (Fix #3, commit bf67167) |
| KRITIEK | Ontbrekende input validators (7 controllers) | ✅ OPGELOST (Fix #4, commit 6b90ae1) |
| HOOG | Backup .env op schijf | ✅ BEVEILIGD |
| HOOG | LIKE wildcard injection (15 patronen) | ✅ OPGELOST (Fix #5, commit 812ef67) |
| HOOG | Router: cron routes geblokkeerd door AuthMiddleware | ✅ OPGELOST (commit 32571b3) |
| MEDIUM | Geen mod_security | ✅ ACTIEF (security2_module geladen) |
| OK | .env niet web-toegankelijk | ✅ OK |
| OK | info.php niet toegankelijk | ✅ OK |
| OK | SSL/TLS via LetsEncrypt | ✅ OK |
| OK | Security headers (CSP, X-Frame, HSTS, XSS, Referrer) | ✅ OK |
| OK | Directory protections (src/, database/, config/, vendor/, logs/) | ✅ OK |

---

## Fix 1: Docker port 8099

VOOR: `"8099:80"` (publiek)  
NA: `"127.0.0.1:8099:80"` (alleen localhost)  
Commit: 9f08e28

## Fix 2: phpMyAdmin

Toegevoegd aan Apache config:

    <Directory /var/www/html/phpmyadmin>
        Require ip 127.0.0.1
        Require ip 192.168.0.0/24
        Require ip 94.111.2.169
    </Directory>

Externe toegang = HTTP 403 Forbidden.

## Fix 3: UFW Firewall

UFW geactiveerd met deny-all-incoming als default.
Toegelaten: SSH (22, 2223), HTTP (80), HTTPS (443), SMTP (25),
Minecraft (25565), Pterodactyl (21115-21119), AMP (8081 LAN-only).
GEBLOKKEERD: 8099 + alle andere poorten.

## Fix 4: Backup directories

chmod 750 op backup dirs (waren 755).
.env bestanden waren al root:root 600.

---

## Aanbevelingen (nog te doen)

1. ~~mod_security (WAF) installeren~~ — ✅ DONE (security2_module actief)
2. Fail2Ban: `apt install fail2ban`
3. ~~Apache security headers toevoegen~~ — ✅ DONE (CSP, X-Frame, HSTS, XSS, Referrer, Permissions-Policy in SSL vhost)
4. phpMyAdmin verplaatsen naar niet-standaard URL
5. Automatische security updates: `apt install unattended-upgrades`
6. Backup dirs verplaatsen: `mv /var/www/garagepro.backup-* /root/backups/`

---

## Deep Analysis Fixes (2026-02-27)

### Fix #3: Exception Message Leakage (KRITIEK)
- **Probleem:** 70+ catch blocks in 17 controllers lekten `$e->getMessage()` naar API consumers (stack traces, DB details)
- **Oplossing:** `handleInternalError()` toegevoegd aan `src/Core/Controller.php` — generiek 500 response zonder internals
- **Commit:** `bf67167`
- **Scope:** 31 bestanden, 136 insertions, 110 deletions

### Fix #4: Missing Input Validators (KRITIEK)
- **Probleem:** 7 van 15 ResourceController subclasses hadden geen validator — ongevalideerde data naar DB
- **Oplossing:** 7 nieuwe validators (CarHotel, Cashbook, Contract, Fleet, InvoiceLine, ReplacementVehicle, WorkorderLine) + `validateUpdate()` op 4 bestaande
- **Commit:** `6b90ae1`
- **Scope:** 12 bestanden, 612 insertions

### Fix #5: LIKE Wildcard Injection (HOOG)
- **Probleem:** 15 LIKE patronen zonder escaping in AutocompleteController, SearchController, GenericRepository, CodaService
- **Oplossing:** `SecurityHelper::escapeSqlLike()` op alle zoekpatronen
- **Commit:** `812ef67`
- **Scope:** 4 bestanden, 26 insertions

### Router Fix: Cron Routes Auth (HOOG)
- **Probleem:** Automation + Jobs routes niet in `publicRoutes` → AuthMiddleware blokkeerde X-Cron-Key requests met 401
- **Oplossing:** `/api/v1/automation/` en `/api/v1/jobs/` toegevoegd aan publicRoutes (eigen auth via `verifyCronOrAuth()`)
- **Commit:** `32571b3`
