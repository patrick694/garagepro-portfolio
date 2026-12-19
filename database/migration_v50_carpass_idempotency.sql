-- v50: GP-069 — Car-Pass idempotentie in de database.
--
-- Hoogstens één actieve observatie per werkbon, afgedwongen met een
-- gegenereerde kolom + unieke sleutel in plaats van alleen een
-- SELECT-check (die twee gelijktijdige queue/retry/submit-aanvragen
-- allebei kunnen passeren). Mislukte/geweigerde observaties tellen
-- niet mee: retry hergebruikt dezelfde rij en zet hem terug op
-- queued. Idempotent: opnieuw draaien is een no-op.

-- Bestaande dubbele actieve observaties neutraliseren: de nieuwste
-- actieve rij per werkbon blijft, oudere worden 'superseded' zodat
-- de unieke sleutel kan ontstaan. Er wordt niets verwijderd.
UPDATE carpass_observations o
  JOIN carpass_observations n
    ON n.workorder_id = o.workorder_id
   AND n.id > o.id
   AND n.status IN ('queued', 'sending', 'submitted', 'ongoing',
                    'reviewing', 'waiting_div', 'processed',
                    'confirmed', 'corrected')
  SET o.status = 'superseded',
      o.error_message = COALESCE(
        o.error_message,
        'Dubbele actieve observatie geneutraliseerd (GP-069)'
      )
  WHERE o.workorder_id IS NOT NULL
    AND o.status IN ('queued', 'sending', 'submitted', 'ongoing',
                     'reviewing', 'waiting_div', 'processed',
                     'confirmed', 'corrected');

-- issue_description werd al door checkStatus geschreven maar
-- ontbrak in het schema.
ALTER TABLE carpass_observations
  ADD COLUMN IF NOT EXISTS issue_description TEXT NULL;

ALTER TABLE carpass_observations
  ADD COLUMN IF NOT EXISTS active_workorder_id INT
    GENERATED ALWAYS AS (
      CASE
        WHEN workorder_id IS NOT NULL
         AND status IN ('queued', 'sending', 'submitted', 'ongoing',
                        'reviewing', 'waiting_div', 'processed',
                        'confirmed', 'corrected')
        THEN workorder_id
        ELSE NULL
      END
    ) STORED;
ALTER TABLE carpass_observations
  ADD UNIQUE INDEX IF NOT EXISTS uq_carpass_active_workorder (active_workorder_id);
