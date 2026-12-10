CREATE TABLE IF NOT EXISTS damaged_inventory (
 tenant_id BIGINT UNSIGNED NOT NULL, variant_id BIGINT UNSIGNED NOT NULL, warehouse_id BIGINT UNSIGNED NOT NULL,
 quantity INT UNSIGNED NOT NULL DEFAULT 0, PRIMARY KEY(tenant_id,variant_id,warehouse_id),
 FOREIGN KEY(tenant_id,variant_id) REFERENCES variants(tenant_id,id),
 FOREIGN KEY(tenant_id,warehouse_id) REFERENCES warehouses(tenant_id,id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS damaged_movements (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL,
 variant_id BIGINT UNSIGNED NOT NULL, warehouse_id BIGINT UNSIGNED NOT NULL,
 delta INT NOT NULL, reason VARCHAR(190) NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX(tenant_id,id), FOREIGN KEY(tenant_id,variant_id) REFERENCES variants(tenant_id,id),
 FOREIGN KEY(tenant_id,warehouse_id) REFERENCES warehouses(tenant_id,id)
) ENGINE=InnoDB;
