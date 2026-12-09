CREATE TABLE IF NOT EXISTS customer_privacy_erasure (
 tenant_id BIGINT UNSIGNED NOT NULL,
 customer_id BIGINT UNSIGNED NOT NULL,
 erased_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(tenant_id,customer_id),
 FOREIGN KEY(tenant_id,customer_id) REFERENCES customers(tenant_id,id)
) ENGINE=InnoDB;
