-- v44: race-hardening factuur-per-werkorder.
-- Eén actieve factuur per werkorder wordt een DB-constraint i.p.v.
-- alleen een SELECT-check (die twee gelijktijdige requests allebei
-- kunnen passeren). Gegenereerde kolom is NULL voor geannuleerde/
-- verwijderde facturen en niet-facturen, zodat opnieuw factureren
-- na annulering mogelijk blijft. Idempotent.
ALTER TABLE invoices
  ADD COLUMN IF NOT EXISTS active_workorder_id INT
    GENERATED ALWAYS AS (
      CASE WHEN type = 'factuur' AND payment_status <> 'geannuleerd'
        AND deleted_at IS NULL THEN workorder_id ELSE NULL END
    ) STORED;
ALTER TABLE invoices
  ADD UNIQUE INDEX IF NOT EXISTS uk_invoices_active_workorder (active_workorder_id);
