CREATE TABLE IF NOT EXISTS channel_price_rules (
 tenant_id BIGINT UNSIGNED NOT NULL, product_id BIGINT UNSIGNED NOT NULL, connection_id BIGINT UNSIGNED NOT NULL,
 fixed_cost DECIMAL(14,2) NOT NULL, commission DECIMAL(5,2) NOT NULL, margin DECIMAL(5,2) NOT NULL,
 PRIMARY KEY(tenant_id,product_id,connection_id),
 FOREIGN KEY(tenant_id,product_id) REFERENCES products(tenant_id,id) ON DELETE CASCADE,
 FOREIGN KEY(tenant_id,connection_id) REFERENCES connections(tenant_id,id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS channel_stock_caps (
 tenant_id BIGINT UNSIGNED NOT NULL, variant_id BIGINT UNSIGNED NOT NULL, connection_id BIGINT UNSIGNED NOT NULL,
 maximum INT UNSIGNED NOT NULL,
 PRIMARY KEY(tenant_id,variant_id,connection_id),
 FOREIGN KEY(tenant_id,variant_id) REFERENCES variants(tenant_id,id) ON DELETE CASCADE,
 FOREIGN KEY(tenant_id,connection_id) REFERENCES connections(tenant_id,id)
) ENGINE=InnoDB;
