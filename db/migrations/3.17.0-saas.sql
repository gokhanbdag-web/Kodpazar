CREATE TABLE IF NOT EXISTS subscription_reminders (
 tenant_id BIGINT UNSIGNED NOT NULL, expires_at DATETIME NOT NULL, PRIMARY KEY(tenant_id,expires_at),
 FOREIGN KEY(tenant_id) REFERENCES tenants(id)
) ENGINE=InnoDB;
