---
description: Repository Information Overview
alwaysApply: true
---

# GaragePro — Repository Informatie

## Summary

GaragePro is een ERP-systeem voor autogarages (demo, België). Het systeem is
gemigreerd van een custom PHP MVC backend naar een **WordPress plugin** (`garage-system/`).
De MySQL database (56 tabellen + 7 views) blijft ongewijzigd — de plugin verbindt rechtstreeks.

**Status**: ✅ FASE 1-4 COMPLEET — 16 pagina's, 100 tests, productie deployed
**Masterplan**: `tools/diagrams/garage_structuur/WHITEBOARD_MASTER.mmd` (9 blokken)
**Productie**: https://garagepro.local

## Architectuur (huidig → doel)

```
LEGACY (nog actief als API)             WORDPRESS PLUGIN (✅ live)
─────────────────                      ──────────────────────
Custom PHP MVC                         WordPress + garage-system/ plugin
/var/www/garagepro/                    /var/www/wordpress/wp-content/plugins/garage-system/
public/index.php (front controller)    garage-system.php (plugin bootstrap)
JWT auth                               WordPress user roles + capabilities
/api/v1/* (281 routes)                 React admin → /api/v1/* (legacy API)
Vanilla JS frontend (5400r)            ✅ React admin (16 pagina's, 942 modules)
```

## Documentatie Index

| Bestand | Inhoud |
|---|---|
| `README.md` | Projectoverzicht, roadmap, module-index |
| `ERD.md` | Kern-ERD (14 tabellen), relaties, statuswaarden |
| `ERD.md` | Kern-ERD + verwijzing naar database migraties |
| `WORKFLOW.md` | Statusflows, werkprocessen, RBAC, migratieplan |
| `SETUP.md` | Server setup, installatie, troubleshooting |
| `API.md` | REST API endpoints (legacy + toekomstig) |
| `COPILOT_MEMO.md` | Sessieregels + quick reference |
| `PROJECT_MASTERPLAN.md` | 8-weken implementatieplan (Gantt, KPIs) |
| `UI_SCHEMA.md` | Admin UI wireframes, design tokens |
| `WHITEBOARD_MASTER.mmd` | Masterplan diagram (9 blokken) |

## REGELS VOOR AI-SESSIES

1. **NIET improviseren** — Volg het plan in WHITEBOARD_MASTER.mmd
2. **Lees altijd eerst** README.md → COPILOT_MEMO.md → specifieke docs
3. **Database niet wijzigen** — 56 tabellen zijn definitief
4. **Geen legacy fixes** — Alleen migreren naar WP plugin
5. **Commit vaak** — Kleine incrementele stappen

## Structure

### Legacy GaragePro (`/var/www/garagepro/`)

- `src/` — Application code (52 Controllers, 31 Services, Repositories, Models, Validators, Middleware, Events, Jobs, Adapters)
- `public/` — Web root with front controller
- `routes/` — 18 route-bestanden (auth, customers, workorders, invoices, etc.)
- `database/` — SQL migrations (v1 t/m v19, 56 tabellen)
- `frontend/` — Pre-built Vite SPA + klantenportaal
- `bin/` — Deploy/migrate scripts
- `tools/` — Utility scripts, diagrams, WHITEBOARD_MASTER.mmd
- `config/` — Server configuratie

### WordPress (`/var/www/wordpress/`)

- Astra theme + `astra-jvi` child theme
- Plugin: `wp-content/plugins/garage-system/` ✅ ACTIEF

### WP Plugin structuur (✅ live)
```
garage-system/
├── garage-system.php          (bootstrap, hooks)
├── includes/
│   ├── class-gs-admin.php     (menu + enqueue React assets)
│   ├── class-gs-activator.php (activatie/deactivatie)
│   └── class-gs-loader.php    (autoloader)
├── admin/                     ✅ React Admin App
│   ├── package.json           (garagepro-admin v1.0.0)
│   ├── vite.config.ts         (IIFE build → dist/)
│   ├── tsconfig.json          (strict mode)
│   ├── dist/
│   │   ├── gs-admin.js        (390 KB / 112 KB gzip — 942 modules)
│   │   └── gs-admin.css       (30 KB / 5.7 KB gzip)
│   └── src/                   (44 bronbestanden)
│       ├── pages/             (16 pagina's — Dashboard t/m Settings)
│       ├── components/        (DataTable, FormBuilder, StatusBadge, TimeTracker)
│       ├── hooks/             (useRBAC, useToast, useDataTable)
│       ├── schemas/           (3 form schemas)
│       ├── api/               (client + queryClient)
│       ├── types/             (18 entities)
│       ├── styles/            (tokens.css + global.css ~1900r)
│       └── __tests__/         (100 tests, 7 bestanden)
└── api/                       (REST route registraties)
```

