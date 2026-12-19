# Security decisions

Living record of the deliberate security trade-offs in GaragePro.
The February 2026 audit reports are archived under `docs/archive/`
(historical, pre-dating the current Docker/PHP stack); this file
records the decisions that remain true after the later hardening
rounds, including the December 2026 hardcore round (migration v45).

## Token storage: localStorage (accepted trade-off)

The SPA keeps the access token (1 hour) and the rotating refresh
token in `localStorage` (`auth_token` / `refresh_token`). The
customer portal keeps its token and customer profile only in
`sessionStorage` (gone when the tab/browser closes; older
`localStorage` copies are wiped on load). Keeping the staff access
token only in memory was evaluated and rejected for now: a reload
would lose the session unless the refresh token stays readable
from JS anyway, so it would not remove the XSS-exfiltration risk
while breaking reload/multi-tab behaviour. This is a conscious
choice, not an oversight:

- The frontend is a static vanilla-JS SPA served from the same
  origin as the API; there is no server-side session layer to hang
  an `HttpOnly` cookie on without adding CSRF machinery.
- The XSS surface that would make localStorage dangerous is kept
  small on purpose: strict CSP (`script-src 'self'; style-src
  'self'`, no `unsafe-inline`, no CDN — Chart.js/Tailwind vendored),
  systematic output escaping, and an action allowlist for
  `data-action-*` handlers.
- Refresh tokens rotate on every use with reuse detection: a stolen
  refresh token that is replayed after the legitimate client
  refreshed revokes the whole token family. Password/role/active
  changes revoke all refresh tokens for that user.
- Rate limiting on login/refresh/2FA/portal is fail-closed: if the
  limiter's storage is unavailable, auth refuses instead of allowing
  unbounded brute force.

Revisit if a server-rendered session or a BFF layer is ever added;
until then, do not "fix" this by moving tokens to cookies without
also adding CSRF protection.

## Public payment links: fragment + POST

