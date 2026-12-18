-- L3: ontbrekende kolommen/tabellen (Peppol, offerteportaal, CarPass)
ALTER TABLE invoices
  ADD COLUMN peppol_status varchar(30) DEFAULT NULL,
  ADD COLUMN peppol_document_id varchar(100) DEFAULT NULL,
  ADD COLUMN peppol_sent_at datetime DEFAULT NULL,
  ADD COLUMN peppol_delivered_at datetime DEFAULT NULL,
  ADD COLUMN peppol_error text DEFAULT NULL;

ALTER TABLE customers ADD COLUMN deleted_at timestamp NULL DEFAULT NULL;

ALTER TABLE customer_portal_accounts
  ADD COLUMN must_change_password tinyint(1) DEFAULT 0,
  ADD COLUMN auto_generated tinyint(1) DEFAULT 0;

ALTER TABLE workorders
  ADD COLUMN carpass_status varchar(30) DEFAULT NULL,
  ADD COLUMN carpass_request_guid varchar(100) DEFAULT NULL,
  ADD COLUMN carpass_submitted_at datetime DEFAULT NULL;

ALTER TABLE vehicles
  ADD COLUMN carpass_last_reading int(11) DEFAULT NULL,
  ADD COLUMN carpass_last_date date DEFAULT NULL;

CREATE TABLE IF NOT EXISTS carpass_settings (
  id int(11) NOT NULL PRIMARY KEY,
  username varchar(100) DEFAULT NULL,
  password varchar(255) DEFAULT NULL,
  enterprise_number varchar(30) DEFAULT NULL,
  entered_organisation varchar(30) DEFAULT NULL,
  sandbox tinyint(1) DEFAULT 1,
  is_active tinyint(1) DEFAULT 0,
  auto_submit tinyint(1) DEFAULT 0,
  created_at timestamp NULL DEFAULT current_timestamp(),
  updated_at timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT IGNORE INTO carpass_settings (id) VALUES (1);

CREATE TABLE IF NOT EXISTS carpass_observations (
  id int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
  workorder_id int(11) DEFAULT NULL,
  vehicle_id int(11) DEFAULT NULL,
  request_guid varchar(100) DEFAULT NULL,
  vin varchar(50) DEFAULT NULL,
  license_plate varchar(20) DEFAULT NULL,
  odometer_reading int(11) DEFAULT NULL,
  odometer_reading_date date DEFAULT NULL,
  observation_type varchar(60) DEFAULT NULL,
  status varchar(30) DEFAULT NULL,
  carpass_status varchar(30) DEFAULT NULL,
  issue_type varchar(60) DEFAULT NULL,
  description_sent tinyint(1) DEFAULT 0,
  error_message text DEFAULT NULL,
  request_data longtext DEFAULT NULL,
  response_data longtext DEFAULT NULL,
  created_at timestamp NULL DEFAULT current_timestamp(),
  updated_at timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  KEY idx_carpass_wo (workorder_id),
  KEY idx_carpass_guid (request_guid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS carpass_activities (
  id int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
  main_activity varchar(60) NOT NULL DEFAULT '',
  sub_activity varchar(60) NOT NULL DEFAULT '',
  label_nl varchar(200) DEFAULT NULL,
  label_fr varchar(200) DEFAULT NULL,
  label_de varchar(200) DEFAULT NULL,
  label_en varchar(200) DEFAULT NULL,
  tyre_info_possible tinyint(1) DEFAULT 0,
  state_of_health_possible tinyint(1) DEFAULT 0,
  cached_at timestamp NULL DEFAULT current_timestamp(),
  UNIQUE KEY uq_carpass_activity (main_activity, sub_activity)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
