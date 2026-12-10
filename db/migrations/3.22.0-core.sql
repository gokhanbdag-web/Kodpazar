CREATE TABLE IF NOT EXISTS channel_records (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL,
 connection_id BIGINT UNSIGNED NOT NULL, kind VARCHAR(30) NOT NULL, external_id VARCHAR(190) NOT NULL,
 payload JSON NOT NULL, local_id BIGINT UNSIGNED NULL, refreshed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE(tenant_id,connection_id,kind,external_id), INDEX(tenant_id,kind,refreshed_at),
 FOREIGN KEY(tenant_id,connection_id) REFERENCES connections(tenant_id,id)
) ENGINE=InnoDB;
