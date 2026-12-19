# GaragePro — Garage Management ERP

[![CI](https://github.com/patrick694/garagepro-portfolio/actions/workflows/ci.yml/badge.svg)](https://github.com/patrick694/garagepro-portfolio/actions/workflows/ci.yml)

GaragePro is a full garage management system (ERP) built for an independent
car workshop: customers, vehicles, work orders, planning, quotes and
invoices, payments, stock and parts ordering, POS, suppliers, bank import
(CODA), customer portal, and Belgian compliance integrations such as
Car-Pass, DIV and Peppol e-invoicing.

It ran in production for a real workshop. When that company went bankrupt,
the production server — including the WordPress/React frontend — was lost.
This repository is the recovered and cleaned-up core: the standalone
PHP backend, the vanilla-JS frontend, the full database schema with
migrations, and a Docker setup that boots the whole system from an empty
database with demo data.

## Live demo

**https://garagepro-demo.tail3e2d7c.ts.net/app/** — login
`admin@garagepro.local` / `demo1234`. The demo database resets daily
(04:00 CET) and the demo is only online while the host machine is on, so it
may be unreachable at times.

> Portfolio edition: all customer data, credentials and company references
> have been removed. The history starts fresh; nothing here ever touched
> production data.

## Quick start (Docker)

Requirements: Docker with Compose.

```bash
git clone https://github.com/patrick694/garagepro-portfolio.git
cd garagepro-portfolio
cp .env.example .env   # demo values are fine for local use
docker compose up -d --build
```

Then:

- Frontend: `http://127.0.0.1:8099/app/`
- API: `http://127.0.0.1:8099/api/v1/`
- Demo login: `admin@garagepro.local` / `demo1234`

```bash
# Log in
curl -s -X POST http://127.0.0.1:8099/api/v1/auth/login \
  -H 'Content-Type: application/json' \
  -d '{"email":"admin@garagepro.local","password":"demo1234"}'

# Use the returned token
curl -s http://127.0.0.1:8099/api/v1/statuses \
  -H 'Authorization: Bearer <token>'
```

The database is created from scratch on first start: schema plus all
migrations, seeded with work-order statuses and the demo admin account.
No production dump is involved anywhere.

### Public demo stack

A separate, hardened demo stack (own database volume, port 8100, production
mode, generated secrets) is defined in `docker-compose.demo.yml`. Copy
`.env.example` to `.env.demo`, replace every secret and set `APP_URL` to the
public URL, then:

```bash
docker compose --env-file .env.demo -f docker-compose.demo.yml -p garagepro-demo up -d --build
```

Expose only `127.0.0.1:8100` through a tunnel or reverse proxy (for example
Tailscale Funnel). `garagepro-demo-reset.sh` resets the demo database to the
seeded state; schedule it daily (systemd timer/cron) so visitors cannot leave
the demo in a broken state.

### Production stack

For a real deployment use `docker-compose.prod.yml` (not the demo
stacks): `cp .env.prod.example .env.prod`, fill in strong unique
secrets, then
`docker compose --env-file .env.prod -f docker-compose.prod.yml -p garagepro-prod up -d --build`.
It runs `APP_ENV=production` with `DEMO_MODE=false`, refuses to
start without real secrets, binds only `127.0.0.1:8080` (put a TLS
reverse proxy in front), and blocks login with the public demo
password fail-closed. The database initialises seed-free
(`database/prod_init.sql`: schema + reference data, no demo data
and no demo admin); create the first admin with
`php bin/create-admin.php` in the app container and follow the
mandatory first-boot checklist in `docs/SECURITY.md` before real
use.

## Screenshots

![Dashboard](docs/screenshots/dashboard.png)

![Work orders kanban](docs/screenshots/werkorders.png)

![Statistics](docs/screenshots/statistieken.png)

![Invoicing](docs/screenshots/facturatie.png)

![Planning](docs/screenshots/planning.png)

## Demo walkthrough

Five minutes through the seeded demo (login `admin@garagepro.local` / `demo1234`):

1. **Dashboard** — KPIs, six-month revenue chart, workshop occupancy and margin, recent work orders and overdue invoices.
2. **Werkorders (Work orders)** — kanban board across six statuses; toggle **Lijst** for the table view, filter by status, click a card for lines, costs and status transitions.
3. **Planning** — week calendar with the mechanics' jobs; **Werkbrug** is the shop-floor clock-in screen per employee.
4. **Facturatie (Invoicing)** — paid/open/overdue invoices; open one to see its lines. **Kasboek** shows the matching cashbook entries.
5. **Voorraad & Bestellingen (Stock & orders)** — parts with minimum levels (one item is below minimum) and purchase orders linked to work orders.
6. **Statistieken (Statistics)** — totals per status and the financial summary behind the dashboard numbers.
7. **Instellingen (Settings)** — company settings, users and roles, and a system health check (database, disk, uploads, job queue).

Try the global search at the top: `Peeters`, `Golf` or plate `1-ABC-101` jump straight to the customer or vehicle.

## What it does

- **Customers & vehicles** — customer records, vehicle history, license
  plate and chassis lookups, GDPR columns and erasure flow.
- **Work orders** — status workflow with configurable transitions
  (`status_definitions`), approval flow, work-order lines, revisions,
  time registration and bridge planning.
- **Planning** — workshop planning per employee/bridge, Google Calendar
  sync, inspection (keuring/APK) reminders.
- **Quotes & invoices** — quotes with customer-portal signing, invoicing,
  credit notes, PDF generation, email delivery, Peppol e-invoicing via
  Storecove, overdue processing.
- **Payments** — cashbook, CODA bank statement import with matching,
  Sepay terminal payments, POS flow.
- **Stock & purchasing** — parts stock, movements, supplier orders,
  work-order-driven purchasing (inkoop), cross references.
- **Fleet & extras** — fleet vehicles, replacement vehicles, car hotel,
  contracts, garage register.
- **Customer portal** — portal accounts, quote viewing/signing, activity log.
- **Automation** — job queue, cron reminders, notifications, webhooks,
  legacy-system import.

## Architecture

```
frontend/          Vanilla-JS frontend (modules per domain) + customer portal
public/index.php   Front controller, JWT auth (1h access + rotating refresh tokens with reuse detection), routing
routes/            Route definitions per domain
src/
  Controllers/     HTTP layer
  Services/        Business logic (invoicing, planning, CODA, Peppol, ...)
  Repositories/    Data access for orders, stock, suppliers, work orders
  Core/            Router, Database (PDO), Auth, Logger, MigrationRunner
  Events/ Jobs/    Domain events and background jobs
  Validators/      Input validation per resource
database/          Schema + migrations (v3–v46 and counting), demo seed
docker/            Apache vhost; MariaDB 10.11 + PHP 8.4 in Compose
tests/             PHPUnit unit tests + shell smoke/security tests
docs/              Design docs, audits, diagrams, training material
```

- **Backend:** PHP 8.4, PDO/MySQL (MariaDB 10.11), JWT auth
  (firebase/php-jwt), Google API client, Dompdf for invoice PDFs.
  No framework: custom router/controllers/services in `src/`.
- **API:** REST under `/api/v1/` (328 routes over 18 route files at
  the time of writing; `grep -c "router->" routes/*.php` is the source
  of truth), documented in `API.md` and `openapi.yaml` (coverage is
  enforced by a test, so the spec cannot silently drift).
- **Database:** 67 tables plus views after all migrations (v3–v46
  and counting — see `database/migration_v*.sql`); foreign keys,
  indexes and data-integrity constraints are part of the migration chain.
- **Security:** role-based access (admin, monteur, receptie, boekhouding),
  rate limiting, token handling, negative security smoke tests, and a
  gitleaks-clean tree (`.gitleaksignore` only covers intentional bad
  tokens in tests). The SPA runs under a strict CSP
  (`script-src 'self'; style-src 'self'`, no `unsafe-inline`, no CDN:
  Chart.js and the portal CSS are vendored locally), and every API
  endpoint rejects unknown fields with 422.

## The recovery story

This codebase was rescued after the workshop's bankruptcy. Making it
boot again from a clean database meant reconstructing the parts that only
existed on the lost server:

- Migrations v5–v9 were missing; the tables and columns they created
  (`peppol_log`, `sepay_transactions`, `status_definitions`,
  `quote_portal_emails`, `token_blacklist`, …) were rebuilt from the code
  that uses them — see `database/migration_v9_missing_tables.sql`.
- The Docker image never actually installed Composer dependencies or a
  working Apache vhost; both are fixed in the `Dockerfile`.
- Dependencies were bumped past known security advisories.

The result: `docker compose up` on an empty machine gives you a working
GaragePro with a demo login.

## Status & roadmap

Working today: clean Docker boot from a fresh clone, authentication,
status workflow, all 20 modules seeded with fictional demo data, and a
verified end-to-end flow (customer -> vehicle -> work order -> invoice
-> payment).

Quality gates on every push (PHP 8.4 + 8.5): the full PHPUnit
suite (460+ tests and growing — CI is the source of truth, not this
number),
PHPStan level 7 with zero errors over src, routes, bin, cron, public
and tests (no baseline; iterable value types
exempted), PSR-12 code style, composer + npm audit, a gitleaks
secrets scan, a Trivy image scan (fixable HIGH/CRITICAL fails)
with a CycloneDX SBOM artifact, a Docker boot test from an empty
database (health, login, settings), an end-to-end simulation job
(`tools/simulate_workflow.py` against a fresh stack: customer →
vehicle → work order → invoice → payment → legal chain) and 61
Playwright UI tests in `e2e/` (login, module navigation, flows,
public booking/payment, portal, demo-mode guard). Dependabot keeps
the pinned Actions/Composer/npm/Docker dependencies fresh.

Latest release: **v1.2.0** — end-to-end workflow simulation, VIN/chassis as a core field, hardcore security round, master expert audit with permanent `docs/audit/` documentation, seed-free production install (GP-001), invoice P1 fixes, Peppol UBL Schematron gate and GP-006 invoice numbering at issue time. Honest status: ready for a controlled pilot under conditions; live Peppol/Car-Pass sending remains blocked on external accounts. Previous release v1.1.0 — complete/atomic backup-restore, multi-tab
refresh serialization, accessibility fixes, data-integrity constraints
(migration v35), full OpenAPI coverage and PHPStan level 7. Since then,
on `main`: strict unknown-field rejection on all endpoints, the CSP
tightened to `script-src 'self'; style-src 'self'` (inline handlers and
styles removed, Chart.js/Tailwind vendored locally), a smaller Docker
image, faster static delivery (gzip for JS, ETag revalidation,
lazy-loaded Chart.js: initial transfer 496 KB → 94 KB), backend
validation hardening (one error contract: 422 validation with Dutch
messages, 400 invalid JSON, 405/409/413 where they belong) and a
frontend security/UX round (escaping, action allowlist, modal focus,
mobile layout) covered by extra Playwright tests. Latest round: error contract completed (INVALID_TRANSITION and domain errors 422, conflicts 409, upstream 502), pagination/job guards, status-history collation fix (migration v38), frontend tolerant of the error contract with no false successes and e2e self-cleanup (16 Playwright tests). Belgian-legislation round: Peppol BIS Billing 3.0 UBL generation/validation for invoices and credit notes, incoming UBL import, structured communication and EPC payment payload, immutable issued invoices with 10-year archive export, Car-Pass queue/retry with standard work descriptions, numbered immutable garage register with export, audit-log API, number-plate-first intake, planning per mechanic/lift with drag-and-drop, digital inspection with customer approval, auto-ready notification and portal payment link (migrations v39-v40, 21 Playwright tests). Remaining-points round: TOTP two-factor authentication with recovery codes, real Peppol SMP lookup, Storecove raw UBL, anonymous payment page with EPC QR, online booking with capacity and anti-spam, NL/FR/EN i18n structure for core screens, e-reporting 2028 preparatory export (migration v41, 28 Playwright tests). Commit/problem scan round: conventional-commit tooling (CONTRIBUTING, templates, CI message check, changelog generator), online-booking staff UI, payment-link remaining-amount fix, 2FA race and Peppol SMP SSRF hardening, Docker cron actually running (33 Playwright tests). Master-expert phase 2 (on `main` since): central labor rate + local dates, accessible labels/filter retention, demo-mode server guard (`DEMO_MODE`, 403 `DEMO_MODE` for user management/2FA/backup/credentials/outgoing mail while the normal garage flow stays playable, demo banner in the UI), payment links with the token in the URL fragment (`/betaal#token=…`, never in server logs or Referer), fail-closed rate limiting for auth, UTC job-queue convention with explicit audit retention, VIN/chassis on invoice/Peppol/CODA matching (migration v42–v44), hardened CI (SHA-pinned actions, least-privilege permissions, simulation job) and a cleaned-up repo (dead scripts removed, historical diagrams archived under `docs/archive/`). Hardcore security round (migration v45, on `main` since): token-version revocation, hash-only portal tokens, one-time OAuth state, RBAC field filters, race claims, demo deny-by-default on route templates, payment token via POST, 2FA/backup step-up re-auth, backup checksum + mysqldump sidecar, named volumes for uploads/backups/logs, container capability/resource hardening with digest-pinned images, npm/Trivy/SBOM/Dependabot supply-chain gates and Playwright 1.66 (61 tests). See `docs/SECURITY.md` for the token-storage, demo-mode, backup and retention decisions — including what remains an operator duty (encrypted offsite backups).

- [x] Richer demo dataset (all modules)
- [x] CI running tests, PHPStan and PHPCS on every push
- [x] Screenshots
- [x] Short demo walkthrough
- [x] PHPStan level 7 (iterable value types exempted)
- [x] Full audit fixes (security, UI contract, logic guards) — v1.0.1–v1.0.4
- [x] Second audit (v2) in six batches: migrations, CODA, CRUD guards, refresh flow, security, P2/P3 + CI docker-boot/gitleaks/audit
- [x] Vertical-slice UI test of all modules; create/edit verified per module
- [x] Live demo deployment (Tailscale Funnel, daily reset)
- [x] Improvement round: complete/atomic backup-restore, multi-tab refresh
  serialization, accessibility, CHECK constraints + index cleanup (v35),
  full OpenAPI coverage (generator + coverage test),
  GET /auth/me + PATCH aliases, PHPStan level 7
- [x] Further rounds: CODA/cashbook de-duplication (v36), strict
  unknown-fields everywhere, CSP without `unsafe-inline` for scripts
  and styles, local Tailwind/Chart.js, Playwright UI tests in CI,
  gzip + ETag caching + lazy Chart.js

## License

MIT — see [LICENSE](LICENSE). Build on it, fork it, learn from it.
Attribution appreciated.
