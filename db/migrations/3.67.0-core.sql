CREATE TABLE IF NOT EXISTS provider_cancellation_resolutions (
 tenant_id BIGINT UNSIGNED NOT NULL,
 connection_id BIGINT UNSIGNED NOT NULL,
 external_id VARCHAR(190) NOT NULL,
 claim_id VARCHAR(190) NOT NULL,
 claim_hash CHAR(64) NOT NULL,
 return_id BIGINT UNSIGNED NOT NULL,
 job_id BIGINT UNSIGNED NOT NULL,
 confirmed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(tenant_id,connection_id,external_id,claim_id),
 UNIQUE(return_id),
 FOREIGN KEY(tenant_id,connection_id) REFERENCES connections(tenant_id,id),
 FOREIGN KEY(return_id) REFERENCES order_returns(id)
) ENGINE=InnoDB;
