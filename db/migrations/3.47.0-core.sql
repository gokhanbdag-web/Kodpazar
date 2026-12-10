CREATE TABLE IF NOT EXISTS shipping_provider_observations (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL,
 connection_id BIGINT UNSIGNED NOT NULL,
 record_kind VARCHAR(16) NOT NULL,
 record_id BIGINT UNSIGNED NOT NULL,
 job_id BIGINT UNSIGNED NOT NULL,
 external_id VARCHAR(190) NOT NULL,
 charge_kind VARCHAR(16) NULL,
 gross_amount DECIMAL(14,2) UNSIGNED NULL,
 invoice_reference VARCHAR(190) NULL,
 billed_on DATE NULL,
 delivered_at DATETIME NULL,
 fingerprint CHAR(64) NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY(tenant_id,connection_id,record_kind,record_id,fingerprint),
 KEY(tenant_id,connection_id,record_kind,record_id,id),
 FOREIGN KEY(tenant_id,connection_id) REFERENCES connections(tenant_id,id),
 FOREIGN KEY(job_id) REFERENCES jobs(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS shipping_tariff_snapshots (
 tenant_id BIGINT UNSIGNED NOT NULL,
 connection_id BIGINT UNSIGNED NOT NULL,
 record_kind VARCHAR(16) NOT NULL,
 record_id BIGINT UNSIGNED NOT NULL,
 desi DECIMAL(10,2) UNSIGNED NOT NULL,
 upper_desi DECIMAL(10,2) UNSIGNED NULL,
 gross_price DECIMAL(14,2) UNSIGNED NULL,
 quoted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(tenant_id,connection_id,record_kind,record_id),
 FOREIGN KEY(tenant_id,connection_id) REFERENCES connections(tenant_id,id)
) ENGINE=InnoDB;
