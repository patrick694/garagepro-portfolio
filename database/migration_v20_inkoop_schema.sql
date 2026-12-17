-- =============================================================================
-- Migration v20 — Inkoop-module: werkorder → inkooporder → voorraad
-- =============================================================================
-- Versie   : 20
-- Datum    : 2026-02-21
-- Auteur   : GaragePro
-- Beschr.  : Voegt workorder_lines toe (regels per leverancier), breidt
--            order_items en stock_movements uit voor de complete inkoop-keten.
-- =============================================================================

-- 1. Werkorder-regels (per leverancier, per werkorder)
-- Wordt gebruikt door OrderService::createFromWorkOrder() om automatisch
-- inkooporders te groeperen per leverancier.

CREATE TABLE IF NOT EXISTS `workorder_lines` (
    `id`              INT          NOT NULL AUTO_INCREMENT,
    `workorder_id`    INT          NOT NULL,
    `supplier_id`     INT          NULL     COMMENT 'NULL = onbekende leverancier',
    `part_code`       VARCHAR(100) NOT NULL COMMENT 'Overeenkomt met stock_items.part_code',
    `description`     VARCHAR(255) NOT NULL DEFAULT '',
    `quantity`        DECIMAL(10,2) NOT NULL DEFAULT 1,
    `price_unit`      DECIMAL(10,2) NOT NULL DEFAULT 0 COMMENT 'Verkoopprijs excl. BTW',
    `buy_price_unit`  DECIMAL(10,2) NOT NULL DEFAULT 0 COMMENT 'Inkoopprijs excl. BTW',
    `vat_percentage`  DECIMAL(5,2) NOT NULL DEFAULT 21.00,
    `is_ordered`      TINYINT(1)   NOT NULL DEFAULT 0 COMMENT '1 = opgenomen in een inkooporder',
    `order_item_id`   INT          NULL     COMMENT 'FK naar order_items.id na aanmaak inkooporder',
    `created_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    INDEX `idx_workorder_lines_workorder` (`workorder_id`),
    INDEX `idx_workorder_lines_supplier`  (`supplier_id`),
    INDEX `idx_workorder_lines_part_code` (`part_code`),
    INDEX `idx_workorder_lines_is_ordered` (`is_ordered`),
    CONSTRAINT `fk_wol_workorder`
        FOREIGN KEY (`workorder_id`) REFERENCES `workorders` (`id`)
        ON DELETE CASCADE,
    CONSTRAINT `fk_wol_supplier`
        FOREIGN KEY (`supplier_id`)  REFERENCES `suppliers` (`id`)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Onderdelen per werkorder die ingekocht moeten worden';

-- 2. Breid order_items uit: koppeling terug naar werkorder-regel

ALTER TABLE `order_items`
    ADD COLUMN IF NOT EXISTS `is_on_workorder`  TINYINT(1) NOT NULL DEFAULT 1
        COMMENT '1 = afkomstig van werkorder-regel via createFromWorkOrder',
    ADD COLUMN IF NOT EXISTS `workorder_line_id` INT NULL
        COMMENT 'FK naar workorder_lines.id — NULL bij handmatige inkoop';

-- Voeg FK toe alleen als de FK nog niet bestaat
SET @fk_exists = (
    SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE()
      AND TABLE_NAME        = 'order_items'
      AND CONSTRAINT_NAME   = 'fk_oi_workorder_line'
      AND CONSTRAINT_TYPE   = 'FOREIGN KEY'
);
SET @sql = IF(@fk_exists = 0,
    'ALTER TABLE `order_items` ADD CONSTRAINT `fk_oi_workorder_line`
     FOREIGN KEY (`workorder_line_id`) REFERENCES `workorder_lines` (`id`) ON DELETE SET NULL',
    'SELECT 1'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 3. Breid stock_movements uit: koppeling aan inkooporder voor traceerbaarheid

ALTER TABLE `stock_movements`
    ADD COLUMN IF NOT EXISTS `supplier_order_id` INT NULL
        COMMENT 'FK naar orders.id — bij inkoop via receiveItems()';
