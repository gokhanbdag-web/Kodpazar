CREATE TABLE IF NOT EXISTS fulfillment_rules (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL,
 source_key VARCHAR(100) NOT NULL, connection_id BIGINT UNSIGNED NOT NULL,
 kind VARCHAR(30) NOT NULL, enabled TINYINT NOT NULL DEFAULT 1,
 UNIQUE(tenant_id,source_key,kind),
 FOREIGN KEY(tenant_id,connection_id) REFERENCES connections(tenant_id,id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS fulfillment_tasks (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL,
 order_id BIGINT UNSIGNED NOT NULL, connection_id BIGINT UNSIGNED NOT NULL,
 kind VARCHAR(30) NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'pending',
 reason VARCHAR(500) NOT NULL DEFAULT '', created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE(tenant_id,order_id,kind),
 FOREIGN KEY(tenant_id,order_id) REFERENCES orders(tenant_id,id),
 FOREIGN KEY(tenant_id,connection_id) REFERENCES connections(tenant_id,id)
) ENGINE=InnoDB;
