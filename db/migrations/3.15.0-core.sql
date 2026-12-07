CREATE TABLE IF NOT EXISTS settlement_receipts (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL,
 settlement_id BIGINT UNSIGNED NOT NULL, reference VARCHAR(190) NOT NULL,
 amount DECIMAL(14,2) NOT NULL, paid_on DATE NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE(tenant_id,reference), INDEX(tenant_id,settlement_id),
 FOREIGN KEY(tenant_id) REFERENCES tenants(id), FOREIGN KEY(settlement_id) REFERENCES settlement_records(id)
) ENGINE=InnoDB;
