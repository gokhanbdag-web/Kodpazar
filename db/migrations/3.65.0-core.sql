CREATE TABLE IF NOT EXISTS provider_product_values (
 tenant_id BIGINT UNSIGNED NOT NULL,
 product_id BIGINT UNSIGNED NOT NULL,
 connection_id BIGINT UNSIGNED NOT NULL,
 values_json JSON NOT NULL,
 PRIMARY KEY(tenant_id,product_id,connection_id),
 FOREIGN KEY(tenant_id,product_id) REFERENCES products(tenant_id,id) ON DELETE CASCADE,
 FOREIGN KEY(tenant_id,connection_id) REFERENCES connections(tenant_id,id) ON DELETE CASCADE
) ENGINE=InnoDB;
