CREATE TABLE IF NOT EXISTS inbound_records (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL,
 connection_id BIGINT UNSIGNED NOT NULL,
 kind VARCHAR(20) NOT NULL,
 external_id VARCHAR(190) NOT NULL,
 payload JSON NOT NULL,
 status VARCHAR(20) NOT NULL DEFAULT 'pending',
 local_id BIGINT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE(tenant_id,connection_id,kind,external_id),
 FOREIGN KEY(tenant_id,connection_id) REFERENCES connections(tenant_id,id),
 INDEX(tenant_id,connection_id,status)
) ENGINE=InnoDB;
