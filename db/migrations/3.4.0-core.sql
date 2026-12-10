CREATE TABLE IF NOT EXISTS settlement_records (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, connection_id BIGINT UNSIGNED NOT NULL,
 order_id BIGINT UNSIGNED NOT NULL, external_reference VARCHAR(190) NOT NULL,
 expected_amount DECIMAL(14,2) NOT NULL, paid_amount DECIMAL(14,2) NULL,
 due_date DATE NOT NULL, paid_date DATE NULL, description VARCHAR(1000) NOT NULL DEFAULT '',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE(tenant_id,connection_id,external_reference),
 UNIQUE(tenant_id,connection_id,order_id), INDEX(tenant_id,due_date),
 FOREIGN KEY(tenant_id,connection_id) REFERENCES connections(tenant_id,id), FOREIGN KEY(tenant_id,order_id) REFERENCES orders(tenant_id,id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS operating_expenses (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, category VARCHAR(30) NOT NULL,
 amount DECIMAL(14,2) NOT NULL, incurred_on DATE NOT NULL, description VARCHAR(1000) NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX(tenant_id,incurred_on),
 FOREIGN KEY(tenant_id) REFERENCES tenants(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS notification_reads (
 tenant_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL, event_id BIGINT UNSIGNED NOT NULL,
 read_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY(tenant_id,user_id,event_id),
 FOREIGN KEY(tenant_id) REFERENCES tenants(id), FOREIGN KEY(user_id) REFERENCES users(id),
 FOREIGN KEY(event_id) REFERENCES domain_events(id) ON DELETE CASCADE
) ENGINE=InnoDB;
