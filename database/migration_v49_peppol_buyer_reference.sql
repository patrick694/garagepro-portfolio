-- v49: GP-066 — Peppol buyer/order reference.
--
-- PEPPOL-EN16931-R003 (fatal): een Peppol-factuur/creditnota moet
-- een buyer reference (BT-10, cbc:BuyerReference) of een purchase
-- order reference (BT-13, cac:OrderReference/cbc:ID) bevatten.
-- De gegenereerde UBL had geen van beide en de interne validatie
-- meldde toch "ok", dus elke verzending zou bij het Access Point
-- afgekeurd worden.
--
-- De referentie komt van de klant (bestelbonnummer, kostenplaats,
-- contactcode); ze wordt bewust niet verzonnen (geen factuurnummer
-- als schijn-referentie). Nullable: bestaande facturen blijven
-- geldig in de app, alleen Peppol-validatie eist de referentie.
-- Idempotent: opnieuw draaien is een no-op.

ALTER TABLE invoices
  ADD COLUMN IF NOT EXISTS buyer_reference VARCHAR(100) NULL,
  ADD COLUMN IF NOT EXISTS purchase_order_reference VARCHAR(100) NULL;
