CREATE TABLE IF NOT EXISTS manual_reservations (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL, variant_id BIGINT UNSIGNED NOT NULL, warehouse_id BIGINT UNSIGNED NOT NULL,
 quantity INT UNSIGNED NOT NULL, expires_at DATETIME NOT NULL, released_at DATETIME NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX(tenant_id,variant_id,warehouse_id,released_at), INDEX(released_at,expires_at),
 FOREIGN KEY(tenant_id,variant_id) REFERENCES variants(tenant_id,id),
 FOREIGN KEY(tenant_id,warehouse_id) REFERENCES warehouses(tenant_id,id)
) ENGINE=InnoDB;