## Language & Runtime

| Aspect | Legacy | WordPress Plugin |
|---|---|---|
| Language | PHP 8.3 | PHP 8.3 |
| Runtime | Apache 2.4 | Apache 2.4 (WordPress) |
| Build | Composer | Composer + npm (Vite 5 + React 18 + TS 5) |
| Database | MySQL `garagepro` | MySQL `garagepro` (zelfde!) |
| Auth | JWT (firebase/php-jwt) | WP nonces + capabilities |
| API | Custom router | WP REST API |

## Dependencies (Legacy — composer.json)

**Production**:
- `firebase/php-jwt` ^6.4 — JWT tokens
- `vlucas/phpdotenv` ^5.4 — .env loading
- `phpmailer/phpmailer` ^6.7 — Email
- `monolog/monolog` ^2.9 — Logging
- `guzzlehttp/guzzle` ^7.5 — HTTP client
- `google/apiclient` ^2.15 — Google Calendar + Gmail
- `dompdf/dompdf` — PDF facturen

**Development**:
- `phpunit/phpunit` ^10.0
- `phpstan/phpstan` ^1.8
- `squizlabs/php_codesniffer` ^3.7

## Database

**Versie**: v19 (rate limits + workorder indexes)
**Tabellen**: 56 base tables + 7 views
**FK constraints**: 48

### Modules → Tabellen
| Module | # | Kern-tabellen |
|---|---|---|
| FRONTOFFICE | 8 | customers, vehicles, contracts, customer_portal_accounts |
| OPERATIONS | 11 | workorders, workorder_lines, planning_items, time_entries, employees |
| FINANCE | 8 | invoices, invoice_lines, cashbook_entries, coda_transactions |
| INKOOP | 10 | orders, order_items, suppliers, stock_items |
| INTEGRATIES | 6 | carpass_*, peppol_*, sepay_* |
| SYSTEEM | 10 | users, company_settings, notifications, jobs |
| FLEET | 3 | fleet_vehicles, replacement_vehicles, car_hotel_spots |

> Detail: zie `ERD.md` + `database/migration_v*.sql`

## Key Integrations

| Integratie | Doel | Adapter/Service |
|---|---|---|
| CarPass | Belgisch voertuighistorie | CarPassService (928r) |
| Peppol | E-facturatie EU | PeppolService (585r) |
| Sepay | Betaalterminal | SepayService (800r) |
| Google Calendar | Agenda sync | GoogleCalendarService (509r) |
| CODA | Bankimport | CodaService (619r) |
| Automation | Rules engine | AutomationService (766r) |

## Dev Roadmap (8 stappen)

| # | Stap | Status |
|---|---|---|
| 1 | Whiteboard valideren | ✅ |
| 2 | Database model finaliseren | ✅ 56 tabellen + 7 views |
| 3 | WP plugin skeleton maken | ✅ garage-system/ actief |
| 4 | Custom Post Types registreren | ✅ 8 CPTs + 9 taxonomies |
| 5 | Controllers + Services migreren | ✅ 30 controllers · 13 services |
| 6 | REST API endpoints | ✅ 207 routes |
| 7 | Admin UI (React) | ✅ 16 pagina's · 100 tests · deployed |
| 8 | Automations + Cron | ✅ EventDispatcher · JobQueue · 5 services |

## RBAC Rollen

| Rol | Scope |
|---|---|
| Admin | Alles |
| Receptie | Klanten, voertuigen, werkorders, planning, afspraken |
| Monteur | Werkorders (lezen/bijwerken), tijd, voorraad (lezen) |
| Boekhouding | Facturen, betalingen, CODA, Peppol, rapporten |

## Operations

- **Productie URL**: https://garagepro.local
- **Database**: MySQL localhost:3306, db=`garagepro`, user=`garagepro_user`
- **Cron**: `cron-*.sh` scripts (reminders, invoice processing, automation)
- **Logs**: `/var/www/garagepro/logs/app.log`
