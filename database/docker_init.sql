/*M!999999\- enable the sandbox mode */ 

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
DROP TABLE IF EXISTS `backup_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `backup_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `type` enum('full','partial') DEFAULT 'full',
  `filename` varchar(300) DEFAULT NULL,
  `size_bytes` bigint(20) DEFAULT 0,
  `tables_included` text DEFAULT NULL,
  `created_by` varchar(100) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `car_hotel_spots`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `car_hotel_spots` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `number` varchar(10) NOT NULL,
  `type` enum('binnen','buiten','overdekt') DEFAULT 'binnen',
  `status` enum('vrij','bezet','gereserveerd') DEFAULT 'vrij',
  `price` decimal(8,2) DEFAULT 0.00,
  `customer_name` varchar(200) DEFAULT NULL,
  `vehicle_info` varchar(200) DEFAULT NULL,
  `occupied_since` date DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=105 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cashbook_entries`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `cashbook_entries` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `date` date NOT NULL,
  `type` enum('in','uit') NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `description` varchar(500) NOT NULL,
  `category` varchar(100) DEFAULT NULL,
  `reference` varchar(100) DEFAULT NULL,
  `payment_method` varchar(50) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_cashbook_date` (`date`),
  KEY `idx_cashbook_type` (`type`),
  KEY `idx_cashbook_deleted_at` (`deleted_at`),
  KEY `idx_cashbook_reference` (`reference`)
) ENGINE=InnoDB AUTO_INCREMENT=105 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER `trg_cashbook_no_update`
BEFORE UPDATE ON `cashbook_entries`
FOR EACH ROW
BEGIN
    
    IF OLD.deleted_at IS NULL AND NEW.deleted_at IS NOT NULL THEN
        
        SET NEW.deleted_at = NOW();
    ELSEIF OLD.deleted_at IS NOT NULL THEN
        
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Kasboekregels die verwijderd zijn mogen niet meer gewijzigd worden';
    ELSE
        
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Kasboekregels mogen niet gewijzigd worden. Maak een correctieboeking.';
    END IF;
END 
*/;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER `trg_cashbook_no_delete`
BEFORE DELETE ON `cashbook_entries`
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
    SET MESSAGE_TEXT = 'Kasboekregels mogen niet verwijderd worden. Gebruik soft-delete (deleted_at).';
