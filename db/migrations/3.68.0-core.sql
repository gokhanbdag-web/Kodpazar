CREATE TABLE IF NOT EXISTS provider_order_observations (
 tenant_id BIGINT UNSIGNED NOT NULL,
 connection_id BIGINT UNSIGNED NOT NULL,
 external_id VARCHAR(190) NOT NULL,
 job_id BIGINT UNSIGNED NOT NULL,
 state VARCHAR(20) NOT NULL,
 payload MEDIUMTEXT NOT NULL,
 payload_hash CHAR(64) NOT NULL,
 observed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(tenant_id,connection_id,external_id,job_id),
 FOREIGN KEY(tenant_id,connection_id) REFERENCES connections(tenant_id,id)
) ENGINE=InnoDB;
INSERT INTO provider_order_observations(tenant_id,connection_id,external_id,job_id,state,payload,payload_hash,observed_at)
 SELECT tenant_id,connection_id,external_id,job_id,state,CAST(payload AS CHAR),SHA2(CAST(payload AS CHAR),256),observed_at FROM provider_order_snapshots
 ON DUPLICATE KEY UPDATE job_id=provider_order_observations.job_id;

CREATE TABLE IF NOT EXISTS provider_pending_revisions (
 tenant_id BIGINT UNSIGNED NOT NULL,
 connection_id BIGINT UNSIGNED NOT NULL,
 external_id VARCHAR(190) NOT NULL,
 reference VARCHAR(190) NOT NULL,
 revision_hash CHAR(64) NOT NULL,
 order_id BIGINT UNSIGNED NOT NULL,
 job_id BIGINT UNSIGNED NOT NULL,
 confirmed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(tenant_id,connection_id,external_id,reference),
 FOREIGN KEY(tenant_id,connection_id) REFERENCES connections(tenant_id,id),
 FOREIGN KEY(order_id) REFERENCES orders(id)
) ENGINE=InnoDB;
