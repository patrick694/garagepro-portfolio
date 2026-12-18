# Week 4 Performance Summary (2026-02-27)

## Scope
- Join-optimalisaties op list/detail reads voor werkorders en facturen.
- Indexmigratie via `migration_v21_performance_indexes.sql`.
- EXPLAIN sanity checks via `tools/explain_week4.sql`.

## Uitgevoerde checks
- Rapportbestand: `docs/WEEK4_PERF_EXPLAIN_2026-02-27.txt`
- Runner: `tools/run_week4_performance_check.sh` (non-interactief met `DB_PASSWORD`)

## Kernbevindingen uit EXPLAIN
- `workorders` query op status + sortering gebruikt index (`idx_status_created`) met lage row-estimate.
- `workorders` query op planned date range gebruikt range-scan met index condition (`idx_planned_date`).
- `invoices` query op customer + payment status gebruikt index (`idx_inv_customer_id`) met lage row-estimate.
- `invoices` query op payment status + due date gebruikt index (`idx_invoices_payment_due_date`).
- `vehicles` query op customer + active gebruikt index (`idx_vehicle_customer`).

## Belangrijke fix tijdens uitvoering
- Migratie v21 aangepast zodat samengestelde index op `workorder_lines(workorder_id, supplier_id)` alleen wordt aangemaakt als beide kolommen bestaan.
- Dit voorkomt falen op omgevingen waar `supplier_id` niet in `workorder_lines` aanwezig is.

## Conclusie
- Week 4 performance-gate draait succesvol end-to-end.
- Queryplannen tonen indexgebruik en lage row-estimates in de huidige dataset.
- Join-read aanpassingen in services/controllers zijn doorgevoerd en syntactisch gevalideerd.

## Aanbevolen vervolgstappen
1. Meet p95 latency op productieachtige dataset (minstens 50k+ werkorders/facturen).
2. Log trage query’s (`slow_query_log`) voor 24 uur en vergelijk met baseline.
3. Evalueer duplicerende indexen (`idx_status_created` vs `idx_workorders_status_created`) en consolideer waar veilig.
4. Voeg optioneel een CI artefactstap toe die EXPLAIN-rapport bewaart per pipeline-run.

## Snelle EXPLAIN-checklist (PR review)
- Vermijd `type = ALL` op list-queries van grote tabellen.
- Verwacht op hoofdtabellen meestal `type = ref|range|const`.
- `key` moet aansluiten op `WHERE` + `ORDER BY` patroon.
- Join-tabellen op `id` tonen idealiter `eq_ref`/`const` met `PRIMARY`.
- `Using filesort` kan bij lage row-estimates nog acceptabel zijn; herbekijk index-volgorde bij groeiende dataset.
