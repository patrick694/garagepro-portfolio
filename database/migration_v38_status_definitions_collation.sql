-- v38: status_definitions stond op utf8mb4_general_ci terwijl
-- workorder_status_history utf8mb4_unicode_ci is. De JOIN in
-- WorkorderStatusService::getHistory() gaf daardoor altijd
-- SQLSTATE 1267 (illegal mix of collations) en het
-- status-history endpoint altijd 500. De query heeft nu ook een
-- expliciete COLLATE als vangnet; deze migratie trekt het schema
-- zelf gelijk met de rest van de database.
ALTER TABLE status_definitions
  CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
