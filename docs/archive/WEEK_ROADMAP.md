# GaragePro — 6 Weken Verbeterplan

> **NB:** Dit plan was oorspronkelijk geschreven voor de standalone backend.
> De productie draait als WordPress plugin (`garage-system` v1.3.4).
> Veel items zijn al geïmplementeerd in de plugin via `GS_Meta_Fields`, `GS_Controller_Base`, etc.

## ✅ Weeks 1-2 (Completed — standalone)

### Beveiliging
- [x] Review en implementeer security policies
- [x] Valideer alle input via validators — plugin: `GS_Meta_Fields::validate()` (21 entiteiten)

### Testen
- [x] CRUD-tests op kernmodules (standalone: 151 tests, 355 assertions)
- [ ] Plugin tests: `admin/src/__tests__/` (13 test bestanden, frontend)

### Week 1 Gate
- [x] Standalone: 151 tests, 355 assertions, 0 failures
- [ ] Plugin: health check OK, frontend build OK

---

## ✅ Weeks 3-4 (Completed — standalone)

### Refactoring
- [x] Controllers reduceren tot orchestratie — plugin: `GS_Controller_Base` doet dit al
- [x] Performance indexes — `migration_v21_performance_indexes.sql` (gedeelde DB)

### Performance
- Voeg eager loading/join-strategieën toe om N+1 te voorkomen
- Voeg database-indexen toe op veelgebruikte filter- en joinkolommen
- Voeg caching toe voor read-heavy dashboards/lijsten

### Concrete checklist (week 3-4)
- [x] Controllers reduceren tot orchestratie (request -> service -> response)
- [x] Herbruikbare query-methodes in repositories (status, datumrange, klant, voertuig)
- [x] SQL `EXPLAIN` op trage queries + indexmigraties toevoegen — migration_v21_performance_indexes.sql
- [x] Cache invalidatie vastleggen bij create/update/delete events

---

## 🟡 Weeks 5-6 (TODO — plugin)

### Security (plugin)
- [x] Exception leakage fixen in plugin controllers (50 catch blocks → error_log + generiek bericht) ✅ 2026-02-28
- [x] LIKE wildcard escaping in alle search methodes (21 locaties, addcslashes) ✅ 2026-02-28
- [ ] Rate limiting op REST API endpoints

### Frontend
- [ ] Responsive testing op tablet/mobiel
- [ ] Foutafhandeling consistent maken in React (toast errors)

### Features (plugin)
- [ ] Notificaties verbeteren (StatusBadge + toast)
- [ ] Queue/jobs monitoring in WP Admin
- [ ] Structured logging met context

### Concrete checklist (week 5-6 — plugin)
- [x] Exception leakage: error_log() + generieke melding in catch blocks ✅
- [x] LIKE escaping: addcslashes() in extra_search_clauses + search controller ✅
- [ ] Frontend error handling: consistent toast + ErrorBoundary
- [ ] Plugin health check na elke wijziging

---

## Definition of Done (plugin)
- [ ] Inputvalidatie op alle write-paden — plugin: `GS_Meta_Fields::validate()` al actief voor 21 entiteiten
- [x] Exception messages niet naar client lekken ✅
- [x] LIKE wildcards escaped in alle zoekfuncties ✅
- [ ] Plugin health check: `curl .../wp-json/garage/v1/health` → `{"status":"ok"}`
- [ ] Frontend build zonder errors: `cd admin && npm run build`
