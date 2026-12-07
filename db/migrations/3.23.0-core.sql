CREATE TABLE IF NOT EXISTS inbound_policies (
 tenant_id BIGINT UNSIGNED NOT NULL, connection_id BIGINT UNSIGNED NOT NULL,
 kind VARCHAR(20) NOT NULL, policy VARCHAR(30) NOT NULL, warehouse_id BIGINT UNSIGNED NULL,
 PRIMARY KEY(tenant_id,connection_id,kind), FOREIGN KEY(tenant_id,connection_id) REFERENCES connections(tenant_id,id), FOREIGN KEY(tenant_id,warehouse_id) REFERENCES warehouses(tenant_id,id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS inbound_policy_errors (
 record_id BIGINT UNSIGNED PRIMARY KEY, reason VARCHAR(500) NOT NULL, FOREIGN KEY(record_id) REFERENCES inbound_records(id) ON DELETE CASCADE
) ENGINE=InnoDB;
