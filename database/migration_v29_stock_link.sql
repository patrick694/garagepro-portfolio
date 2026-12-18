-- L7/L8: voorraadkoppeling op werkorderlijn + besteld-vlag
ALTER TABLE workorder_lines
  ADD COLUMN stock_item_id int(11) DEFAULT NULL,
  ADD COLUMN is_ordered tinyint(1) NOT NULL DEFAULT 0,
  ADD KEY idx_wol_stock (stock_item_id),
  ADD CONSTRAINT fk_wol_stock FOREIGN KEY (stock_item_id) REFERENCES stock_items (id) ON DELETE SET NULL;
