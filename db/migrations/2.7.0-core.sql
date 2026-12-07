CREATE TABLE IF NOT EXISTS fulfillment_files (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL,
 connection_id BIGINT UNSIGNED NOT NULL,
 record_type VARCHAR(16) NOT NULL,
 record_id BIGINT UNSIGNED NOT NULL,
 kind VARCHAR(30) NOT NULL,
 mime VARCHAR(80) NOT NULL,
 checksum CHAR(64) NOT NULL,
 content MEDIUMBLOB NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE(tenant_id,connection_id,record_type,record_id,kind,checksum),
 FOREIGN KEY(tenant_id,connection_id) REFERENCES connections(tenant_id,id)
) ENGINE=InnoDB;
