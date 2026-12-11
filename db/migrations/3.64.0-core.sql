CREATE TABLE IF NOT EXISTS provider_settlement_checks (
 tenant_id BIGINT UNSIGNED NOT NULL,
 connection_id BIGINT UNSIGNED NOT NULL,
 external_id VARCHAR(190) NOT NULL,
 job_id BIGINT UNSIGNED NOT NULL,
 state VARCHAR(20) NOT NULL,
 local_net DECIMAL(14,2) NULL,
 remote_expected DECIMAL(14,2) NOT NULL,
 remote_received DECIMAL(14,2) NOT NULL,
 difference DECIMAL(14,2) NULL,
 checked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(tenant_id,connection_id,external_id),
 FOREIGN KEY(tenant_id,connection_id) REFERENCES connections(tenant_id,id),
 FOREIGN KEY(job_id) REFERENCES jobs(id) ON DELETE CASCADE
) ENGINE=InnoDB;
