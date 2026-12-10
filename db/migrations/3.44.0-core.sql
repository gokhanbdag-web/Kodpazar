CREATE TABLE IF NOT EXISTS channel_stock_allocations (
 tenant_id BIGINT UNSIGNED NOT NULL,
 variant_id BIGINT UNSIGNED NOT NULL,
 warehouse_id BIGINT UNSIGNED NOT NULL,
 connection_id BIGINT UNSIGNED NOT NULL,
 quantity INT UNSIGNED NOT NULL DEFAULT 0,
 reserved INT UNSIGNED NOT NULL DEFAULT 0,
 PRIMARY KEY(tenant_id,variant_id,warehouse_id,connection_id),
 FOREIGN KEY(tenant_id,variant_id,warehouse_id) REFERENCES inventory(tenant_id,variant_id,warehouse_id),
 FOREIGN KEY(tenant_id,connection_id) REFERENCES connections(tenant_id,id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS order_stock_allocations (
 item_id BIGINT UNSIGNED PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL,
 connection_id BIGINT UNSIGNED NOT NULL,
 FOREIGN KEY(item_id) REFERENCES order_items(id),
 FOREIGN KEY(tenant_id,connection_id) REFERENCES connections(tenant_id,id)
) ENGINE=InnoDB;