Payment links are `/betaal#token=… The fragment is never sent to
the server, so the token stays out of access logs, proxies and
`Referer` headers. The payment page sends the token in a POST body
(`POST /api/v1/public/payment {token}`), so it also stays out of
the API request line and access logs. The older query/path forms
and `GET /public/payment/{token}` still work so previously sent
links keep working, but new links never use them. The public
payment endpoint returns only what is needed to pay (amount,
structured communication, EPC payload, company name) — no customer
PII — and links can be revoked; a fully paid invoice reports
`amount_due: 0`.

## Demo mode (`DEMO_MODE`): deny by default

The public demo login is known, so the demo stack runs with
`DEMO_MODE=true` (`docker-compose.demo.yml`). Enforcement is
server-side in the router and **deny-by-default**: a mutation is
blocked with `403` + code `DEMO_MODE` unless its route template is
explicitly allowlisted as safe local garage flow (customers, work
orders, invoices, planning, … with fictional data). User
management (including registration), 2FA changes, backup/restore,
migrations, credential/IBAN settings, integrations, automation
and outgoing mail are therefore blocked, as are sensitive GETs
(backup, credentials, exports, audit log, integration settings).
Matching is on the route template, so `/invoices/1abc/send` counts
as invoice 1 and cannot slip past a numeric pattern. A new route
is blocked in the demo until classified; a matrix test enforces
that every route is classified. Cron does not run at all in the
demo container (the entrypoint skips it), and the demo database
plus visitor volumes (uploads/backups/logs) reset daily. The
frontend demo banner/disabled actions, driven by `demo_mode: bool`
on `GET /auth/me` / `GET /health/ping`, are presentation only.

Never enable `DEMO_MODE` on a real deployment, and never run the
public demo without it.

## Production deployment (`docker-compose.prod.yml`)

Real deployments use `docker-compose.prod.yml` with
`.env.prod` (template: `.env.prod.example`, mode `600`):
`APP_ENV=production`, `DEMO_MODE=false`, required secrets have
no defaults (compose refuses to start without them, BootGuard
refuses demo/placeholder or short values), and the app binds
only `127.0.0.1:${APP_PORT:-8080}` — put a TLS reverse proxy in
front. There are no demo ports and no demo secrets to fall back
to.

The database initialises seed-free from
`database/prod_init.sql` (GP-001, generated from
`database/docker_init.sql` by `tools/build_prod_init.py` with the
demo-seed blocks stripped): schema plus necessary reference data
only — no demo customers/vehicles/work orders/invoices and no
demo admin account. Dev and the public demo keep using
`docker_init.sql` with the fictional seed.

Mandatory first-boot checklist:

1. **Set `TRUSTED_PROXIES` correctly before exposing the app.**
   Leave it empty when the app is reached directly; only list the
   exact IP/CIDR of your reverse proxy when one really sits in
   front of it. A too-wide value lets clients spoof
   `X-Forwarded-For` and defeats the login rate limits and audit
   IPs; a missing value behind a proxy makes every client share
   the proxy IP, so logins throttle each other (shared lockout).
   `TRUST_CLOUDFLARE=true` only when Cloudflare is the sole
   ingress. After deploying, verify the logs/rate limiting see
   the real client IP. New passwords everywhere (staff, first
   admin, customer portal) must satisfy the password policy:
   at least 12 characters with an uppercase letter and a digit.
2. Login with the public demo password is blocked fail-closed
   in real production (`403 DEMO_CREDENTIALS_BLOCKED`), even
   before the admin is changed. Dev and the public demo
   (`DEMO_MODE=true`) keep working with the demo login.
3. Create the first admin on the server (only possible while no
   user exists yet; refused in `DEMO_MODE`):
   `docker compose --env-file .env.prod -f docker-compose.prod.yml -p garagepro-prod exec app php bin/create-admin.php admin@voorbeeld.be "Naam"`.
   It asks for a temporary password (password policy: min. 12
   characters with an uppercase letter and a digit, never the
   demo password) and stores the account with
   `must_change_password=1`. Further accounts are created via the
   UI, not via this command.
4. Log in with the temporary password: the session is
   restricted (short token, no refresh token; only
   `GET /auth/me` and `POST /auth/change-password` are allowed,
   everything else returns `403 PASSWORD_CHANGE_REQUIRED`)
   until the password is changed, then log in again normally.
   The same restricted flow applies to any account an admin
   creates or resets (temporary password = must-change), and
   refresh tokens are refused while the flag is set.
5. Fill in the company settings (Settings screen; the seed-free
   install starts with empty defaults), run any pending
   migrations (`bin/migrate.php`, watch `migrations_pending` on
   `/health/ping`), and arrange the encrypted offsite backup copy
   described below before entering real data.

## Client IP and Cloudflare

`X-Forwarded-For` is only honoured from `TRUSTED_PROXIES`.
`CF-Connecting-IP` is only honoured with `TRUST_CLOUDFLARE=true`
**and** a trusted proxy hop; the demo sets it to `false` (it sits
behind Tailscale Funnel, not Cloudflare), so a spoofed
`CF-Connecting-IP` header there changes nothing. Only enable
Cloudflare trust when Cloudflare really is the only ingress.

## Backups: step-up, checksum, operator duties

Backup export and restore are step-up actions: an admin token
alone is not enough, the current password is required
(`POST /api/v1/backup {current_password}`, restore likewise),
rate-limited fail-closed. Exports carry a SHA-256 `checksum` over
tables + uploads manifest and `row_counts`; restore verifies the
checksum before changing anything (legacy backups without one
still restore, without corruption detection). The checksum is
integrity, not a signature — whoever can edit the file can
recompute it. The scheduled mysqldump backup writes a
`.sql.gz` (mode `0600`) plus a `.sha256` sidecar in the
`backups` volume, rotated after 30 days. It really runs daily:
the 07:00 cron calls `POST /automation/run`, whose `runAll`
includes `processBackup()` as a task and reports it under
`tasks.backup` (failures count in `total_errors`). In
`DEMO_MODE` that task is honestly skipped with a reason
(`skipped: true`, not an error) — backups are blocked there and
the daily demo reset would wipe them anyway. Cron does not run
in the demo container at all, so this only matters if `runAll`
is called there manually with the cron key.

## Health ping semantics

`GET /health/ping` (no auth) returns `status`, `demo_mode`,
`db_ok` and `migrations_pending` (a count or `null` when
unknown — never filenames or database details, and it never
creates the migration-tracking table). Database reachable with
no pending migrations is `200`/`ok`; pending or unknown
migrations is `200`/`degraded` (the app runs, monitoring should
alert on `degraded`, the Docker healthcheck stays green);
database unreachable is `503`/`degraded` with `db_ok: false`
so healthchecks fail. The authenticated `GET /health` remains
the detailed check (disk, PHP, job queue).

What the app deliberately does **not** do: backups are not
encrypted and not copied offsite by GaragePro itself. That is an
operator duty — copy the `backups` and `uploads` volumes (and the
JSON export, if used) to encrypted offsite storage, and test a
restore. Upload files are not inside the JSON export; the
`uploads_manifest` (path/size/SHA-256) verifies a separate copy.

## Containers and supply chain

Uploads, backups and logs are named volumes in both Compose
stacks, so they survive container recreation (the demo reset
script removes the visitor volumes explicitly). App/db/tailscale
run with `cap_drop: [ALL]` plus only the capabilities they need,
`no-new-privileges`, pids/memory/CPU limits and a noexec tmpfs
`/tmp`. `read_only` root filesystems are not used: the entrypoint
writes cron configuration and Apache/cron need writable paths
outside the volumes. Apache runs with `ServerTokens Prod`
(`Server: Apache` remains — Apache cannot remove that header
without mod_security). Base images are digest-pinned
(PHP/MariaDB/Composer/Tailscale) and Dependabot proposes updates
for Docker, Composer, npm and GitHub Actions; the Dockerfile also
applies Debian security upgrades at build time. CI gates:
`composer audit`, `npm audit --audit-level=high`, gitleaks over
full history, and a Trivy scan of the built image (fixable
HIGH/CRITICAL fails) with a CycloneDX SBOM artifact.

## GDPR and audit: honest limits

GDPR export (admin-only) and erasure anonymise the customer,
portal account, bookings, mail logs, contracts, signatures and
payment links, and revoke payment links. Deliberate legal
retention remains: issued invoices and the garage register stay
intact for the Belgian 10-year archive duty, so amounts, dates
and vehicle identifiers (plate/VIN) linked to an anonymised
customer can remain. Free-text fields (work-order descriptions,
notes elsewhere) and inspection photo files are not scrubbed by
erasure, and backups made before erasure still contain the data
until rotation (30 days) — erasure is therefore not instant
across backups. The audit API aggregates the garage-register,
Peppol, invoice-mail and security audit logs; the security log
currently records 2FA enable/disable/admin-reset events, not
every admin action. Treat both as partial, not complete,
compliance machinery.

## Retention

One explicit map (`AutomationService::RETENTION`) drives cleanup;
audit trails are deliberately exempt from the generic 12-month
log cleanup:

| Data | Retention |
|---|---|
| Garage-register audit, Peppol log, invoice e-mails | 120 months (10 years, Belgian accounting/archive duty) |
| Security audit log | 24 months |
| Notifications log, portal log, backup log | 12 months |

Issued invoices are immutable and carry a 10-year archive export
(`retain_until`, hash, `issued_at`). GDPR erasure anonymises the
customer while keeping the legally required invoice/register chain
intact.

## Headers

Apache (`docker/000-default.conf`) and PHP both set framing
protection (`X-Frame-Options: DENY` and CSP
`frame-ancestors 'none'` — nothing should ever frame the app).
The SPA CSP also sets `object-src 'none'`, `worker-src 'none'`,
`base-uri 'none'` and `media-src 'none'`; `Permissions-Policy`
disables geolocation, microphone, camera, payment, USB, Bluetooth,
MIDI and motion sensors in both layers (kept identical, guarded by
`SecurityHardeningTest`).

## Secrets

No secrets in the repo: gitleaks runs in CI over the full history,
`.env*` is gitignored except `.env.example` (demo values only; keep
real `.env` files at mode `600`), and the demo stack has its own
secrets. CI actions are pinned to full commit SHAs with
least-privilege `permissions: contents: read`. Configuration that
does nothing is treated as a bug: env keys are either wired
(`CORS_ALLOWED_ORIGINS`, `LOG_PATH`, `APP_TIMEZONE` are honoured)
or removed (`JWT_ALGORITHM` is fixed to HS256 in code on purpose,
so it is not an env knob).
