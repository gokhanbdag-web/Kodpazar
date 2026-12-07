CREATE TABLE IF NOT EXISTS finance_obligations (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL,
 direction ENUM('receivable','payable') NOT NULL, reference VARCHAR(190) NOT NULL,
 counterparty VARCHAR(180) NOT NULL, amount DECIMAL(14,2) NOT NULL, due_on DATE NOT NULL,
 description VARCHAR(1000) NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE(tenant_id,id), UNIQUE(tenant_id,reference), INDEX(tenant_id,due_on),
 FOREIGN KEY(tenant_id) REFERENCES tenants(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS finance_payments (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL,
 obligation_id BIGINT UNSIGNED NOT NULL, reference VARCHAR(190) NOT NULL,
 amount DECIMAL(14,2) NOT NULL, paid_on DATE NOT NULL, method ENUM('cash','bank','other') NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE(tenant_id,reference), INDEX(tenant_id,obligation_id),
 FOREIGN KEY(tenant_id,obligation_id) REFERENCES finance_obligations(tenant_id,id)
) ENGINE=InnoDB;
