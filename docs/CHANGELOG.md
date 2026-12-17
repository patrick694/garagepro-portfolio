# Changelog

## 2026-02-28 — Dag+1 Carry-over: Dark Mode + Cron Fixes + Ops

### Security (plugin controllers)
- Exception leakage fixed in 50 catch blocks across 13 controllers (error_log + generic message).
- LIKE wildcard escaping added in 21 locations across 7 controllers (addcslashes).

### CSS Dark Mode (complete)
- `tokens.css`: ~40 dark mode CSS custom properties added.
- `global.css`: all hardcoded colors replaced with CSS vars.
- Inline styles fixed: PlanningPage, AppointmentsPage, GarageregisterPage.
- WP admin override block: high-specificity `#gs-admin-root` selectors for inputs/selects.
- WP footer/body background fix: `#wpwrap, #wpcontent, #wpbody, #wpfooter` → `var(--gs-bg)`.
- Playwright visual verification: all pages dark mode correct.

### Cron Bugfixes
- **Fix**: `class-gs-cron.php` `check_overdue_invoices()` — used `status` instead of `payment_status` column.
- **Fix**: `class-gs-service-keuring-reminder.php` `has_active_workorder()` — referenced non-existent `deleted_at` column on `workorders` table.

### Plugin Metadata
- `garage-system.php` header Version updated from 1.0.0 → 1.3.4 (was mismatched with GS_VERSION constant).

### Build
- `tsconfig.node.json`: fixed `vite.config.ts` → `vite.config.js` + `allowJs: true`.
- `SearchableSelect.tsx`: TypeScript fix `onChange(opt.value)` → `onChange(String(opt.value))`.
- Vite build successful: `admin/dist/gs-admin.css` (40.30 KB) + JS chunks.

### Verified
- Health API: `{"status":"ok","version":"1.3.4","tables":70}`.
- E2E Playwright: 10/10 PASS across 2 consecutive runs.
- Plugin version: wp plugin list = 1.3.4 (consistent).
- Fresh DB backup: `garagepro_2026-02-28_fresh.sql.gz` (106K).

### Verdict: GREEN ✅

---

## 2026-02-27 — Security Deep Analysis + Ops Hardening (avond)

### Security Fixes
- **Fix #1** (d89b438): ENUM mismatch — `planner` role added to user ENUM via migration_v22.
- **Fix #2** (da05267): Frontend ES modules refactored to plain JS architecture (17 new files, 4983 LOC).
- **Fix #3** (bf67167): Exception message leakage patched in 70+ catch blocks across 17 controllers.
- **Fix #4** (6b90ae1): 7 new input validators + validateUpdate() on 4 existing, all 15 ResourceControllers wired.
- **Fix #5** (812ef67): LIKE wildcard injection escaped in 15 patterns across 4 files.

### Ops Fixes
- **Router** (32571b3): automation + jobs routes added to publicRoutes (were blocked by AuthMiddleware → 401).
- **Cron** (fc80ce3): cron-automation.sh endpoint corrected from `/run-all` to `/run` (was 404 daily).
- **Deploy** (36d9ad4): `bin/deploy.sh --docker` flag added to rebuild Docker test-env after deploy.
- **Cron jobs installed**: cron-reminders.sh (08:00) + cron-automation.sh (07:00) added to crontab.
- **Docker rebuilt**: garagepro-app container running current code, healthcheck = healthy.

### Verified
- 151 tests, 355 assertions, 0 failures.
- Production API: health=200, automation/status=200, jobs/work=200.
- Docker test-env: healthy.
- 0 uncommitted changes.

---

## 2026-02-27 — Week 4 Performance & CI

### Added
- Service-level joined read paths for workorders and invoices (index/show) to reduce relation lookups.
- Week 4 index migration and explain tooling integration in CI.
- CI pull request job `Week 4 Performance EXPLAIN Report` with artifact `week4-explain-report`.
- Performance docs:
  - `docs/WEEK4_PERFORMANCE_SUMMARY_2026-02-27.md`
  - `docs/WEEK4_PERF_EXPLAIN_2026-02-27.txt`

### Changed
- `tools/run_week4_performance_check.sh` is now non-interactive (`DB_PASSWORD` + `MYSQL_PWD`) for local/CI reproducibility.
- `database/migration_v21_performance_indexes.sql` now checks column existence before creating variant-sensitive indexes.
- `tools/explain_week4.sql` expanded with joined-query EXPLAIN coverage and quick interpretation checklist.

### Notes
- SQL dialect for migration/explain files is MySQL/MariaDB; T-SQL parsers can show false-positive warnings.