END 
*/;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
DROP TABLE IF EXISTS `coda_files`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `coda_files` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `filename` varchar(255) NOT NULL,
  `original_content` longtext NOT NULL COMMENT 'Origineel CODA-bestand (ongewijzigd bewaard)',
  `file_hash` char(64) NOT NULL COMMENT 'SHA-256 hash voor dupplicaatdetectie',
  `file_size` int(10) unsigned NOT NULL DEFAULT 0,
  `bank_name` varchar(100) DEFAULT NULL,
  `bank_bic` varchar(11) DEFAULT NULL,
  `creation_date` date DEFAULT NULL COMMENT 'Aanmaakdatum volgens CODA header',
  `upload_date` datetime NOT NULL DEFAULT current_timestamp(),
  `uploaded_by` int(10) unsigned DEFAULT NULL,
  `statement_count` int(10) unsigned NOT NULL DEFAULT 0,
  `status` enum('imported','processing','completed','error') NOT NULL DEFAULT 'imported',
  `error_message` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_file_hash` (`file_hash`),
  KEY `idx_upload_date` (`upload_date`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `coda_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `coda_settings` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `setting_key` varchar(100) NOT NULL,
  `setting_value` text DEFAULT NULL,
  `description` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_setting_key` (`setting_key`)
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `coda_statements`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `coda_statements` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `coda_file_id` int(10) unsigned NOT NULL,
  `account_number` varchar(34) NOT NULL COMMENT 'IBAN rekeningnummer',
  `account_bic` varchar(11) DEFAULT NULL,
  `account_currency` char(3) NOT NULL DEFAULT 'EUR',
  `statement_number` varchar(10) NOT NULL COMMENT 'Volgnummer bankafschrift',
  `sequence_number` varchar(10) DEFAULT NULL,
  `opening_balance` decimal(15,2) NOT NULL DEFAULT 0.00,
  `closing_balance` decimal(15,2) NOT NULL DEFAULT 0.00,
  `opening_date` date DEFAULT NULL,
  `closing_date` date DEFAULT NULL,
  `transaction_count` int(10) unsigned NOT NULL DEFAULT 0,
  `total_debit` decimal(15,2) NOT NULL DEFAULT 0.00,
  `total_credit` decimal(15,2) NOT NULL DEFAULT 0.00,
  `is_balanced` tinyint(1) NOT NULL DEFAULT 1 COMMENT 'opening + credits - debits = closing',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_statement` (`account_number`,`statement_number`,`closing_date`),
  KEY `coda_file_id` (`coda_file_id`),
  KEY `idx_account` (`account_number`),
  KEY `idx_closing_date` (`closing_date`),
  CONSTRAINT `coda_statements_ibfk_1` FOREIGN KEY (`coda_file_id`) REFERENCES `coda_files` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `coda_transactions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `coda_transactions` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `statement_id` int(10) unsigned NOT NULL,
  `coda_file_id` int(10) unsigned NOT NULL,
  `sequence_number` varchar(10) NOT NULL,
  `detail_number` varchar(4) DEFAULT '0000',
  `bank_reference` varchar(50) DEFAULT NULL,
  `transaction_date` date NOT NULL,
  `value_date` date DEFAULT NULL,
  `amount` decimal(15,2) NOT NULL COMMENT 'Positief=credit, Negatief=debet',
  `transaction_type` varchar(10) DEFAULT NULL COMMENT 'CODA transactietype',
  `transaction_family` varchar(10) DEFAULT NULL,
  `transaction_code` varchar(10) DEFAULT NULL,
  `transaction_category` varchar(10) DEFAULT NULL,
  `type_description` varchar(255) DEFAULT NULL,
  `counterparty_name` varchar(255) DEFAULT NULL,
  `counterparty_account` varchar(34) DEFAULT NULL COMMENT 'IBAN tegenpartij',
  `counterparty_bic` varchar(11) DEFAULT NULL,
  `communication` text DEFAULT NULL COMMENT 'Vrije mededeling',
  `structured_communication` varchar(25) DEFAULT NULL COMMENT 'Gestructureerde mededeling (OGM)',
  `ogm_type` varchar(10) DEFAULT NULL COMMENT 'OGM type (101=Belgisch standaard)',
  `matched_invoice_id` int(11) DEFAULT NULL,
  `match_type` enum('ogm','reference','amount','manual','none') NOT NULL DEFAULT 'none',
  `match_confidence` decimal(5,2) DEFAULT NULL COMMENT 'Percentage zekerheid 0-100',
  `matched_at` datetime DEFAULT NULL,
  `matched_by` int(10) unsigned DEFAULT NULL,
  `is_reconciled` tinyint(1) NOT NULL DEFAULT 0,
  `reconciled_at` datetime DEFAULT NULL,
  `reconciled_by` int(10) unsigned DEFAULT NULL,
  `cashbook_entry_id` int(10) unsigned DEFAULT NULL,
  `raw_data` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL COMMENT 'Originele CODA record data' CHECK (json_valid(`raw_data`)),
  `notes` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `statement_id` (`statement_id`),
  KEY `coda_file_id` (`coda_file_id`),
  KEY `idx_transaction_date` (`transaction_date`),
  KEY `idx_structured_comm` (`structured_communication`),
  KEY `idx_match_type` (`match_type`),
  KEY `idx_reconciled` (`is_reconciled`),
  KEY `idx_counterparty` (`counterparty_account`),
  KEY `idx_amount` (`amount`),
  KEY `idx_matched_invoice` (`matched_invoice_id`),
  UNIQUE KEY `uq_coda_cashbook_entry` (`cashbook_entry_id`),
  CONSTRAINT `coda_transactions_ibfk_1` FOREIGN KEY (`statement_id`) REFERENCES `coda_statements` (`id`) ON DELETE CASCADE,
  CONSTRAINT `coda_transactions_ibfk_2` FOREIGN KEY (`coda_file_id`) REFERENCES `coda_files` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_coda_matched_invoice` FOREIGN KEY (`matched_invoice_id`) REFERENCES `invoices` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `company_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `company_settings` (
  `id` int(10) unsigned NOT NULL DEFAULT 1,
  `company_name` varchar(255) NOT NULL DEFAULT '',
  `legal_form` varchar(100) NOT NULL DEFAULT '',
  `address` varchar(255) NOT NULL DEFAULT '',
  `postal_code` varchar(20) NOT NULL DEFAULT '',
  `city` varchar(100) NOT NULL DEFAULT '',
  `phone` varchar(50) NOT NULL DEFAULT '',
  `email` varchar(255) NOT NULL DEFAULT '',
  `vat_number` varchar(50) NOT NULL DEFAULT '',
  `iban` varchar(50) NOT NULL DEFAULT '',
  `website` varchar(255) NOT NULL DEFAULT '',
  `logo_url` varchar(500) NOT NULL DEFAULT '',
  `legal_name` varchar(255) NOT NULL DEFAULT '',
  `kbo_number` varchar(50) NOT NULL DEFAULT '',
  `erkenning` varchar(100) NOT NULL DEFAULT '',
  `invoice_footer` text NULL,
  `bic` varchar(20) NOT NULL DEFAULT '',
  `default_vat_rate` int NOT NULL DEFAULT 21,
  `payment_days` int NOT NULL DEFAULT 30,
  `invoice_prefix` varchar(20) NOT NULL DEFAULT 'F-',
  `workorder_prefix` varchar(20) NOT NULL DEFAULT 'WO-',
  `labor_rate` decimal(8,2) NOT NULL DEFAULT 60.00,
  `payment_note` text NULL,
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  CONSTRAINT `chk_single_row` CHECK (`id` = 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `contracts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `contracts` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `contract_number` varchar(20) NOT NULL,
  `customer_id` int(11) DEFAULT NULL,
  `customer_name` varchar(200) DEFAULT '',
  `type` enum('onderhoud','verhuur','stalling','fleet') NOT NULL DEFAULT 'onderhoud',
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `frequency` enum('maandelijks','driemaandelijks','jaarlijks') DEFAULT 'maandelijks',
  `status` enum('actief','verlopen','opgezegd') DEFAULT 'actief',
  `auto_invoice` tinyint(1) DEFAULT 0,
  `description` text DEFAULT NULL,
  `auto_renewal` tinyint(1) DEFAULT 0,
  `renewal_status` varchar(50) DEFAULT NULL,
  `warning_sent` tinyint(1) DEFAULT 0,
  `last_auto_invoice_period` varchar(20) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `contract_number` (`contract_number`),
  KEY `idx_contract_status` (`status`),
  KEY `idx_contract_end` (`end_date`),
  KEY `idx_contracts_customer_id` (`customer_id`),
  CONSTRAINT `fk_contracts_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=104 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `customer_approvals`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `customer_approvals` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `workorder_id` int(11) NOT NULL,
  `revision_id` int(11) DEFAULT NULL,
  `approval_type` enum('quote','extra_work','cost_increase','timeline_extension') NOT NULL,
  `description` longtext NOT NULL,
  `estimated_cost` decimal(10,2) DEFAULT 0.00,
  `status` enum('pending','approved','rejected','expired') DEFAULT 'pending',
  `approved_at` datetime DEFAULT NULL,
  `rejected_at` datetime DEFAULT NULL,
  `approved_by_name` varchar(100) DEFAULT NULL,
  `approved_by_email` varchar(255) DEFAULT NULL,
  `approval_method` enum('email','phone','portal','in_person') DEFAULT NULL,
  `rejection_reason` longtext DEFAULT NULL,
  `expires_at` datetime DEFAULT NULL,
  `reminder_sent_at` datetime DEFAULT NULL,
  `created_by` int(11) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_workorder` (`workorder_id`),
  KEY `idx_status` (`status`),
  KEY `fk_approval_revision` (`revision_id`),
  CONSTRAINT `fk_approval_revision` FOREIGN KEY (`revision_id`) REFERENCES `workorder_revisions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_approval_workorder` FOREIGN KEY (`workorder_id`) REFERENCES `workorders` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `customer_portal_accounts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `customer_portal_accounts` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `customer_id` int(11) NOT NULL,
  `email` varchar(255) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `invite_token` varchar(128) DEFAULT NULL,
  `invite_expires` datetime DEFAULT NULL,
  `last_login` datetime DEFAULT NULL,
  `login_count` int(10) unsigned DEFAULT 0,
  `reset_token` varchar(128) DEFAULT NULL,
  `reset_expires` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_portal_email` (`email`),
  KEY `idx_portal_customer` (`customer_id`),
  KEY `idx_portal_invite` (`invite_token`),
  KEY `idx_portal_reset` (`reset_token`),
  CONSTRAINT `fk_portal_accounts_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE NO ACTION
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `customer_portal_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `customer_portal_log` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `portal_account_id` int(11) NOT NULL,
  `customer_id` int(11) NOT NULL,
  `action` varchar(50) NOT NULL,
  `resource_type` varchar(30) DEFAULT NULL,
  `resource_id` int(10) unsigned DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` text DEFAULT NULL,
  `metadata` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`metadata`)),
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_log_portal` (`portal_account_id`),
  KEY `idx_log_customer` (`customer_id`),
  KEY `idx_log_action` (`action`),
  KEY `idx_log_created` (`created_at`),
  CONSTRAINT `fk_portal_log_account` FOREIGN KEY (`portal_account_id`) REFERENCES `customer_portal_accounts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_portal_log_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `customers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `customers` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `customer_number` varchar(50) DEFAULT NULL,
  `type` enum('particulier','zakelijk') DEFAULT 'particulier',
  `name` varchar(255) NOT NULL,
  `first_name` varchar(100) DEFAULT '',
  `company_name` varchar(200) DEFAULT NULL,
  `email` varchar(255) DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `address` varchar(255) DEFAULT NULL,
  `city` varchar(100) DEFAULT NULL,
  `postal_code` varchar(20) DEFAULT NULL,
  `country` varchar(100) DEFAULT 'België',
  `vat_number` varchar(50) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `gdpr_consent` tinyint(1) DEFAULT 0,
  `gdpr_consent_date` date DEFAULT NULL,
  `last_visit` date DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `gdpr_erased_at` datetime DEFAULT NULL,
  `gdpr_erased_by` int(10) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_customers_customer_number` (`customer_number`),
  KEY `idx_name` (`name`),
  KEY `idx_is_active` (`is_active`),
  KEY `idx_customers_active_name` (`is_active`,`name`),
  KEY `idx_customers_email` (`email`)
) ENGINE=InnoDB AUTO_INCREMENT=107 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `employees`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `employees` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `first_name` varchar(100) NOT NULL,
  `email` varchar(200) DEFAULT NULL,
  `phone` varchar(30) DEFAULT NULL,
  `function_title` varchar(100) DEFAULT NULL,
  `role` enum('admin','monteur','receptie','boekhouding') NOT NULL DEFAULT 'monteur',
  `hourly_rate` decimal(8,2) NOT NULL DEFAULT 0.00,
  `is_active` tinyint(1) DEFAULT 1,
  `start_date` date DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=104 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `failed_jobs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `failed_jobs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `job_id` bigint(20) unsigned DEFAULT NULL,
  `queue` varchar(100) NOT NULL,
  `job_class` varchar(255) NOT NULL,
  `payload` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`payload`)),
  `attempts` tinyint(4) NOT NULL,
  `error` text NOT NULL,
  `failed_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_failed_class` (`job_class`),
  KEY `idx_failed_at` (`failed_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `fleet_vehicles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `fleet_vehicles` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `make` varchar(50) NOT NULL,
  `model` varchar(50) NOT NULL,
  `license_plate` varchar(15) NOT NULL,
  `year` int(11) DEFAULT NULL,
  `fuel_type` varchar(20) DEFAULT 'Diesel',
  `mileage` int(11) DEFAULT 0,
  `status` enum('actief','onderhoud','inactief') DEFAULT 'actief',
  `customer_name` varchar(200) DEFAULT NULL,
  `purchase_price` decimal(12,2) DEFAULT 0.00,
  `monthly_fuel` decimal(8,2) DEFAULT 0.00,
  `monthly_maintenance` decimal(8,2) DEFAULT 0.00,
  `monthly_insurance` decimal(8,2) DEFAULT 0.00,
  `monthly_depreciation` decimal(8,2) DEFAULT 0.00,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=104 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `garage_register`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `garage_register` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `sequence_number` int(11) NOT NULL,
  `date_in` date NOT NULL,
  `date_out` date DEFAULT NULL,
  `license_plate` varchar(15) NOT NULL,
  `chassis_number` varchar(25) NOT NULL,
  `vat_number_contractor` varchar(25) DEFAULT '',
  `code` tinyint(4) NOT NULL,
  `invoice_number` varchar(30) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `is_locked` tinyint(1) DEFAULT 0,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_garagereg_seq` (`sequence_number`),
  KEY `idx_garagereg_plate` (`license_plate`),
  KEY `idx_garagereg_date` (`date_in`),
  KEY `idx_gr_chassis` (`chassis_number`)
) ENGINE=InnoDB AUTO_INCREMENT=104 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `garage_register_audit`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `garage_register_audit` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `register_id` int(11) NOT NULL,
  `action` enum('created','updated','locked','unlocked') NOT NULL,
  `changed_by` varchar(100) DEFAULT NULL,
  `old_values` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`old_values`)),
  `new_values` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`new_values`)),
  `ip_address` varchar(45) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_audit_register` (`register_id`),
  KEY `idx_audit_date` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `google_calendar_tokens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `google_calendar_tokens` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `access_token` text NOT NULL,
  `refresh_token` text NOT NULL,
  `token_type` varchar(50) DEFAULT 'Bearer',
  `expires_at` datetime NOT NULL,
  `scope` text DEFAULT NULL,
  `calendar_id` varchar(255) DEFAULT 'primary',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_user` (`user_id`),
  CONSTRAINT `google_calendar_tokens_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `invoice_emails`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `invoice_emails` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `invoice_id` int(11) NOT NULL,
  `sent_to` varchar(255) NOT NULL,
  `sent_by` int(11) DEFAULT NULL,
  `subject` varchar(500) NOT NULL,
  `body_preview` text DEFAULT NULL,
  `has_pdf` tinyint(1) DEFAULT 1,
  `status` enum('sent','failed','bounced') DEFAULT 'sent',
  `error_message` varchar(500) DEFAULT NULL,
  `gmail_message_id` varchar(255) DEFAULT NULL,
  `sent_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_ie_invoice` (`invoice_id`),
  KEY `fk_ie_user` (`sent_by`),
  CONSTRAINT `fk_ie_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ie_user` FOREIGN KEY (`sent_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `invoice_lines`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `invoice_lines` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `invoice_id` int(11) NOT NULL,
  `description` varchar(500) NOT NULL,
  `quantity` decimal(10,2) NOT NULL DEFAULT 1.00,
  `unit_price` decimal(10,2) NOT NULL DEFAULT 0.00,
  `vat_percentage` decimal(4,1) NOT NULL DEFAULT 21.0,
  `vat_amount` decimal(10,2) GENERATED ALWAYS AS (round(`quantity` * `unit_price` * `vat_percentage` / 100,2)) STORED,
  `total` decimal(10,2) GENERATED ALWAYS AS (round(`quantity` * `unit_price` * (1 + `vat_percentage` / 100),2)) STORED,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_il_invoice` (`invoice_id`),
  CONSTRAINT `fk_invoice_lines_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=106 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `invoices`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `invoices` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `invoice_number` varchar(30) NOT NULL,
  `type` enum('factuur','creditnota','offerte') DEFAULT 'factuur',
  `customer_id` int(11) NOT NULL,
  `workorder_id` int(11) DEFAULT NULL,
  `order_id` int(11) DEFAULT NULL COMMENT 'Koppeling met bestelling (inkoopfactuur)',
  `subtotal` decimal(10,2) DEFAULT 0.00,
  `vat_amount` decimal(10,2) DEFAULT 0.00,
  `total` decimal(10,2) DEFAULT 0.00,
  `payment_status` enum('concept','open','verstuurd','deels_betaald','betaald','vervallen','geannuleerd') DEFAULT 'concept',
  `issue_date` date NOT NULL,
  `due_date` date NOT NULL,
  `paid_date` date DEFAULT NULL,
  `payment_type` varchar(50) DEFAULT NULL,
  `sent_date` date DEFAULT NULL,
  `notes` longtext DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `tracked_status` varchar(50) DEFAULT NULL,
  `signature_requested` tinyint(1) DEFAULT 0,
  `signature_requested_at` datetime DEFAULT NULL,
  `signature_received_at` datetime DEFAULT NULL,
  `portal_visible` tinyint(1) DEFAULT 0,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `invoice_number` (`invoice_number`),
  KEY `idx_customer_id` (`customer_id`),
  KEY `idx_payment_status` (`payment_status`),
  KEY `idx_due_date` (`due_date`),
  KEY `idx_deleted_at` (`deleted_at`),
  KEY `idx_inv_status_date` (`payment_status`,`issue_date`),
  KEY `idx_invoices_portal` (`customer_id`,`portal_visible`,`type`),
  KEY `idx_invoices_workorder_id` (`workorder_id`),
  KEY `idx_invoices_customer_payment_status` (`customer_id`,`payment_status`),
  KEY `idx_invoices_payment_due_date` (`payment_status`,`due_date`),
  CONSTRAINT `invoices_ibfk_1` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`),
  CONSTRAINT `invoices_ibfk_2` FOREIGN KEY (`workorder_id`) REFERENCES `workorders` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=104 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `jobs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `jobs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `queue` varchar(100) NOT NULL DEFAULT 'default',
  `job_class` varchar(255) NOT NULL,
  `payload` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`payload`)),
  `attempts` tinyint(4) NOT NULL DEFAULT 0,
  `max_attempts` tinyint(4) NOT NULL DEFAULT 3,
  `status` enum('pending','processing','done','failed') NOT NULL DEFAULT 'pending',
  `available_at` datetime NOT NULL DEFAULT current_timestamp(),
  `started_at` datetime DEFAULT NULL,
  `finished_at` datetime DEFAULT NULL,
  `error` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_queue_status_available` (`queue`,`status`,`available_at`),
  KEY `idx_status_created` (`status`,`created_at`),
  KEY `idx_jobs_queue_status_created` (`queue`,`status`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `notifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `notifications` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL,
  `type` enum('info','warning','success','error') NOT NULL DEFAULT 'info',
  `title` varchar(255) NOT NULL,
  `message` text NOT NULL,
  `module` varchar(50) DEFAULT NULL,
  `reference_type` varchar(50) DEFAULT NULL,
  `reference_id` int(11) DEFAULT NULL,
  `dedup_key` varchar(255) DEFAULT NULL,
  `read_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_notif_user_unread` (`user_id`,`read_at`),
  KEY `idx_notif_dedup` (`dedup_key`),
  KEY `idx_notif_created` (`created_at`),
  CONSTRAINT `fk_notif_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `notifications_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `notifications_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `recipient_email` varchar(255) NOT NULL,
  `recipient_phone` varchar(20) DEFAULT NULL,
  `event_type` varchar(50) DEFAULT NULL,
  `subject` varchar(255) DEFAULT NULL,
  `body` longtext DEFAULT NULL,
  `channel` enum('EMAIL','SMS','IN_APP') DEFAULT 'EMAIL',
  `status` enum('PENDING','SENT','DELIVERED','FAILED') DEFAULT 'PENDING',
  `error_message` varchar(512) DEFAULT NULL,
  `sent_at` timestamp NULL DEFAULT NULL,
  `read_at` timestamp NULL DEFAULT NULL,
  `reference_type` varchar(50) DEFAULT NULL,
  `reference_id` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_event_type` (`event_type`),
  KEY `idx_status` (`status`),
  KEY `idx_recipient_email` (`recipient_email`),
  KEY `idx_created_at` (`created_at`),
  KEY `idx_notifications_created_status` (`created_at`,`status`),
  KEY `idx_notifications_event_status_created` (`event_type`,`status`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `order_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `order_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) NOT NULL,
  `stock_item_id` int(11) DEFAULT NULL COMMENT 'Koppeling met voorraad',
  `part_code` varchar(100) NOT NULL,
  `part_name` varchar(255) DEFAULT NULL,
  `quantity` int(11) NOT NULL DEFAULT 1,
  `unit_price` decimal(10,2) NOT NULL DEFAULT 0.00,
  `total_price` decimal(10,2) GENERATED ALWAYS AS (`quantity` * `unit_price`) STORED,
  `received_quantity` int(11) DEFAULT 0 COMMENT 'Ontvangen aantal',
  `is_received` tinyint(1) DEFAULT 0 COMMENT 'Volledig ontvangen?',
  `currency` varchar(3) DEFAULT 'EUR',
  `supplier_part_code` varchar(100) DEFAULT NULL,
  `notes` longtext DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `is_on_workorder` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1 = afkomstig van werkorder-regel via createFromWorkOrder',
  `workorder_line_id` int(11) DEFAULT NULL COMMENT 'FK naar workorder_lines.id — NULL bij handmatige inkoop',
  PRIMARY KEY (`id`),
  KEY `idx_order_id` (`order_id`),
  KEY `idx_part_code` (`part_code`),
  KEY `idx_stock_item_id` (`stock_item_id`),
  KEY `fk_oi_workorder_line` (`workorder_line_id`),
  CONSTRAINT `fk_oi_workorder_line` FOREIGN KEY (`workorder_line_id`) REFERENCES `workorder_lines` (`id`) ON DELETE SET NULL,
  CONSTRAINT `order_items_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE,
  CONSTRAINT `order_items_ibfk_2` FOREIGN KEY (`stock_item_id`) REFERENCES `stock_items` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=103 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `order_status_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `order_status_history` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) NOT NULL,
  `old_status` varchar(20) DEFAULT NULL,
  `new_status` varchar(20) NOT NULL,
  `changed_by` int(11) DEFAULT NULL,
  `notes` varchar(500) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_order_id` (`order_id`),
  KEY `idx_created_at` (`created_at`),
  CONSTRAINT `fk_osh_order_restrict` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE NO ACTION
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `orders`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `orders` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_number` varchar(30) NOT NULL COMMENT 'BES-2026-0001',
  `supplier_id` int(11) NOT NULL,
  `workorder_id` int(11) DEFAULT NULL COMMENT 'Optionele koppeling met werkorder',
  `supplier_reference` varchar(255) DEFAULT NULL COMMENT 'Referentie bij leverancier',
  `subtotal` decimal(10,2) DEFAULT 0.00,
  `vat_amount` decimal(10,2) DEFAULT 0.00,
  `total_price` decimal(10,2) DEFAULT 0.00,
  `currency` varchar(3) DEFAULT 'EUR',
  `vat_percentage` decimal(5,2) DEFAULT 21.00,
  `status` enum('CONCEPT','ORDERED','CONFIRMED','SHIPPED','PARTIALLY_DELIVERED','DELIVERED','CANCELLED') DEFAULT 'CONCEPT',
  `expected_delivery` date DEFAULT NULL,
  `actual_delivery_date` date DEFAULT NULL,
  `ordered_at` timestamp NULL DEFAULT NULL COMMENT 'Moment van bestellen',
  `delivered_at` timestamp NULL DEFAULT NULL COMMENT 'Moment van levering',
  `tracking_number` varchar(255) DEFAULT NULL,
  `hide_prices` tinyint(1) DEFAULT 0 COMMENT 'Prijzen verbergen op bestelbon',
  `notes` longtext DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `order_number` (`order_number`),
  KEY `idx_status` (`status`),
  KEY `idx_workorder_id` (`workorder_id`),
  KEY `idx_supplier_id` (`supplier_id`),
  KEY `idx_created_at` (`created_at`),
  KEY `idx_orders_supplier_status` (`supplier_id`,`status`),
  KEY `idx_orders_workorder_status` (`workorder_id`,`status`),
  KEY `idx_orders_deleted_at` (`deleted_at`),
  KEY `idx_orders_status_created` (`status`,`created_at`),
  CONSTRAINT `orders_ibfk_1` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`),
  CONSTRAINT `orders_ibfk_2` FOREIGN KEY (`workorder_id`) REFERENCES `workorders` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=103 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `peppol_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `peppol_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `invoice_id` int(11) NOT NULL,
  `action` varchar(50) NOT NULL,
  `storecove_id` varchar(100) DEFAULT NULL,
  `request_data` longtext DEFAULT NULL,
  `response_data` longtext DEFAULT NULL,
  `error_message` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_peppol_invoice` (`invoice_id`),
  KEY `idx_peppol_created` (`created_at`),
  CONSTRAINT `fk_peppol_invoice_restrict` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE NO ACTION
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `planning_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `planning_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `employee_id` int(11) NOT NULL,
  `employee_name` varchar(200) DEFAULT '',
  `workorder_id` int(11) DEFAULT NULL,
  `title` varchar(300) NOT NULL,
  `description` text DEFAULT NULL,
  `date` date NOT NULL,
  `start_time` varchar(5) NOT NULL DEFAULT '08:00',
  `end_time` varchar(5) NOT NULL DEFAULT '17:00',
  `color` varchar(10) DEFAULT '#3B82F6',
  `status` enum('gepland','bezig','afgerond','geannuleerd') DEFAULT 'gepland',
  `google_event_id` varchar(255) DEFAULT NULL,
  `google_synced_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_planning_date` (`date`),
  KEY `idx_planning_employee` (`employee_id`),
  KEY `idx_google_event` (`google_event_id`),
  KEY `fk_planning_items_workorder` (`workorder_id`),
  CONSTRAINT `fk_planning_items_employee` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`) ON DELETE NO ACTION,
  CONSTRAINT `fk_planning_items_workorder` FOREIGN KEY (`workorder_id`) REFERENCES `workorders` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=105 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `quote_portal_emails`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `quote_portal_emails` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `invoice_id` int(11) NOT NULL,
  `customer_id` int(11) DEFAULT NULL,
  `portal_account_id` int(11) DEFAULT NULL,
  `email_to` varchar(255) NOT NULL,
  `email_type` varchar(50) DEFAULT NULL,
  `sent_by_user_id` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_quote_email_invoice` (`invoice_id`),
  KEY `idx_quote_email_customer` (`customer_id`),
  KEY `fk_quote_email_sent_by` (`sent_by_user_id`),
  CONSTRAINT `fk_quote_email_sent_by` FOREIGN KEY (`sent_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `quote_signatures`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `quote_signatures` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `invoice_id` int(11) NOT NULL,
  `customer_id` int(11) NOT NULL,
  `portal_account_id` int(11) NOT NULL,
  `signature_data` mediumtext NOT NULL COMMENT 'Base64-encoded PNG van de handtekening',
  `signer_name` varchar(255) NOT NULL COMMENT 'Naam bij ondertekening',
  `signer_ip` varchar(45) NOT NULL COMMENT 'IPv4 of IPv6',
  `user_agent` text DEFAULT NULL COMMENT 'Browser user-agent',
  `signed_at` datetime NOT NULL DEFAULT current_timestamp(),
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_sig_invoice` (`invoice_id`),
  KEY `idx_sig_customer` (`customer_id`),
  KEY `idx_sig_portal` (`portal_account_id`),
  CONSTRAINT `fk_quote_sig_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_quote_sig_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_quote_sig_portal` FOREIGN KEY (`portal_account_id`) REFERENCES `customer_portal_accounts` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rate_limits`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rate_limits` (
  `cache_key` varchar(255) NOT NULL,
  `requests` int(10) unsigned NOT NULL DEFAULT 1,
  `window_start` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`cache_key`),
  KEY `idx_window_start` (`window_start`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `replacement_vehicles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `replacement_vehicles` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `make` varchar(50) NOT NULL,
  `model` varchar(50) NOT NULL,
  `license_plate` varchar(15) NOT NULL,
  `fuel_type` varchar(20) DEFAULT 'Diesel',
  `mileage` int(11) DEFAULT 0,
  `status` enum('beschikbaar','verhuurd','onderhoud') DEFAULT 'beschikbaar',
  `daily_rate` decimal(8,2) DEFAULT 0.00,
  `color` varchar(30) DEFAULT NULL,
  `renter` varchar(200) DEFAULT NULL,
  `rental_start` date DEFAULT NULL,
  `rental_end` date DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=104 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `schema_migrations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `schema_migrations` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `filename` varchar(255) NOT NULL,
  `applied_at` timestamp NULL DEFAULT current_timestamp(),
  `checksum` varchar(64) DEFAULT NULL,
  `execution_time_ms` int(11) DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `filename` (`filename`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- docker_init bevat het volledige schema t/m de laatste migratie: markeer ze als applied
INSERT IGNORE INTO `schema_migrations` (`filename`) VALUES
  ('migration_v3.sql'),
  ('migration_v4_google_calendar.sql'),
  ('migration_v9_missing_tables.sql'),
  ('migration_v10_data_integrity.sql'),
  ('migration_v11_company_settings.sql'),
  ('migration_v12_gdpr_columns.sql'),
  ('migration_v13_customer_portal.sql'),
  ('migration_v14_coda_bank_import.sql'),
  ('migration_v15_foreign_keys.sql'),
  ('migration_v16_notifications_email.sql'),
  ('migration_v17_bidirectional_workflow.sql'),
  ('migration_v18_job_queue.sql'),
  ('migration_v19_rate_limits.sql'),
  ('migration_v19_workorder_indexes.sql'),
  ('migration_v20_inkoop_schema.sql'),
  ('migration_v21_performance_indexes.sql'),
  ('migration_v22_fix_role_enum.sql'),
  ('migration_v23_customer_number.sql'),
  ('migration_v24_keurings_datum.sql'),
  ('migration_v25_missing_columns.sql'),
  ('migration_v26_invoice_enum.sql'),
  ('migration_v27_order_status.sql'),
  ('migration_v28_missing_tables.sql'),
  ('migration_v29_stock_link.sql'),
  ('migration_v30_p2_settings.sql'),
  ('migration_v31_settings_tables.sql'),
  ('migration_v32_refresh_tokens.sql'),
  ('migration_v33_revision_transitions.sql'),
  ('migration_v34_batch6.sql'),
  ('migration_v35_data_integrity.sql'),
  ('migration_v36_coda_cashbook_unique.sql'),
  ('migration_v37_notifications_deleted_at.sql'),
  ('migration_v38_status_definitions_collation.sql'),
  ('migration_v39_belgian_legislation.sql'),
  ('migration_v40_workorder_inspections.sql'),
  ('migration_v41_remaining_points.sql'),
  ('migration_v42_vin_chassis.sql'),
  ('migration_v43_vin_register_fix.sql'),
  ('migration_v44_invoice_workorder_unique.sql'),
  ('migration_v45_auth_hardening.sql'),
  ('migration_v46_must_change_password.sql'),
  ('migration_v47_restore_cashbook_trigger.sql'),
  ('migration_v48_invoice_null_hardening.sql'),
  ('migration_v49_peppol_buyer_reference.sql'),
  ('migration_v50_carpass_idempotency.sql'),
  ('migration_v51_delivered_status.sql');
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sepay_transactions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `sepay_transactions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `factuur_id` int(11) DEFAULT NULL,
  `werkorder_id` int(11) DEFAULT NULL,
  `transaction_ref` varchar(100) NOT NULL,
  `merchant_ref` varchar(100) DEFAULT NULL,
  `amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `status` varchar(30) NOT NULL DEFAULT 'pending',
  `sepay_status` varchar(50) DEFAULT NULL,
  `terminal_ip` varchar(45) DEFAULT NULL,
  `terminal_port` int(11) DEFAULT NULL,
  `message` text DEFAULT NULL,
  `transaction_error` text DEFAULT NULL,
  `transaction_result` text DEFAULT NULL,
  `request_data` longtext DEFAULT NULL,
  `response_data` longtext DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_sepay_transaction_ref` (`transaction_ref`),
  KEY `idx_sepay_factuur` (`factuur_id`),
  KEY `idx_sepay_status` (`status`),
  KEY `idx_sepay_werkorder` (`werkorder_id`),
  CONSTRAINT `fk_sepay_workorder` FOREIGN KEY (`werkorder_id`) REFERENCES `workorders` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `status_definitions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `status_definitions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `status_code` varchar(50) NOT NULL,
  `display_name` varchar(100) NOT NULL,
  `can_transition_to` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`can_transition_to`)),
  `requires_approval` tinyint(1) DEFAULT 0,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `status_code` (`status_code`),
  KEY `idx_status_active` (`is_active`,`sort_order`)
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `stock_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `stock_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `part_code` varchar(100) NOT NULL,
  `part_number` varchar(100) DEFAULT NULL,
  `part_name` varchar(255) NOT NULL,
  `ean` varchar(20) DEFAULT NULL,
  `category` varchar(100) DEFAULT NULL,
  `quantity` int(11) DEFAULT 0,
  `quantity_in_stock` int(11) DEFAULT NULL,
  `minimum_quantity` int(11) DEFAULT 10,
  `minimum_stock` int(11) DEFAULT NULL,
  `reorder_quantity` int(11) DEFAULT 50,
  `unit_cost` decimal(10,2) DEFAULT NULL,
  `purchase_price` decimal(10,2) DEFAULT NULL,
  `sell_price` decimal(10,2) DEFAULT NULL,
  `vat_percentage` decimal(4,1) DEFAULT 21.0,
  `location` varchar(100) DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `supplier_id` int(11) DEFAULT NULL,
  `last_updated` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `part_code` (`part_code`),
  KEY `idx_quantity` (`quantity`),
  KEY `idx_category` (`category`),
  KEY `idx_supplier_id` (`supplier_id`),
  CONSTRAINT `stock_items_ibfk_1` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=109 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `stock_movements`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `stock_movements` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `stock_id` int(11) NOT NULL,
  `quantity` int(11) NOT NULL,
  `type` enum('IN','OUT','ADJUSTMENT') NOT NULL,
  `reference_type` varchar(50) DEFAULT NULL COMMENT 'order, werkorder, handmatig',
  `reference_id` int(11) DEFAULT NULL,
  `notes` varchar(255) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `supplier_order_id` int(11) DEFAULT NULL COMMENT 'FK naar orders.id — bij inkoop via receiveItems()',
  PRIMARY KEY (`id`),
  KEY `idx_stock_id` (`stock_id`),
  KEY `idx_type` (`type`),
  KEY `idx_reference` (`reference_type`,`reference_id`),
  KEY `idx_created_at` (`created_at`),
  KEY `idx_stock_movements_stock_created` (`stock_id`,`created_at`),
  CONSTRAINT `stock_movements_ibfk_1` FOREIGN KEY (`stock_id`) REFERENCES `stock_items` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `supplier_contacts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `supplier_contacts` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `supplier_id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `function_title` varchar(100) DEFAULT NULL,
  `email` varchar(255) DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `mobile` varchar(20) DEFAULT NULL,
  `is_primary` tinyint(1) DEFAULT 0,
  `notes` varchar(500) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_supplier_id` (`supplier_id`),
  CONSTRAINT `supplier_contacts_ibfk_1` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `supplier_credentials`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `supplier_credentials` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `supplier_id` int(11) NOT NULL,
  `api_key` varchar(512) DEFAULT NULL,
  `api_endpoint` varchar(255) DEFAULT NULL,
  `portal_url` varchar(255) DEFAULT NULL COMMENT 'URL leveranciersportaal',
  `username` varchar(255) DEFAULT NULL,
  `password` varchar(512) DEFAULT NULL,
  `auth_token` varchar(1024) DEFAULT NULL,
  `token_expires_at` timestamp NULL DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `supplier_id` (`supplier_id`),
  KEY `idx_is_active` (`is_active`),
  CONSTRAINT `supplier_credentials_ibfk_1` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `suppliers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `suppliers` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `supplier_number` varchar(20) NOT NULL COMMENT 'Leverancierscode (L-0234)',
  `name` varchar(255) NOT NULL,
  `contact_person` varchar(255) DEFAULT NULL,
  `email` varchar(255) NOT NULL,
  `email_invoicing` varchar(255) DEFAULT NULL COMMENT 'E-mail voor facturatie',
  `email_orders` varchar(255) DEFAULT NULL COMMENT 'E-mail voor bestellingen',
  `phone` varchar(20) DEFAULT NULL,
  `phone2` varchar(20) DEFAULT NULL COMMENT 'Tweede telefoonnummer',
  `mobile` varchar(20) DEFAULT NULL COMMENT 'GSM-nummer',
  `website` varchar(255) DEFAULT NULL,
  `address` varchar(255) DEFAULT NULL,
  `postal_code` varchar(20) DEFAULT NULL,
  `city` varchar(100) DEFAULT NULL,
  `country` varchar(100) DEFAULT 'België',
  `language` varchar(20) DEFAULT 'Nederlands' COMMENT 'Taalvoorkeur communicatie',
  `vat_number` varchar(50) DEFAULT NULL COMMENT 'BTW-nummer',
  `vat_percentage` decimal(5,2) DEFAULT 21.00 COMMENT 'BTW percentage',
  `customer_number` varchar(100) DEFAULT NULL COMMENT 'Ons klantnummer bij leverancier',
  `iban` varchar(34) DEFAULT NULL COMMENT 'Rekeningnummer (IBAN)',
  `category` enum('onderdelen','elektronica','banden','olie_vloeistoffen','carrosserie','gereedschap','diensten','overig') DEFAULT 'onderdelen',
  `type` enum('leverancier','fabrikant','beide') NOT NULL DEFAULT 'leverancier',
  `result_account` varchar(100) DEFAULT NULL COMMENT 'Resultatenrekening aankoop',
  `hide_prices_on_order` tinyint(1) DEFAULT 0 COMMENT 'Prijzen op bestelbon verbergen',
  `avg_delivery_days` int(11) DEFAULT 3 COMMENT 'Gemiddelde levertijd in werkdagen',
  `payment_terms` int(11) DEFAULT 30 COMMENT 'Betalingstermijn in dagen',
  `minimum_order_amount` decimal(10,2) DEFAULT 0.00 COMMENT 'Minimum bestelbedrag in EUR',
  `status` enum('actief','inactief','geblokkeerd') DEFAULT 'actief',
  `notes` longtext DEFAULT NULL COMMENT 'Memo / interne opmerkingen',
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `supplier_number` (`supplier_number`),
  KEY `idx_name` (`name`),
  KEY `idx_category` (`category`),
  KEY `idx_status` (`status`),
  KEY `idx_is_active` (`is_active`),
  KEY `idx_vat_number` (`vat_number`)
) ENGINE=InnoDB AUTO_INCREMENT=104 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `time_entries`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `time_entries` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `employee_id` int(11) NOT NULL,
  `employee_name` varchar(200) DEFAULT '',
  `workorder_id` int(11) DEFAULT NULL,
  `workorder_number` varchar(20) DEFAULT NULL,
  `date` date NOT NULL,
  `start_time` varchar(5) NOT NULL,
  `end_time` varchar(5) DEFAULT NULL,
  `break_minutes` int(11) DEFAULT 0,
  `total_hours` decimal(6,2) DEFAULT 0.00,
  `description` text DEFAULT NULL,
  `status` enum('actief','afgerond') DEFAULT 'actief',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_time_date` (`date`),
  KEY `idx_time_employee` (`employee_id`),
  KEY `fk_time_entries_workorder` (`workorder_id`),
  CONSTRAINT `fk_time_entries_employee` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`) ON DELETE NO ACTION,
  CONSTRAINT `fk_time_entries_workorder` FOREIGN KEY (`workorder_id`) REFERENCES `workorders` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=104 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `token_blacklist`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `token_blacklist` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `token_hash` varchar(255) NOT NULL,
  `expires_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_token_blacklist_user` (`user_id`),
  KEY `idx_token_blacklist_hash` (`token_hash`),
  CONSTRAINT `fk_token_blacklist_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `email` varchar(255) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `name` varchar(255) NOT NULL,
  `role` enum('admin','monteur','receptie','boekhouding') NOT NULL DEFAULT 'monteur',
  `is_active` tinyint(1) DEFAULT 1,
  `last_login` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`),
  KEY `idx_role` (`role`),
  KEY `idx_is_active` (`is_active`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `v_coda_unreconciled`;
/*!50001 DROP VIEW IF EXISTS `v_coda_unreconciled`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
/*!50001 CREATE VIEW `v_coda_unreconciled` AS SELECT
 NULL AS `id`,
 NULL AS `transaction_date`,
 NULL AS `amount`,
 NULL AS `counterparty_name`,
 NULL AS `counterparty_account`,
 NULL AS `communication`,
 NULL AS `structured_communication`,
 NULL AS `match_type`,
 NULL AS `match_confidence`,
 NULL AS `matched_invoice_id`,
 NULL AS `account_number`,
 NULL AS `filename` */;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `v_low_stock_items`;
/*!50001 DROP VIEW IF EXISTS `v_low_stock_items`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
/*!50001 CREATE VIEW `v_low_stock_items` AS SELECT
 NULL AS `id`,
 NULL AS `part_code`,
 NULL AS `part_name`,
 NULL AS `quantity`,
 NULL AS `minimum_quantity`,
 NULL AS `quantity_needed`,
 NULL AS `supplier_id`,
 NULL AS `supplier_name`,
 NULL AS `supplier_number` */;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `v_order_summary`;
/*!50001 DROP VIEW IF EXISTS `v_order_summary`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
/*!50001 CREATE VIEW `v_order_summary` AS SELECT
 NULL AS `order_date`,
 NULL AS `order_count`,
 NULL AS `supplier_count`,
 NULL AS `total_amount`,
 NULL AS `workorder_count` */;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `v_pending_approvals`;
/*!50001 DROP VIEW IF EXISTS `v_pending_approvals`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
/*!50001 CREATE VIEW `v_pending_approvals` AS SELECT
 NULL AS `workorder_id`,
 NULL AS `workorder_number`,
 NULL AS `customer_name`,
 NULL AS `workorder_status`,
 NULL AS `approval_id`,
 NULL AS `approval_type`,
 NULL AS `estimated_cost`,
 NULL AS `approval_status`,
 NULL AS `created_at` */;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `v_pending_orders`;
/*!50001 DROP VIEW IF EXISTS `v_pending_orders`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
/*!50001 CREATE VIEW `v_pending_orders` AS SELECT
 NULL AS `id`,
 NULL AS `order_number`,
 NULL AS `supplier_id`,
 NULL AS `supplier_name`,
 NULL AS `supplier_number`,
 NULL AS `workorder_id`,
 NULL AS `workorder_number`,
 NULL AS `status`,
 NULL AS `total_price`,
 NULL AS `expected_delivery`,
 NULL AS `created_at`,
 NULL AS `items_count` */;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `v_supplier_overview`;
/*!50001 DROP VIEW IF EXISTS `v_supplier_overview`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
/*!50001 CREATE VIEW `v_supplier_overview` AS SELECT
 NULL AS `id`,
 NULL AS `supplier_number`,
 NULL AS `name`,
 NULL AS `category`,
 NULL AS `status`,
 NULL AS `city`,
 NULL AS `country`,
 NULL AS `avg_delivery_days`,
 NULL AS `total_orders`,
 NULL AS `active_orders`,
 NULL AS `total_spend`,
 NULL AS `last_order_date` */;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `vehicles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `vehicles` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `customer_id` int(11) DEFAULT NULL,
  `license_plate` varchar(20) NOT NULL,
  `vin` varchar(17) DEFAULT NULL,
  `make` varchar(100) DEFAULT NULL,
  `model` varchar(100) DEFAULT NULL,
  `year` int(11) DEFAULT NULL,
  `fuel_type` enum('benzine','diesel','elektrisch','hybride','lpg') DEFAULT 'benzine',
  `mileage` int(11) DEFAULT 0,
  `color` varchar(50) DEFAULT NULL,
  `notes` longtext DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `is_active` tinyint(1) DEFAULT 1,
  `eerste_inschrijving` date DEFAULT NULL,
  `keurings_datum` date DEFAULT NULL,
  `verzekering` varchar(100) DEFAULT NULL,
  `carpass_id` varchar(50) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_license_plate` (`license_plate`),
  KEY `idx_customer_id` (`customer_id`),
  KEY `idx_vin` (`vin`),
  KEY `idx_vehicles_customer_active` (`customer_id`,`is_active`),
  CONSTRAINT `vehicles_ibfk_1` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=108 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `workorder_lines`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `workorder_lines` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `workorder_id` int(11) NOT NULL,
  `type` enum('arbeid','onderdeel','extern') NOT NULL DEFAULT 'onderdeel',
  `description` varchar(500) NOT NULL,
  `quantity` decimal(10,2) NOT NULL DEFAULT 1.00,
  `unit_price` decimal(10,2) NOT NULL DEFAULT 0.00,
  `vat_percentage` decimal(4,1) NOT NULL DEFAULT 21.0,
  `total` decimal(10,2) GENERATED ALWAYS AS (`quantity` * `unit_price`) STORED,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `from_stock` tinyint(1) DEFAULT 0,
  `stock_item_id` int(11) DEFAULT NULL,
  `is_ordered` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_wol_workorder` (`workorder_id`),
  KEY `idx_wol_stock` (`stock_item_id`),
  CONSTRAINT `fk_workorder_lines_workorder` FOREIGN KEY (`workorder_id`) REFERENCES `workorders` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_wol_stock` FOREIGN KEY (`stock_item_id`) REFERENCES `stock_items` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=110 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `workorder_revisions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `workorder_revisions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `workorder_id` int(11) NOT NULL,
  `revision_number` int(11) NOT NULL DEFAULT 1,
  `reason` enum('extra_damage_found','parts_unavailable','additional_work_needed','customer_request','estimate_adjustment') NOT NULL DEFAULT 'extra_damage_found',
  `description` longtext NOT NULL,
  `internal_notes` longtext DEFAULT NULL,
  `additional_cost_estimate` decimal(10,2) DEFAULT 0.00,
  `additional_hours_estimate` decimal(8,2) DEFAULT 0.00,
  `status` enum('pending','approved','rejected','auto_approved') DEFAULT 'pending',
  `approval_date` datetime DEFAULT NULL,
  `approved_by_customer_id` int(11) DEFAULT NULL,
  `rejection_reason` longtext DEFAULT NULL,
  `from_status` varchar(50) DEFAULT NULL,
  `to_status` varchar(50) DEFAULT 'WAITING_APPROVAL',
  `created_by` int(11) NOT NULL,
  `created_by_name` varchar(100) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_workorder` (`workorder_id`),
  KEY `idx_status` (`status`),
  CONSTRAINT `fk_revision_workorder` FOREIGN KEY (`workorder_id`) REFERENCES `workorders` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `workorder_status_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `workorder_status_history` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `workorder_id` int(11) NOT NULL,
  `from_status` varchar(50) DEFAULT NULL,
  `to_status` varchar(50) NOT NULL,
  `transition_type` enum('forward','backward','skip','reset') DEFAULT 'forward',
  `reason` longtext DEFAULT NULL,
  `revision_id` int(11) DEFAULT NULL,
  `changed_by` int(11) NOT NULL,
  `changed_by_name` varchar(100) DEFAULT NULL,
  `changed_by_role` varchar(50) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_workorder` (`workorder_id`),
  KEY `idx_created_at` (`created_at`),
  KEY `fk_status_history_revision` (`revision_id`),
  KEY `idx_history_workorder_created` (`workorder_id`,`created_at`),
  CONSTRAINT `fk_status_history_revision` FOREIGN KEY (`revision_id`) REFERENCES `workorder_revisions` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_status_history_workorder` FOREIGN KEY (`workorder_id`) REFERENCES `workorders` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `workorders`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `workorders` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `workorder_number` varchar(30) NOT NULL COMMENT 'WO-2026-0001',
  `customer_id` int(11) NOT NULL,
  `customer_name` varchar(200) DEFAULT '',
  `vehicle_id` int(11) DEFAULT NULL,
  `vehicle_info` varchar(200) DEFAULT '',
  `description` longtext DEFAULT NULL,
  `status` enum('OPEN','IN_PROGRESS','WAITING_PARTS','WAITING_APPROVAL','COMPLETED','INVOICED','CANCELLED') DEFAULT 'OPEN',
  `priority` enum('LOW','MEDIUM','HIGH','URGENT') DEFAULT 'MEDIUM',
  `assigned_to` int(11) DEFAULT NULL,
  `monteur_name` varchar(100) DEFAULT '',
  `estimated_hours` decimal(8,2) DEFAULT NULL,
  `actual_hours` decimal(8,2) DEFAULT NULL,
  `start_date` datetime DEFAULT NULL,
  `planned_date` date DEFAULT NULL,
  `expected_completion` date DEFAULT NULL,
  `estimated_completion_date` date DEFAULT NULL,
  `km_in` int(11) DEFAULT NULL,
  `km_out` int(11) DEFAULT NULL,
  `actual_completion_date` date DEFAULT NULL,
  `completed_date` date DEFAULT NULL,
  `total_cost` decimal(10,2) DEFAULT NULL,
  `estimated_cost` decimal(10,2) DEFAULT NULL,
  `actual_cost` decimal(10,2) DEFAULT NULL,
  `supplier_order_count` int(11) DEFAULT 0,
  `revision_count` int(11) DEFAULT 0,
  `current_revision_id` int(11) DEFAULT NULL,
  `pending_approval` tinyint(1) DEFAULT 0,
  `notes` longtext DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `workorder_number` (`workorder_number`),
  KEY `vehicle_id` (`vehicle_id`),
  KEY `idx_status` (`status`),
  KEY `idx_customer_id` (`customer_id`),
  KEY `idx_assigned_to` (`assigned_to`),
  KEY `idx_created_at` (`created_at`),
  KEY `idx_status_created` (`status`,`created_at`),
  KEY `idx_customer_status` (`customer_id`,`status`),
  KEY `idx_planned_date` (`planned_date`),
  CONSTRAINT `workorders_ibfk_1` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`),
  CONSTRAINT `workorders_ibfk_2` FOREIGN KEY (`vehicle_id`) REFERENCES `vehicles` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=107 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!50001 DROP VIEW IF EXISTS `v_coda_unreconciled`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `v_coda_unreconciled` AS select `ct`.`id` AS `id`,`ct`.`transaction_date` AS `transaction_date`,`ct`.`amount` AS `amount`,`ct`.`counterparty_name` AS `counterparty_name`,`ct`.`counterparty_account` AS `counterparty_account`,`ct`.`communication` AS `communication`,`ct`.`structured_communication` AS `structured_communication`,`ct`.`match_type` AS `match_type`,`ct`.`match_confidence` AS `match_confidence`,`ct`.`matched_invoice_id` AS `matched_invoice_id`,`cs`.`account_number` AS `account_number`,`cf`.`filename` AS `filename` from ((`coda_transactions` `ct` join `coda_statements` `cs` on(`ct`.`statement_id` = `cs`.`id`)) join `coda_files` `cf` on(`ct`.`coda_file_id` = `cf`.`id`)) where `ct`.`is_reconciled` = 0 order by `ct`.`transaction_date` desc */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `v_low_stock_items`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `v_low_stock_items` AS select `si`.`id` AS `id`,`si`.`part_code` AS `part_code`,`si`.`part_name` AS `part_name`,`si`.`quantity` AS `quantity`,`si`.`minimum_quantity` AS `minimum_quantity`,`si`.`minimum_quantity` - `si`.`quantity` AS `quantity_needed`,`si`.`supplier_id` AS `supplier_id`,`s`.`name` AS `supplier_name`,`s`.`supplier_number` AS `supplier_number` from (`stock_items` `si` left join `suppliers` `s` on(`si`.`supplier_id` = `s`.`id`)) where `si`.`quantity` <= `si`.`minimum_quantity` and `si`.`quantity` >= 0 order by `si`.`quantity` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `v_order_summary`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `v_order_summary` AS select cast(`o`.`created_at` as date) AS `order_date`,count(distinct `o`.`id`) AS `order_count`,count(distinct `o`.`supplier_id`) AS `supplier_count`,sum(`o`.`total_price`) AS `total_amount`,count(distinct `o`.`workorder_id`) AS `workorder_count` from `orders` `o` where `o`.`status` <> 'CANCELLED' group by cast(`o`.`created_at` as date) */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `v_pending_approvals`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `v_pending_approvals` AS select `w`.`id` AS `workorder_id`,`w`.`workorder_number` AS `workorder_number`,`w`.`customer_name` AS `customer_name`,`w`.`status` AS `workorder_status`,`ca`.`id` AS `approval_id`,`ca`.`approval_type` AS `approval_type`,`ca`.`estimated_cost` AS `estimated_cost`,`ca`.`status` AS `approval_status`,`ca`.`created_at` AS `created_at` from (`workorders` `w` join `customer_approvals` `ca` on(`w`.`id` = `ca`.`workorder_id`)) where `ca`.`status` = 'pending' */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `v_pending_orders`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `v_pending_orders` AS select `o`.`id` AS `id`,`o`.`order_number` AS `order_number`,`o`.`supplier_id` AS `supplier_id`,`s`.`name` AS `supplier_name`,`s`.`supplier_number` AS `supplier_number`,`o`.`workorder_id` AS `workorder_id`,`w`.`workorder_number` AS `workorder_number`,`o`.`status` AS `status`,`o`.`total_price` AS `total_price`,`o`.`expected_delivery` AS `expected_delivery`,`o`.`created_at` AS `created_at`,count(`oi`.`id`) AS `items_count` from (((`orders` `o` join `suppliers` `s` on(`o`.`supplier_id` = `s`.`id`)) left join `workorders` `w` on(`o`.`workorder_id` = `w`.`id`)) left join `order_items` `oi` on(`o`.`id` = `oi`.`order_id`)) where `o`.`status` in ('CONCEPT','ORDERED','CONFIRMED','SHIPPED') group by `o`.`id` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `v_supplier_overview`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `v_supplier_overview` AS select `s`.`id` AS `id`,`s`.`supplier_number` AS `supplier_number`,`s`.`name` AS `name`,`s`.`category` AS `category`,`s`.`status` AS `status`,`s`.`city` AS `city`,`s`.`country` AS `country`,`s`.`avg_delivery_days` AS `avg_delivery_days`,count(distinct `o`.`id`) AS `total_orders`,count(distinct case when `o`.`status` in ('ORDERED','CONFIRMED','SHIPPED') then `o`.`id` end) AS `active_orders`,coalesce(sum(case when `o`.`status` <> 'CANCELLED' then `o`.`total_price` end),0) AS `total_spend`,max(`o`.`created_at`) AS `last_order_date` from (`suppliers` `s` left join `orders` `o` on(`s`.`id` = `o`.`supplier_id`)) group by `s`.`id` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

/*M!999999\- enable the sandbox mode */ 

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

LOCK TABLES `status_definitions` WRITE;
/*!40000 ALTER TABLE `status_definitions` DISABLE KEYS */;
INSERT INTO `status_definitions` (`id`, `status_code`, `display_name`, `can_transition_to`, `requires_approval`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES (1,'OPEN','Open','[\"IN_PROGRESS\",\"WAITING_APPROVAL\",\"CANCELLED\"]',0,10,1,'2026-12-17 17:54:26','2026-12-17 17:54:26'),
(2,'WAITING_APPROVAL','Wacht op goedkeuring','[\"IN_PROGRESS\",\"CANCELLED\",\"OPEN\"]',1,20,1,'2026-12-17 17:54:26','2026-12-17 17:54:26'),
(3,'IN_PROGRESS','In behandeling','[\"WAITING_PARTS\",\"WAITING_APPROVAL\",\"COMPLETED\",\"CANCELLED\"]',0,30,1,'2026-12-17 17:54:26','2026-12-17 17:54:26'),
(4,'WAITING_PARTS','Wacht op onderdelen','[\"IN_PROGRESS\",\"WAITING_APPROVAL\",\"CANCELLED\"]',0,40,1,'2026-12-17 17:54:26','2026-12-17 17:54:26'),
(5,'COMPLETED','Afgerond','[\"INVOICED\"]',0,50,1,'2026-12-17 17:54:26','2026-12-17 17:54:26'),
(6,'INVOICED','Gefactureerd','[]',0,60,1,'2026-12-17 17:54:26','2026-12-17 17:54:26'),
(7,'CANCELLED','Geannuleerd','[]',0,70,1,'2026-12-17 17:54:26','2026-12-17 17:54:26');
/*!40000 ALTER TABLE `status_definitions` ENABLE KEYS */;
UNLOCK TABLES;

LOCK TABLES `coda_settings` WRITE;
/*!40000 ALTER TABLE `coda_settings` DISABLE KEYS */;
INSERT INTO `coda_settings` (`id`, `setting_key`, `setting_value`, `description`, `created_at`, `updated_at`) VALUES (1,'auto_match_enabled','1','Automatisch matchen bij import','2026-12-17 17:54:27','2026-12-17 17:54:27'),
(2,'auto_reconcile_threshold','100','Automatisch afstemmen bij match confidence >= dit percentage','2026-12-17 17:54:27','2026-12-17 17:54:27'),
(3,'default_account_number','','Standaard IBAN rekeningnummer','2026-12-17 17:54:27','2026-12-17 17:54:27'),
(4,'retention_years','7','Bewaarperiode in jaren (wettelijk minimum 7)','2026-12-17 17:54:27','2026-12-17 17:54:27'),
(5,'duplicate_check','1','Controleer op dubbele imports (SHA-256)','2026-12-17 17:54:27','2026-12-17 17:54:27'),
(6,'ogm_match_enabled','1','Match op gestructureerde mededeling (OGM)','2026-12-17 17:54:27','2026-12-17 17:54:27'),
(7,'reference_match_enabled','1','Match op factuurreferentie in vrije mededeling','2026-12-17 17:54:27','2026-12-17 17:54:27'),
(8,'amount_match_enabled','1','Match op bedrag en datum','2026-12-17 17:54:27','2026-12-17 17:54:27'),
(9,'amount_match_days','5','Zoekvenster in dagen voor bedrag-matching','2026-12-17 17:54:27','2026-12-17 17:54:27');
/*!40000 ALTER TABLE `coda_settings` ENABLE KEYS */;
UNLOCK TABLES;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- GP_DEMO_SEED_BEGIN (alleen dev/demo; tools/build_prod_init.py verwijdert dit blok voor productie, GP-001)
-- Demo seed voor de publieke portfolio-repo. Alleen voor lokale demo.
-- Login: admin@garagepro.local / demo1234
INSERT INTO users (email, password_hash, name, role, is_active) VALUES ('admin@garagepro.local', '$2y$10$F1OPZPLZQ250yZb9WuJ0i.bYWhcEAvZlezJ.XDAs31MB5P3TeGwDa', 'Demo Admin', 'admin', 1) ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash), role = 'admin', is_active = 1;
-- GaragePro demo dataset (fictional)
-- Customers, vehicles, work orders and invoices so the local demo
-- shows a living workshop instead of empty screens.

-- Singleton-instellingen (demo): zonder deze rij gaf GET /settings 404.
-- Fictieve maar mod97-geldige btw/KBO/IBAN zodat Peppol-validatie,
-- UBL-generatie en EPC-betaalpayload in de demo meteen werken.
INSERT IGNORE INTO company_settings
  (id, company_name, legal_form, address, postal_code, city, phone, email,
   vat_number, kbo_number, iban,
   default_vat_rate, payment_days, invoice_prefix, workorder_prefix, labor_rate)
VALUES
  (1, 'GaragePro Demo', 'BV', 'Voorbeeldstraat 1', '9000', 'Gent',
   '+32 9 000 00 00', 'info@garagepro.local',
   'BE 0123.456.749', '0123.456.749', 'BE68 5390 0754 7034',
   21, 30, 'F-', 'WO-', 65.00);

INSERT IGNORE INTO customers (id, type, name, first_name, company_name, email, phone, address, city, postal_code, vat_number, gdpr_consent, last_visit) VALUES
(101, 'particulier', 'Peeters', 'Jan', NULL, 'jan.peeters@example.be', '+32 470 00 00 01', 'Kerkstraat 12', 'Gent', '9000', NULL, 1, CURDATE() - INTERVAL 6 DAY),
(102, 'particulier', 'Janssens', 'Marie', NULL, 'marie.janssens@example.be', '+32 470 00 00 02', 'Stationslaan 3', 'Aalst', '9300', NULL, 1, CURDATE() - INTERVAL 2 DAY),
(103, 'zakelijk', 'Transport Demo BV', NULL, 'Transport Demo BV', 'fleet@transport-demo.example.be', '+32 9 000 00 03', 'Industriepark 8', 'Wetteren', '9230', 'BE 0000.010.391', 1, CURDATE() - INTERVAL 1 DAY),
(104, 'particulier', 'De Smet', 'Koen', NULL, 'koen.desmet@example.be', '+32 470 00 00 04', 'Molenweg 45', 'Lokeren', '9160', NULL, 1, CURDATE() - INTERVAL 14 DAY),
(105, 'zakelijk', 'Bakkerij Voorbeeld', NULL, 'Bakkerij Voorbeeld BV', 'info@bakkerij-voorbeeld.example.be', '+32 9 000 00 05', 'Markt 1', 'Dendermonde', '9200', 'BE 0000.010.589', 1, CURDATE() - INTERVAL 20 DAY),
(106, 'particulier', 'Van Damme', 'Els', NULL, 'els.vandamme@example.be', '+32 470 00 00 06', 'Beukenlaan 7', 'Sint-Niklaas', '9100', NULL, 1, CURDATE() - INTERVAL 30 DAY);

INSERT IGNORE INTO vehicles (id, customer_id, license_plate, vin, make, model, year, fuel_type, mileage, color) VALUES
(101, 101, '1-ABC-101', 'WVWZZZ1KZAW000101', 'Volkswagen', 'Golf', 2019, 'benzine', 98400, 'Grijs'),
(102, 102, '1-ABC-102', 'VF1RFB00G00000102', 'Renault', 'Clio', 2021, 'benzine', 45200, 'Rood'),
(103, 103, '1-ABC-103', 'WDB90663310000103', 'Mercedes-Benz', 'Sprinter', 2020, 'diesel', 156700, 'Wit'),
(104, 104, '1-ABC-104', 'TMBAJ7NE500000104', 'Skoda', 'Octavia', 2018, 'diesel', 132900, 'Blauw'),
(105, 105, '1-ABC-105', 'VF3YBBMFB00000105', 'Peugeot', 'Partner', 2022, 'elektrisch', 38100, 'Wit'),
(106, 106, '1-ABC-106', 'JTDKB20U000000106', 'Toyota', 'Yaris', 2020, 'hybride', 67300, 'Zilver'),
(107, 103, '1-ABC-107', 'WDB90663310000107', 'Mercedes-Benz', 'Vito', 2019, 'diesel', 189300, 'Zwart');

INSERT IGNORE INTO workorders (id, workorder_number, customer_id, customer_name, vehicle_id, vehicle_info, description, status, priority, assigned_to, monteur_name, estimated_hours, planned_date, estimated_cost, completed_date, pending_approval, created_at) VALUES
(101, 'WO-2026-0101', 101, 'Jan Peeters', 101, 'Volkswagen Golf 1-ABC-101', 'Jaarlijks onderhoud: olie, filters en remcontrole', 'IN_PROGRESS', 'MEDIUM', 101, 'Demo Monteur', 2.50, CURDATE(), 289.00, NULL, 0, NOW() - INTERVAL 1 DAY),
(102, 'WO-2026-0102', 102, 'Marie Janssens', 102, 'Renault Clio 1-ABC-102', 'Remblokken vooraan vervangen, piepend geluid bij remmen', 'WAITING_PARTS', 'HIGH', 101, 'Demo Monteur', 1.50, CURDATE() + INTERVAL 1 DAY, 215.00, NULL, 0, NOW() - INTERVAL 2 DAY),
(103, 'WO-2026-0103', 103, 'Transport Demo BV', 103, 'Mercedes Sprinter 1-ABC-103', 'Keuring voorbereiden + distributieriem controleren', 'OPEN', 'MEDIUM', NULL, NULL, 3.00, CURDATE() + INTERVAL 3 DAY, 450.00, NULL, 0, NOW() - INTERVAL 3 DAY),
(104, 'WO-2026-0104', 104, 'Koen De Smet', 104, 'Skoda Octavia 1-ABC-104', 'Airco bijvullen en lekdetectie', 'WAITING_APPROVAL', 'LOW', 102, 'Lisa Voorbeeld', 1.00, CURDATE() + INTERVAL 5 DAY, 149.00, NULL, 1, NOW() - INTERVAL 4 DAY),
(105, 'WO-2026-0105', 105, 'Bakkerij Voorbeeld BV', 105, 'Peugeot Partner 1-ABC-105', 'Bandenwissel + uitlijning', 'COMPLETED', 'MEDIUM', 102, 'Lisa Voorbeeld', 1.00, CURDATE() - INTERVAL 2 DAY, 244.90, CURDATE() - INTERVAL 2 DAY, 0, NOW() - INTERVAL 6 DAY),
(106, 'WO-2026-0106', 106, 'Els Van Damme', 106, 'Toyota Yaris 1-ABC-106', 'Hybride batterijdiagnose en software-update', 'INVOICED', 'MEDIUM', 101, 'Demo Monteur', 2.00, CURDATE() - INTERVAL 9 DAY, 196.63, CURDATE() - INTERVAL 9 DAY, 0, NOW() - INTERVAL 11 DAY);

INSERT IGNORE INTO invoices (id, invoice_number, type, customer_id, workorder_id, subtotal, vat_amount, total, payment_status, issue_date, due_date, paid_date, notes) VALUES
(101, 'F-2026-0101', 'factuur', 106, 106, 162.50, 34.13, 196.63, 'betaald', CURDATE() - INTERVAL 8 DAY, CURDATE() + INTERVAL 6 DAY, CURDATE() - INTERVAL 5 DAY, 'Demo factuur'),
(102, 'F-2026-0102', 'factuur', 105, 105, 244.90, 51.43, 296.33, 'open', CURDATE() - INTERVAL 1 DAY, CURDATE() + INTERVAL 13 DAY, NULL, 'Demo factuur'),
(103, 'F-2026-0103', 'factuur', 103, NULL, 495.87, 104.13, 600.00, 'vervallen', CURDATE() - INTERVAL 40 DAY, CURDATE() - INTERVAL 10 DAY, NULL, 'Demo: vervallen factuur voor opvolging');
-- GaragePro demo dataset, part 2 (fictional)
-- Employees, suppliers and stock so Personeel, Werkbrug,
-- Tijdregistratie, Voorraad, Leveranciers and Bestellingen show data.

INSERT IGNORE INTO employees (id, name, first_name, email, phone, function_title, role, hourly_rate, start_date) VALUES
(101, 'Demo', 'Monteur', 'monteur@garagepro.local', '+32 470 00 01 01', 'Hoofdmonteur', 'monteur', 65.00, CURDATE() - INTERVAL 400 DAY),
(102, 'Voorbeeld', 'Lisa', 'lisa.voorbeeld@garagepro.local', '+32 470 00 01 02', 'Monteur', 'monteur', 58.00, CURDATE() - INTERVAL 220 DAY),
(103, 'Test', 'Receptie', 'receptie@garagepro.local', '+32 470 00 01 03', 'Receptie / planning', 'receptie', 45.00, CURDATE() - INTERVAL 150 DAY);

INSERT IGNORE INTO suppliers (id, supplier_number, name, contact_person, email, phone, city, postal_code, category, avg_delivery_days, payment_terms, status) VALUES
(101, 'LEV-101', 'AutoParts Demo', 'Jan Voorbeeld', 'orders@autoparts-demo.example.be', '+32 9 000 01 01', 'Gent', '9000', 'onderdelen', 1, 30, 'actief'),
(102, 'LEV-102', 'Banden Voorbeeld BV', 'Piet Test', 'info@banden-voorbeeld.example.be', '+32 9 000 01 02', 'Aalst', '9300', 'banden', 2, 30, 'actief'),
(103, 'LEV-103', 'Olie & Vloeistoffen Demo', 'Sofie Demo', 'sales@olie-demo.example.be', '+32 9 000 01 03', 'Wetteren', '9230', 'olie_vloeistoffen', 3, 14, 'actief');

INSERT IGNORE INTO stock_items (id, part_code, part_number, part_name, category, quantity, quantity_in_stock, minimum_quantity, minimum_stock, unit_cost, purchase_price, sell_price, location, supplier_id) VALUES
(101, 'OLIE-5W30-1L', '5W30-1L', 'Motorolie 5W30 1L', 'olie_vloeistoffen', 48, 48, 12, 12, 6.50, 6.50, 12.95, 'A1', 103),
(102, 'FILTER-OLIE-01', 'OF-101', 'Oliefilter universeel', 'onderdelen', 25, 25, 10, 10, 4.20, 4.20, 9.95, 'A2', 101),
(103, 'REM-BLOK-VW', 'RB-VW-2019', 'Remblokken voor VW Golf', 'onderdelen', 8, 8, 6, 6, 28.00, 28.00, 59.95, 'B1', 101),
(104, 'BAND-205-55-16', '205/55R16', 'Band 205/55 R16 zomer', 'banden', 16, 16, 8, 8, 52.00, 52.00, 89.95, 'C1', 102),
(105, 'ACCU-70AH', '70AH-720A', 'Accu 70Ah 720A', 'elektronica', 5, 5, 4, 4, 68.00, 68.00, 129.95, 'B2', 101),
(106, 'RUITENWISSER-SET', 'RW-650', 'Ruitenwissers set 650mm', 'onderdelen', 30, 30, 10, 10, 9.00, 9.00, 24.95, 'A3', 101),
(107, 'KOELVLOEISTOF-5L', 'KV-G12-5L', 'Koelvloeistof G12 5L', 'olie_vloeistoffen', 3, 3, 6, 6, 11.00, 11.00, 22.95, 'A1', 103),
(108, 'BOUGIE-IRIDIUM', 'NGK-IR-4', 'Bougie iridium', 'elektronica', 40, 40, 16, 16, 7.50, 7.50, 16.95, 'B3', 101);
-- GaragePro demo dataset, part 3 (fictional)
-- Workorder lines, invoice lines and time entries so dashboard
-- margin, worked hours and workorder detail show real data.

INSERT IGNORE INTO workorder_lines (id, workorder_id, type, description, quantity, unit_price, vat_percentage) VALUES
(101, 101, 'arbeid',    'Jaarlijks onderhoud (arbeid)',        1.50, 65.00, 21.0),
(102, 101, 'onderdeel', 'Motorolie 5W30 1L',                   4.00, 12.95, 21.0),
(103, 101, 'onderdeel', 'Oliefilter universeel',                1.00,  9.95, 21.0),
(104, 102, 'arbeid',    'Remblokken vervangen (arbeid)',       1.00, 65.00, 21.0),
(105, 102, 'onderdeel', 'Remblokken voor VW Golf',             1.00, 59.95, 21.0),
(106, 105, 'arbeid',    'Bandenwissel + uitlijning (arbeid)',  1.00, 65.00, 21.0),
(107, 105, 'onderdeel', 'Band 205/55 R16 zomer',               2.00, 89.95, 21.0),
(108, 106, 'arbeid',    'Hybride batterijdiagnose',            2.00, 65.00, 21.0),
(109, 106, 'arbeid',    'Software-update hybride systeem',     0.50, 65.00, 21.0);

INSERT IGNORE INTO invoice_lines (id, invoice_id, description, quantity, unit_price, vat_percentage) VALUES
(101, 101, 'Hybride batterijdiagnose',          2.00, 65.00, 21.0),
(102, 101, 'Software-update hybride systeem',   0.50, 65.00, 21.0),
(103, 102, 'Bandenwissel + uitlijning (arbeid)',1.00, 65.00, 21.0),
(104, 102, 'Band 205/55 R16 zomer', 2.00, 89.95, 21.0),
(105, 103, 'Groot onderhoud + remmen',          1.00, 495.87, 21.0);

INSERT IGNORE INTO time_entries (id, employee_id, employee_name, workorder_id, workorder_number, date, start_time, end_time, break_minutes, total_hours, description, status) VALUES
(101, 101, 'Demo Monteur',  106, 'WO-2026-0106', CURDATE() - INTERVAL 8 DAY, '09:00', '11:30', 0, 2.50, 'Batterijdiagnose en software-update', 'afgerond'),
(102, 102, 'Lisa Voorbeeld',105, 'WO-2026-0105', CURDATE() - INTERVAL 1 DAY, '13:00', '14:00', 0, 1.00, 'Bandenwissel en uitlijning', 'afgerond'),
(103, 101, 'Demo Monteur',  101, 'WO-2026-0101', CURDATE(), '08:30', '10:00', 0, 1.50, 'Jaarlijks onderhoud', 'afgerond');

INSERT IGNORE INTO orders (id, order_number, supplier_id, workorder_id, subtotal, vat_amount, total_price, status, ordered_at, delivered_at) VALUES
(101, 'BEST-2026-0101', 102, 105, 104.00, 21.84, 125.84, 'DELIVERED', NOW() - INTERVAL 3 DAY, NOW() - INTERVAL 1 DAY),
(102, 'BEST-2026-0102', 101, 102, 28.00, 5.88, 33.88, 'ORDERED', NOW() - INTERVAL 1 DAY, NULL);

INSERT IGNORE INTO order_items (id, order_id, stock_item_id, part_code, part_name, quantity, unit_price, received_quantity, is_received) VALUES
(101, 101, 104, 'BAND-205-55-16', 'Band 205/55 R16 zomer', 2, 52.00, 2, 1),
(102, 102, 103, 'REM-BLOK-VW', 'Remblokken voor VW Golf', 1, 28.00, 0, 0);
-- GaragePro demo seed, part 4: planning, kasboek, garageregister,
-- vervangwagens, contracten, car hotel, vloot. Fictional data only.

INSERT IGNORE INTO planning_items (id, employee_id, employee_name, workorder_id, title, description, date, start_time, end_time, color, status) VALUES
(101, 101, 'Demo Monteur', 101, 'Jaarlijks onderhoud Golf', 'Olie, filters en remcontrole', CURDATE(), '09:00', '11:00', '#3B82F6', 'bezig'),
(102, 102, 'Lisa Voorbeeld', 103, 'Keuring voorbereiden Clio', 'Distributieriem controleren', CURDATE(), '13:00', '15:00', '#10B981', 'gepland'),
(103, 101, 'Demo Monteur', 104, 'Airco diagnose Focus', 'Lekdetectie', CURDATE() + INTERVAL 1 DAY, '10:00', '12:00', '#F59E0B', 'gepland'),
(104, 102, 'Lisa Voorbeeld', NULL, 'Bandenwissel afleveren', 'Klant verwittigen', CURDATE() + INTERVAL 2 DAY, '08:30', '09:30', '#8B5CF6', 'gepland');

INSERT IGNORE INTO cashbook_entries (id, date, type, amount, description, category, reference, payment_method) VALUES
(101, CURDATE() - INTERVAL 9 DAY, 'in', 198.00, 'Betaling factuur F-2026-0101', 'facturen', 'F-2026-0101', 'overschrijving'),
(102, CURDATE() - INTERVAL 2 DAY, 'uit', 125.84, 'Aankoop banden BEST-2026-0101', 'onderdelen', 'BEST-2026-0101', 'overschrijving'),
(103, CURDATE(), 'in', 45.00, 'Contante verkoop ruitenwissers', 'verkoop', NULL, 'contant'),
(104, CURDATE(), 'uit', 18.50, 'Klein materiaal werkplaats', 'werkplaats', NULL, 'kaart');

INSERT IGNORE INTO garage_register (id, sequence_number, date_in, date_out, license_plate, chassis_number, code, invoice_number, description, is_locked) VALUES
(101, 1, CURDATE() - INTERVAL 9 DAY, CURDATE() - INTERVAL 9 DAY, '1-ABC-106', 'JTDKB20U000000106', 1, 'F-2026-0101', 'Hybride batterijdiagnose', 1),
(102, 2, CURDATE() - INTERVAL 2 DAY, CURDATE() - INTERVAL 2 DAY, '1-ABC-105', 'VF3YBBMFB00000105', 1, 'F-2026-0102', 'Bandenwissel + uitlijning', 1),
(103, 3, CURDATE(), NULL, '1-ABC-101', 'WVWZZZ1KZAW000101', 1, NULL, 'Jaarlijks onderhoud', 0);

INSERT IGNORE INTO replacement_vehicles (id, make, model, license_plate, fuel_type, mileage, status, daily_rate, color, renter, rental_start, rental_end) VALUES
(101, 'Volkswagen', 'Polo', '1-XYZ-201', 'Benzine', 45200, 'beschikbaar', 35.00, 'Wit', NULL, NULL, NULL),
(102, 'Opel', 'Corsa', '1-XYZ-202', 'Benzine', 61800, 'verhuurd', 35.00, 'Grijs', 'Jan Peeters', CURDATE(), CURDATE() + INTERVAL 1 DAY),
(103, 'Toyota', 'Yaris', '1-XYZ-203', 'Hybride', 38900, 'onderhoud', 40.00, 'Blauw', NULL, NULL, NULL);

INSERT IGNORE INTO contracts (id, contract_number, customer_id, customer_name, type, start_date, end_date, amount, frequency, status, auto_invoice, description, auto_renewal) VALUES
(101, 'CON-2026-0101', 101, 'Jan Peeters', 'onderhoud', CURDATE() - INTERVAL 6 MONTH, CURDATE() + INTERVAL 6 MONTH, 29.99, 'maandelijks', 'actief', 1, 'Onderhoudscontract Golf', 1),
(102, 'CON-2026-0102', 105, 'Bakkerij Voorbeeld BV', 'fleet', CURDATE() - INTERVAL 3 MONTH, CURDATE() + INTERVAL 9 MONTH, 249.00, 'maandelijks', 'actief', 1, 'Vlootcontract 3 voertuigen', 1),
(103, 'CON-2026-0103', 103, 'Transport Demo BV', 'stalling', CURDATE() - INTERVAL 1 MONTH, CURDATE() + INTERVAL 11 MONTH, 75.00, 'maandelijks', 'actief', 0, 'Stalling winter', 0);

INSERT IGNORE INTO car_hotel_spots (id, number, type, status, price, customer_name, vehicle_info, occupied_since) VALUES
(101, 'A1', 'binnen', 'bezet', 75.00, 'Sofie Janssens', 'Renault Clio 1-ABC-103', CURDATE() - INTERVAL 1 MONTH),
(102, 'A2', 'binnen', 'vrij', 75.00, NULL, NULL, NULL),
(103, 'B1', 'overdekt', 'gereserveerd', 55.00, 'Pieter Maes', 'Ford Focus 1-ABC-104', NULL),
(104, 'B2', 'buiten', 'vrij', 40.00, NULL, NULL, NULL);

INSERT IGNORE INTO fleet_vehicles (id, make, model, license_plate, year, fuel_type, mileage, status, customer_name, purchase_price, monthly_fuel, monthly_maintenance, monthly_insurance, monthly_depreciation) VALUES
(101, 'Ford', 'Transit', '1-FLT-301', 2023, 'Diesel', 68200, 'actief', 'Bakkerij Voorbeeld BV', 32500.00, 280.00, 95.00, 110.00, 450.00),
(102, 'Volkswagen', 'Caddy', '1-FLT-302', 2024, 'Diesel', 31400, 'actief', 'Bakkerij Voorbeeld BV', 28900.00, 210.00, 70.00, 95.00, 400.00),
(103, 'Peugeot', 'Partner', '1-FLT-303', 2022, 'Diesel', 91700, 'onderhoud', 'Bakkerij Voorbeeld BV', 21400.00, 240.00, 120.00, 85.00, 300.00);

-- Demo keuringsdatums
UPDATE vehicles SET keurings_datum = DATE_ADD(CURDATE(), INTERVAL (id-100)*37 DAY) WHERE id BETWEEN 101 AND 107;
-- GP_DEMO_SEED_END

-- migration_v28 (L3)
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

-- v31: ontbrekende settings-tabellen (peppol/sepay/div) — endpoints gaven 500
CREATE TABLE IF NOT EXISTS peppol_settings (
  id INT PRIMARY KEY,
  api_key TEXT NULL,
  sender_id VARCHAR(100) NULL,
  company_name VARCHAR(200) NULL,
  vat_number VARCHAR(50) NULL,
  kbo_number VARCHAR(50) NULL,
  street VARCHAR(200) NULL,
  postal_code VARCHAR(20) NULL,
  city VARCHAR(100) NULL,
  country_code VARCHAR(2) NULL DEFAULT 'BE',
  iban VARCHAR(50) NULL,
  bic VARCHAR(20) NULL,
  bank_name VARCHAR(100) NULL,
  email VARCHAR(200) NULL,
  phone VARCHAR(50) NULL,
  peppol_id VARCHAR(100) NULL,
  sandbox TINYINT(1) NOT NULL DEFAULT 1,
  is_active TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);
INSERT IGNORE INTO peppol_settings (id) VALUES (1);

CREATE TABLE IF NOT EXISTS sepay_settings (
  id INT PRIMARY KEY,
  login VARCHAR(100) NULL,
  terminal_id VARCHAR(100) NULL,
  private_key TEXT NULL,
  public_cert TEXT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 0,
  sandbox TINYINT(1) NOT NULL DEFAULT 1,
  auto_mark_paid TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);
INSERT IGNORE INTO sepay_settings (id) VALUES (1);

CREATE TABLE IF NOT EXISTS div_settings (
  id INT PRIMARY KEY,
  enterprise_number VARCHAR(50) NULL DEFAULT '',
  webdiv_username VARCHAR(100) NULL,
  webdiv_password TEXT NULL,
  contact_email VARCHAR(200) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 0,
  auto_check TINYINT(1) NOT NULL DEFAULT 1,
  last_check TIMESTAMP NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);
INSERT IGNORE INTO div_settings (id) VALUES (1);

-- v32: refresh_tokens voor JWT refresh-token rotatie (hash-only opslag)
CREATE TABLE IF NOT EXISTS refresh_tokens (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  token_hash CHAR(64) NOT NULL,
  family_id VARCHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  revoked_at DATETIME NULL,
  replaced_by INT NULL,
  user_agent VARCHAR(255) NULL,
  ip_address VARCHAR(45) NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_refresh_token_hash (token_hash),
  KEY idx_refresh_family (family_id),
  KEY idx_refresh_user (user_id),
  CONSTRAINT fk_refresh_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- v35 data-integriteit (zie migration_v35_data_integrity.sql)
-- v35: data-integriteit (CHECK-constraints) + dubbele indexen opruimen.
--
-- Constraints spiegelen de bestaande validators, zodat ook directe
-- SQL/imports geen ongeldige rijen kunnen maken. Bewust géén constraint
-- op invoices.total / unit_price: creditnota's en kortingslijnen mogen
-- negatief zijn.
ALTER TABLE workorder_lines
  ADD CONSTRAINT IF NOT EXISTS chk_wol_quantity CHECK (quantity > 0),
  ADD CONSTRAINT IF NOT EXISTS chk_wol_vat CHECK (vat_percentage IN (0, 6, 12, 21));
ALTER TABLE invoice_lines
  ADD CONSTRAINT IF NOT EXISTS chk_il_quantity CHECK (quantity > 0),
  ADD CONSTRAINT IF NOT EXISTS chk_il_vat CHECK (vat_percentage IN (0, 6, 12, 21));
ALTER TABLE order_items
  ADD CONSTRAINT IF NOT EXISTS chk_oi_quantity CHECK (quantity > 0),
  ADD CONSTRAINT IF NOT EXISTS chk_oi_received
    CHECK (received_quantity >= 0 AND received_quantity <= quantity);
ALTER TABLE stock_items
  ADD CONSTRAINT IF NOT EXISTS chk_stock_quantity
    CHECK (quantity >= 0 AND quantity_in_stock >= 0),
  ADD CONSTRAINT IF NOT EXISTS chk_stock_vat CHECK (vat_percentage IN (0, 6, 12, 21));
ALTER TABLE cashbook_entries
  ADD CONSTRAINT IF NOT EXISTS chk_cashbook_amount CHECK (amount > 0);
ALTER TABLE time_entries
  ADD CONSTRAINT IF NOT EXISTS chk_time_nonnegative
    CHECK (total_hours >= 0 AND break_minutes >= 0);
ALTER TABLE vehicles
  ADD CONSTRAINT IF NOT EXISTS chk_vehicle_mileage CHECK (mileage >= 0);

-- v36: één kasboekboeking kan aan hooguit één CODA-transactie hangen
-- (zie migration_v36_coda_cashbook_unique.sql; in de CREATE hierboven
-- staat hij al, dit dekt DB's die uit een oudere dump komen).
ALTER TABLE coda_transactions
  ADD UNIQUE INDEX IF NOT EXISTS uq_coda_cashbook_entry (cashbook_entry_id);

-- v37: notifications.deleted_at (soft-delete in InAppNotificationService;
-- zie migration_v37_notifications_deleted_at.sql; in de CREATE hierboven
-- staat hij al, dit dekt DB's die uit een oudere dump komen).
ALTER TABLE notifications
  ADD COLUMN IF NOT EXISTS deleted_at TIMESTAMP NULL DEFAULT NULL AFTER read_at;

-- v38: status_definitions collatie gelijk met workorder_status_history
-- (zie migration_v38_status_definitions_collation.sql; zonder dit gaf
-- de status-history JOIN SQLSTATE 1267 en het endpoint altijd 500).
ALTER TABLE status_definitions
  CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- v39: Belgische wetgeving (zie migration_v39_belgian_legislation.sql)
-- v39: Belgische wetgeving — Peppol UBL BIS 3.0, wettelijke
-- factuurvermeldingen, Car-Pass queue/retry, register-correcties.
-- Idempotent (IF NOT EXISTS) zodat docker_init + migratie samenvallen.

-- Factuur: datum dienst, gestructureerde mededeling, btw-regime,
-- creditnota-verwijzing, Peppol statusopvolging, archief.
ALTER TABLE invoices
  ADD COLUMN IF NOT EXISTS service_date DATE NULL,
  ADD COLUMN IF NOT EXISTS structured_reference VARCHAR(20) NULL,
  ADD COLUMN IF NOT EXISTS vat_regime VARCHAR(30) NOT NULL DEFAULT 'standaard',
  ADD COLUMN IF NOT EXISTS original_invoice_id INT NULL,
  ADD COLUMN IF NOT EXISTS issued_at DATETIME NULL,
  ADD COLUMN IF NOT EXISTS archive_hash CHAR(64) NULL,
  ADD COLUMN IF NOT EXISTS peppol_attempts INT NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS peppol_queued_at DATETIME NULL,
  ADD COLUMN IF NOT EXISTS peppol_last_attempt_at DATETIME NULL;
ALTER TABLE invoices
  ADD INDEX IF NOT EXISTS idx_invoices_original (original_invoice_id),
  ADD INDEX IF NOT EXISTS idx_invoices_peppol_status (peppol_status);

-- Klant Peppol-endpoint (0208 ondernemingsnummer of expliciet id).
ALTER TABLE customers
  ADD COLUMN IF NOT EXISTS peppol_id VARCHAR(100) NULL;

-- Access Point keuze: 'storecove' (betaald, bestaand) of 'mock'
-- (demo/test zonder account). Default blijft storecove zodat
-- bestaande installaties niets merken.
ALTER TABLE peppol_settings
  ADD COLUMN IF NOT EXISTS access_point VARCHAR(20) NOT NULL DEFAULT 'storecove';

-- Inkomende leveranciersfacturen via UBL-import.
-- Idempotent op (supplier_key, invoice_number): dezelfde UBL opnieuw
-- importeren geeft de bestaande rij terug, geen duplicaat.
CREATE TABLE IF NOT EXISTS incoming_invoices (
  id INT AUTO_INCREMENT PRIMARY KEY,
  supplier_key VARCHAR(60) NOT NULL,
  supplier_name VARCHAR(255) NOT NULL DEFAULT '',
  supplier_vat VARCHAR(50) NULL,
  invoice_number VARCHAR(100) NOT NULL,
  type VARCHAR(20) NOT NULL DEFAULT 'factuur',
  issue_date DATE NULL,
  due_date DATE NULL,
  currency VARCHAR(3) NOT NULL DEFAULT 'EUR',
  payment_reference VARCHAR(100) NULL,
  iban VARCHAR(50) NULL,
  subtotal DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  vat_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  lines_json LONGTEXT NULL,
  ubl_xml LONGTEXT NULL,
  ubl_hash CHAR(64) NULL,
  status VARCHAR(30) NOT NULL DEFAULT 'ontvangen',
  source VARCHAR(30) NOT NULL DEFAULT 'ubl_import',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_incoming_supplier_number (supplier_key, invoice_number),
  KEY idx_incoming_status (status),
  KEY idx_incoming_issue_date (issue_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Car-Pass: queue/retry + werkbeschrijving bewaren bij klaarzetten.
ALTER TABLE carpass_observations
  ADD COLUMN IF NOT EXISTS attempts INT NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS queued_at DATETIME NULL,
  ADD COLUMN IF NOT EXISTS last_attempt_at DATETIME NULL,
  ADD COLUMN IF NOT EXISTS work_description TEXT NULL,
  ADD COLUMN IF NOT EXISTS activities_json LONGTEXT NULL;
ALTER TABLE carpass_settings
  ADD COLUMN IF NOT EXISTS mock_mode TINYINT(1) NOT NULL DEFAULT 0;

-- Garageregister: correctie via tegenboeking i.p.v. wijzigen.
ALTER TABLE garage_register
  ADD COLUMN IF NOT EXISTS entry_type VARCHAR(20) NOT NULL DEFAULT 'entry',
  ADD COLUMN IF NOT EXISTS correction_of_id INT NULL,
  ADD COLUMN IF NOT EXISTS locked_at DATETIME NULL;
ALTER TABLE garage_register_audit
  MODIFY action ENUM('created','updated','locked','unlocked','correction') NOT NULL;

-- v40: digitale inspectie (zie migration_v40_workorder_inspections.sql)
-- v40: digitale inspectie per werkbon (checklist + notitie + foto's).
-- Foto's staan als bestand in uploads/inspections/; photos_json bewaart
-- alleen de (onvoorspelbare) bestandsnamen. Idempotent zodat
-- docker_init + migratie samenvallen.
CREATE TABLE IF NOT EXISTS workorder_inspections (
  id INT AUTO_INCREMENT PRIMARY KEY,
  workorder_id INT NOT NULL,
  items_json LONGTEXT NOT NULL,
  notes TEXT NULL,
  photos_json LONGTEXT NULL,
  approval_status VARCHAR(20) NOT NULL DEFAULT 'pending',
  created_by INT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_inspections_workorder (workorder_id),
  KEY idx_inspections_approval (approval_status),
  CONSTRAINT fk_inspections_workorder FOREIGN KEY (workorder_id)
    REFERENCES workorders (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- v41: resterende punten (zie migration_v41_remaining_points.sql)
-- v41: resterende punten — 2FA TOTP, Peppol SMP-cache, anonieme
-- betaallinks, online boeken, security audit-log.
-- Idempotent (IF NOT EXISTS) zodat docker_init + migratie samenvallen.

-- 2FA: secret versleuteld at rest (sodium, Crypto::encrypt).
-- pending_secret = setup gestart maar nog niet bevestigd met code.
CREATE TABLE IF NOT EXISTS user_two_factor (
  user_id INT NOT NULL PRIMARY KEY,
  secret_encrypted TEXT NULL,
  pending_secret_encrypted TEXT NULL,
  enabled_at DATETIME NULL,
  last_used_counter BIGINT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_two_factor_user FOREIGN KEY (user_id)
    REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Recovery codes: alleen SHA-256 hashes, éénmalig bruikbaar.
CREATE TABLE IF NOT EXISTS two_factor_recovery_codes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  code_hash CHAR(64) NOT NULL,
  used_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_2fa_recovery_user (user_id, used_at),
  CONSTRAINT fk_2fa_recovery_user FOREIGN KEY (user_id)
    REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Login-challenges na wachtwoordcontrole (hash-only, kortlevend).
CREATE TABLE IF NOT EXISTS two_factor_challenges (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  attempts INT NOT NULL DEFAULT 0,
  used_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_2fa_challenge_hash (token_hash),
  KEY idx_2fa_challenge_user (user_id, used_at),
  CONSTRAINT fk_2fa_challenge_user FOREIGN KEY (user_id)
    REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Security audit-log (2FA enable/disable/admin-reset e.d.).
CREATE TABLE IF NOT EXISTS security_audit_log (
  id INT AUTO_INCREMENT PRIMARY KEY,
  actor_user_id INT NULL,
  target_user_id INT NULL,
  action VARCHAR(60) NOT NULL,
  details_json LONGTEXT NULL,
  ip_address VARCHAR(45) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_security_audit_action (action, created_at),
  KEY idx_security_audit_target (target_user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Peppol SMP-lookup cache (participant "0208:<nummer>").
CREATE TABLE IF NOT EXISTS peppol_smp_cache (
  participant_id VARCHAR(30) NOT NULL PRIMARY KEY,
  registered TINYINT(1) NOT NULL,
  smp_url VARCHAR(500) NULL,
  checked_at DATETIME NOT NULL,
  expires_at DATETIME NOT NULL,
  KEY idx_smp_cache_expires (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Anonieme betaallinks per factuur (hash-only token, expiry, revoke).
CREATE TABLE IF NOT EXISTS invoice_payment_links (
  id INT AUTO_INCREMENT PRIMARY KEY,
  invoice_id INT NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  revoked_at DATETIME NULL,
  created_by INT NULL,
  last_accessed_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_payment_link_hash (token_hash),
  KEY idx_payment_link_invoice (invoice_id, revoked_at),
  CONSTRAINT fk_payment_link_invoice FOREIGN KEY (invoice_id)
    REFERENCES invoices (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Online boekingen (publiek formulier, status pending tot bevestiging).
CREATE TABLE IF NOT EXISTS online_bookings (
  id INT AUTO_INCREMENT PRIMARY KEY,
  booking_date DATE NOT NULL,
  start_time VARCHAR(5) NOT NULL,
  end_time VARCHAR(5) NOT NULL,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(255) NOT NULL,
  phone VARCHAR(30) NOT NULL,
  license_plate VARCHAR(15) NOT NULL,
  service VARCHAR(120) NOT NULL,
  notes TEXT NULL,
  status ENUM('pending','confirmed','rejected','cancelled') NOT NULL DEFAULT 'pending',
  ip_address VARCHAR(45) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_booking_date_slot (booking_date, start_time, status),
  KEY idx_booking_status (status, booking_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Online-boeken instellingen op company_settings.
ALTER TABLE company_settings
  ADD COLUMN IF NOT EXISTS booking_enabled TINYINT(1) NOT NULL DEFAULT 1,
  ADD COLUMN IF NOT EXISTS booking_open_time VARCHAR(5) NOT NULL DEFAULT '08:00',
  ADD COLUMN IF NOT EXISTS booking_close_time VARCHAR(5) NOT NULL DEFAULT '17:00',
  ADD COLUMN IF NOT EXISTS booking_slot_minutes INT NOT NULL DEFAULT 60,
  ADD COLUMN IF NOT EXISTS booking_capacity_per_slot INT NOT NULL DEFAULT 2;

-- v42: chassisnummer (VIN) als kernveld (zie migration_v42_vin_chassis.sql)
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

-- GP_DEMO_SEED_BEGIN (alleen dev/demo; tools/build_prod_init.py verwijdert dit blok voor productie, GP-001)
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
-- GP_DEMO_SEED_END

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

-- v43: herstel register-backfill (zie migration_v43_vin_register_fix.sql)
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

-- v44: race-hardening factuur-per-werkorder (zie migration_v44_invoice_workorder_unique.sql)
DROP TRIGGER IF EXISTS trg_invoices_one_active_bi;
DROP TRIGGER IF EXISTS trg_invoices_one_active_bu;
DELIMITER $$
CREATE TRIGGER trg_invoices_one_active_bi
BEFORE INSERT ON invoices
FOR EACH ROW
BEGIN
    DECLARE existing_count INT DEFAULT 0;
    DECLARE locked_id INT DEFAULT NULL;
    IF NEW.type = 'factuur' AND NEW.payment_status <> 'geannuleerd'
       AND NEW.deleted_at IS NULL AND NEW.workorder_id IS NOT NULL THEN
        SELECT id INTO locked_id FROM workorders
         WHERE id = NEW.workorder_id FOR UPDATE;
        SELECT COUNT(*) INTO existing_count FROM invoices
         WHERE workorder_id = NEW.workorder_id AND type = 'factuur'
           AND payment_status <> 'geannuleerd' AND deleted_at IS NULL;
        IF existing_count > 0 THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Dit werkorder is al gefactureerd';
        END IF;
    END IF;
END$$
CREATE TRIGGER trg_invoices_one_active_bu
BEFORE UPDATE ON invoices
FOR EACH ROW
BEGIN
    DECLARE existing_count INT DEFAULT 0;
    DECLARE locked_id INT DEFAULT NULL;
    IF NEW.type = 'factuur' AND NEW.payment_status <> 'geannuleerd'
       AND NEW.deleted_at IS NULL AND NEW.workorder_id IS NOT NULL THEN
        SELECT id INTO locked_id FROM workorders
         WHERE id = NEW.workorder_id FOR UPDATE;
        SELECT COUNT(*) INTO existing_count FROM invoices
         WHERE workorder_id = NEW.workorder_id AND type = 'factuur'
           AND payment_status <> 'geannuleerd' AND deleted_at IS NULL
           AND id <> NEW.id;
        IF existing_count > 0 THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Dit werkorder is al gefactureerd';
        END IF;
    END IF;
END$$
DELIMITER ;

-- v45: auth-hardening (zie migration_v45_auth_hardening.sql)
-- v45: auth-hardening (hardcore ronde).
-- 1) token_version op users + customer_portal_accounts: access-JWTs
--    dragen 'tv'; wachtwoord-/2FA-wijziging verhoogt de versie zodat
--    bestaande JWTs direct dood zijn i.p.v. tot expiry te overleven.
-- 2) google_oauth_states: server-side, eenmalige OAuth-state gebonden
--    aan user + browser-cookie (binder-hash), i.p.v. alleen een
--    HMAC-state die herbruikbaar was en toekomstige timestamps slikte.
-- 3) Legacy plaintext portaal-tokens (invite/reset) ongeldig maken:
--    alleen SHA-256-hashes (64 hex) blijven bestaan; de hash-als-token
--    fallback in de code is verwijderd.
-- Idempotent (IF NOT EXISTS) zodat docker_init + migratie samenvallen.

ALTER TABLE users
  ADD COLUMN IF NOT EXISTS token_version INT NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS password_changed_at DATETIME NULL;

ALTER TABLE customer_portal_accounts
  ADD COLUMN IF NOT EXISTS token_version INT NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS password_changed_at DATETIME NULL;

CREATE TABLE IF NOT EXISTS google_oauth_states (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nonce_hash CHAR(64) NOT NULL,
  binder_hash CHAR(64) NOT NULL,
  user_id INT NOT NULL,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_google_oauth_nonce (nonce_hash),
  KEY idx_google_oauth_user (user_id, used_at),
  CONSTRAINT fk_google_oauth_user FOREIGN KEY (user_id)
    REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

UPDATE customer_portal_accounts
   SET invite_token = NULL, invite_expires = NULL
 WHERE invite_token IS NOT NULL
   AND invite_token NOT REGEXP '^[0-9a-f]{64}$';

UPDATE customer_portal_accounts
   SET reset_token = NULL, reset_expires = NULL
 WHERE reset_token IS NOT NULL
   AND reset_token NOT REGEXP '^[0-9a-f]{64}$';

-- v46: must_change_password (zie migration_v46_must_change_password.sql)
ALTER TABLE users
  ADD COLUMN IF NOT EXISTS must_change_password TINYINT(1) NOT NULL DEFAULT 0;

-- GP_DEMO_SEED_BEGIN (alleen dev/demo; tools/build_prod_init.py verwijdert dit blok voor productie, GP-001)
UPDATE users
SET must_change_password = 1
WHERE email = 'admin@garagepro.local';
-- GP_DEMO_SEED_END

-- v47: restore-bypass in kasboek-delete-trigger
-- (zie migration_v47_restore_cashbook_trigger.sql)
DROP TRIGGER IF EXISTS `trg_cashbook_no_delete`;
DELIMITER $$
CREATE TRIGGER `trg_cashbook_no_delete`
BEFORE DELETE ON `cashbook_entries`
FOR EACH ROW
BEGIN
    IF COALESCE(@gp_restore, 0) <> 1 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Kasboekregels mogen niet verwijderd worden. Gebruik soft-delete (deleted_at).';
    END IF;
END$$
DELIMITER ;

-- v48: GP-037 NULL-hardening facturen/werkorders
-- (zie migration_v48_invoice_null_hardening.sql)
-- v48: GP-037 — NULL type/payment_status omzeilde de v44-trigger
-- (één actieve factuur per werkorder) en de credit-cap, omdat
-- `payment_status <> 'geannuleerd'` NULL is bij een NULL-status en
-- de trigger/COUNT die rij dan niet ziet. Ook NULL-totalen,
-- due_date < issue_date, NULL werkorder-status, km_out < km_in en
-- negatieve uren werden geaccepteerd (wegwerp-DB-probe, audit
-- 2026-12-19).
--
-- Fix in drie lagen:
-- 1) Bestaande NULL-rijen backfillen naar de defaults die de app
--    overal al aanneemt (factuur/concept/0/OPEN).
-- 2) Kolommen NOT NULL + defaults, CHECK-constraints op
--    datums/km/uren.
-- 3) v44-triggers herschrijven met COALESCE, zodat ook een rij die
--    vóór deze migratie (of via een restore) NULL-waarden draagt
--    als actief telt in plaats van onzichtbaar te zijn.
-- Idempotent: opnieuw draaien is een no-op.

UPDATE invoices
   SET type = COALESCE(type, 'factuur'),
       payment_status = COALESCE(payment_status, 'concept'),
       subtotal = COALESCE(subtotal, 0.00),
       vat_amount = COALESCE(vat_amount, 0.00),
       total = COALESCE(total, 0.00)
 WHERE type IS NULL OR payment_status IS NULL
    OR subtotal IS NULL OR vat_amount IS NULL OR total IS NULL;

UPDATE workorders
   SET status = COALESCE(status, 'OPEN')
 WHERE status IS NULL;

ALTER TABLE invoices
  MODIFY type ENUM('factuur','creditnota','offerte') NOT NULL DEFAULT 'factuur',
  MODIFY payment_status ENUM('concept','open','verstuurd','deels_betaald','betaald','vervallen','geannuleerd') NOT NULL DEFAULT 'concept',
  MODIFY subtotal DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  MODIFY vat_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  MODIFY total DECIMAL(10,2) NOT NULL DEFAULT 0.00;

ALTER TABLE workorders
  MODIFY status ENUM('OPEN','IN_PROGRESS','WAITING_PARTS','WAITING_APPROVAL','COMPLETED','INVOICED','CANCELLED') NOT NULL DEFAULT 'OPEN';

ALTER TABLE invoices
  ADD CONSTRAINT IF NOT EXISTS chk_invoices_due_date
    CHECK (due_date >= issue_date);
ALTER TABLE workorders
  ADD CONSTRAINT IF NOT EXISTS chk_workorders_km
    CHECK (km_in IS NULL OR km_out IS NULL OR km_out >= km_in),
  ADD CONSTRAINT IF NOT EXISTS chk_workorders_hours
    CHECK (
      (estimated_hours IS NULL OR estimated_hours >= 0)
      AND (actual_hours IS NULL OR actual_hours >= 0)
    );

-- v44-triggers met COALESCE (zelfde namen/semantiek als v44).
DROP TRIGGER IF EXISTS trg_invoices_one_active_bi;
DROP TRIGGER IF EXISTS trg_invoices_one_active_bu;
DELIMITER $$
CREATE TRIGGER trg_invoices_one_active_bi
BEFORE INSERT ON invoices
FOR EACH ROW
BEGIN
    DECLARE existing_count INT DEFAULT 0;
    DECLARE locked_id INT DEFAULT NULL;
    IF COALESCE(NEW.type, 'factuur') = 'factuur'
       AND COALESCE(NEW.payment_status, 'concept') <> 'geannuleerd'
       AND NEW.deleted_at IS NULL AND NEW.workorder_id IS NOT NULL THEN
        SELECT id INTO locked_id FROM workorders
         WHERE id = NEW.workorder_id FOR UPDATE;
        SELECT COUNT(*) INTO existing_count FROM invoices
         WHERE workorder_id = NEW.workorder_id
           AND COALESCE(type, 'factuur') = 'factuur'
           AND COALESCE(payment_status, 'concept') <> 'geannuleerd'
           AND deleted_at IS NULL;
        IF existing_count > 0 THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Dit werkorder is al gefactureerd';
        END IF;
    END IF;
END$$
CREATE TRIGGER trg_invoices_one_active_bu
BEFORE UPDATE ON invoices
FOR EACH ROW
BEGIN
    DECLARE existing_count INT DEFAULT 0;
    DECLARE locked_id INT DEFAULT NULL;
    IF COALESCE(NEW.type, 'factuur') = 'factuur'
       AND COALESCE(NEW.payment_status, 'concept') <> 'geannuleerd'
       AND NEW.deleted_at IS NULL AND NEW.workorder_id IS NOT NULL THEN
        SELECT id INTO locked_id FROM workorders
         WHERE id = NEW.workorder_id FOR UPDATE;
        SELECT COUNT(*) INTO existing_count FROM invoices
         WHERE workorder_id = NEW.workorder_id
           AND COALESCE(type, 'factuur') = 'factuur'
           AND COALESCE(payment_status, 'concept') <> 'geannuleerd'
           AND deleted_at IS NULL
           AND id <> NEW.id;
        IF existing_count > 0 THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Dit werkorder is al gefactureerd';
        END IF;
    END IF;
END$$
DELIMITER ;

-- v49: GP-066 Peppol buyer/order reference
-- (zie migration_v49_peppol_buyer_reference.sql).
ALTER TABLE invoices
  ADD COLUMN IF NOT EXISTS buyer_reference VARCHAR(100) NULL,
  ADD COLUMN IF NOT EXISTS purchase_order_reference VARCHAR(100) NULL;

-- v50: GP-069 Car-Pass idempotentie
-- (zie migration_v50_carpass_idempotency.sql).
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

-- v51: GP-082 afleverstatus DELIVERED
-- (zie migration_v51_delivered_status.sql).
ALTER TABLE workorders
  MODIFY status ENUM('OPEN','IN_PROGRESS','WAITING_PARTS',
                     'WAITING_APPROVAL','COMPLETED','INVOICED',
                     'CANCELLED','DELIVERED') DEFAULT 'OPEN';

ALTER TABLE workorders
  ADD COLUMN IF NOT EXISTS delivered_at DATETIME NULL;

INSERT INTO status_definitions
  (status_code, display_name, can_transition_to, requires_approval,
   sort_order, is_active)
VALUES ('DELIVERED', 'Afgeleverd', '[]', 0, 65, 1)
ON DUPLICATE KEY UPDATE
  display_name = VALUES(display_name),
  can_transition_to = VALUES(can_transition_to),
  sort_order = VALUES(sort_order),
  is_active = 1;

UPDATE status_definitions
   SET can_transition_to = '["INVOICED","DELIVERED"]'
 WHERE status_code = 'COMPLETED';

UPDATE status_definitions
   SET can_transition_to = '["DELIVERED"]'
 WHERE status_code = 'INVOICED';
