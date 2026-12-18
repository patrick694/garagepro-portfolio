-- v36: kasboek/CODA-dubbelboeking structureel onmogelijk maken.
--
-- Een handmatige factuurbetaling in het kasboek wordt bij CODA-reconciliatie
-- aan de banktransactie gekoppeld i.p.v. opnieuw geboekt (CodaService).
-- Deze unieke index garandeert dat één kasboekboeking nooit aan twee
-- CODA-transacties kan hangen, ook niet bij gelijktijdige reconciliaties.
-- NULL (nog niet geboekt) mag onbeperkt voorkomen.
ALTER TABLE coda_transactions
  ADD UNIQUE INDEX IF NOT EXISTS uq_coda_cashbook_entry (cashbook_entry_id);
