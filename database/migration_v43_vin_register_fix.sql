-- v43: herstel register-seed rechtzetten uit v42.
-- De UPDATE in v42 joinde garage_register (utf8mb4_general_ci) op
-- vehicles (utf8mb4_unicode_ci) zonder COLLATE en faalde daardoor
-- op bestaande installaties, terwijl de eerdere DDL al gecommit
-- was. Deze migratie doet dezelfde backfills collation-veilig.
-- Idempotent: alleen placeholder-chassisnummers en lege factuur-VINs.

UPDATE garage_register gr
  JOIN vehicles v
    ON v.license_plate COLLATE utf8mb4_unicode_ci
       = gr.license_plate COLLATE utf8mb4_unicode_ci
  SET gr.chassis_number = v.vin
  WHERE gr.chassis_number LIKE 'DEMOVIN%' AND v.vin IS NOT NULL;

UPDATE invoices i
  JOIN workorders w ON w.id = i.workorder_id
  JOIN vehicles v ON v.id = w.vehicle_id
  SET i.vin = v.vin
  WHERE (i.vin IS NULL OR i.vin = '') AND v.vin IS NOT NULL;

-- Opzoeken in het registerboek op chassisnummer + plaat.
ALTER TABLE garage_register
  ADD INDEX IF NOT EXISTS idx_gr_chassis_plate (chassis_number, license_plate);
