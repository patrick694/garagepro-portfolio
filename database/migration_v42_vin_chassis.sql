-- v42: chassisnummer (VIN) als kernveld.
-- - vehicles.vin uniek onder actieve voertuigen (gegenereerde
--   kolom vin_active + unique index, NULL voor inactief/leeg).
-- - fleet_vehicles.vin (aankoopregistratie) en invoices.vin
--   (verkoop/margeregeling + factuurvermelding) als nieuwe kolommen.
-- - Fictieve demo-VINs backfillen waar ze ontbreken, registerboek
--   demo-chassisnummers rechtzetten naar het echte voertuig-VIN.
-- Idempotent (IF NOT EXISTS / alleen lege velden vullen) zodat
-- docker_init + migratie samenvallen.

-- Normaliseer bestaande VINs (uppercase, leeg wordt NULL).
UPDATE vehicles SET vin = UPPER(TRIM(vin)) WHERE vin IS NOT NULL;
UPDATE vehicles SET vin = NULL WHERE vin = '';

-- Dubbele VINs onder actieve voertuigen: oudste record behoudt het
-- chassisnummer, latere dubbels worden leeg gemaakt zodat de unique
-- index kan ontstaan. Het voertuig zelf blijft bestaan.
UPDATE vehicles v
  JOIN vehicles o
    ON o.vin = v.vin AND o.is_active = 1 AND v.is_active = 1 AND o.id < v.id
  SET v.vin = NULL;

ALTER TABLE vehicles
  ADD COLUMN IF NOT EXISTS vin_active VARCHAR(17)
    GENERATED ALWAYS AS (
      CASE WHEN is_active = 1 AND vin IS NOT NULL AND vin <> ''
        THEN UPPER(vin) ELSE NULL END
    ) STORED;
ALTER TABLE vehicles
  ADD UNIQUE INDEX IF NOT EXISTS uk_vehicles_vin_active (vin_active);

-- Vloot/aankoop: chassisnummer bij het voertuig zelf.
ALTER TABLE fleet_vehicles
  ADD COLUMN IF NOT EXISTS vin VARCHAR(17) NULL;
ALTER TABLE fleet_vehicles
  ADD INDEX IF NOT EXISTS idx_fleet_vin (vin);

-- Factuur: chassisnummer van het verkochte/bewerkte voertuig,
-- zodat legal/PDF/UBL het kunnen vermelden zonder werkorder.
ALTER TABLE invoices
  ADD COLUMN IF NOT EXISTS vin VARCHAR(17) NULL;
ALTER TABLE invoices
  ADD INDEX IF NOT EXISTS idx_invoices_vin (vin);

-- Fictieve demo-VINs backfillen (alleen waar leeg).
UPDATE vehicles SET vin = 'WVWZZZ1KZAW000101' WHERE id = 101 AND (vin IS NULL OR vin = '');
UPDATE vehicles SET vin = 'VF1RFB00G00000102' WHERE id = 102 AND (vin IS NULL OR vin = '');
UPDATE vehicles SET vin = 'WDB90663310000103' WHERE id = 103 AND (vin IS NULL OR vin = '');
UPDATE vehicles SET vin = 'TMBAJ7NE500000104' WHERE id = 104 AND (vin IS NULL OR vin = '');
UPDATE vehicles SET vin = 'VF3YBBMFB00000105' WHERE id = 105 AND (vin IS NULL OR vin = '');
UPDATE vehicles SET vin = 'JTDKB20U000000106' WHERE id = 106 AND (vin IS NULL OR vin = '');
UPDATE vehicles SET vin = 'WDB90663310000107' WHERE id = 107 AND (vin IS NULL OR vin = '');
UPDATE fleet_vehicles SET vin = 'WF0XXXTTGX0000301' WHERE id = 101 AND (vin IS NULL OR vin = '');
UPDATE fleet_vehicles SET vin = 'WV1ZZZ2KZ00000302' WHERE id = 102 AND (vin IS NULL OR vin = '');
UPDATE fleet_vehicles SET vin = 'VF3YBBMFB00000303' WHERE id = 103 AND (vin IS NULL OR vin = '');

-- Registerboek-seed had placeholder-chassisnummers met een I erin,
-- zet ze recht naar het VIN van het voertuig met dezelfde plaat.
UPDATE garage_register gr
  JOIN vehicles v
    ON v.license_plate COLLATE utf8mb4_unicode_ci
       = gr.license_plate COLLATE utf8mb4_unicode_ci
  SET gr.chassis_number = v.vin
  WHERE gr.chassis_number LIKE 'DEMOVIN%' AND v.vin IS NOT NULL;

-- Bestaande facturen: VIN overnemen van het werkorder-voertuig.
UPDATE invoices i
  JOIN workorders w ON w.id = i.workorder_id
  JOIN vehicles v ON v.id = w.vehicle_id
  SET i.vin = v.vin
  WHERE (i.vin IS NULL OR i.vin = '') AND v.vin IS NOT NULL;
