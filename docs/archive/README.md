# Archive

Historical planning and sprint documents from the original GaragePro
build (Feb-Mar 2026), plus the historical diagrams that used to live
under `tools/` and `docs/phase2-diagrams/`. Kept for reference;
**not maintained** — figures, routes and paths in here describe the
system as it was then, not as it is now. For current documentation
see the root `README.md`, `API.md` and `docs/`.

## Contents

- `PROJECT_MASTERPLAN*.md`, `WEEK*_*.md`, `DAYPLUS1_*.md`,
  `TOMORROW_SPRINTBOARD_*.md` — sprint planning and status boards.
- `SECURITY_AUDIT_2026-02.md`, `SECURITY_AUDIT_PHASE2_2026-02.md` —
  February 2026 security audits of the legacy/WordPress-era setup.
- `21_MODULE_EVALUATIE_*.md`, `MODULE_EVALUATIE_21.md`,
  `FORM_CONFORMANCE_AUDIT_*.md`, `UX_BENCHMARK_*.md` — audits and
  evaluations from the original build.
- `SETUP.md`, `DEPLOY_SAFETY_CHECKLIST.md`, `UI_SCHEMA.md`,
  `LEGACY_SCREENPRINT_REVIEW_TEMPLATE.md` — superseded setup/UI docs.
- `WEEK4_PERFORMANCE_SUMMARY_*.md`, `WEEK4_PERF_EXPLAIN_*.txt` —
  performance notes (the week-4 explain/runner scripts were removed
  as dead code; the summaries stay as the historical record).
- `phase2-diagrams/` — Mermaid boards belonging to the sprint docs
  above (moved from `docs/phase2-diagrams/`).
- `diagrams/` — architecture/ERD/workflow diagrams from the original
  build, including `whiteboard.mmd/png` and `garage-process/`
  (moved from `tools/`; `tools/` now only holds maintained scripts:
  simulation, OpenAPI/changelog generators, commit check, env-guard
  smoke).

Removed outright (dead code, hard-coded to the lost production
server, no references outside this archive): the old route
generator/deployer, the doc-rewriter, the WordPress-era repo memo,
the week-4 performance scripts, the diagram renderer and the
host security-audit script. They remain in git history.
