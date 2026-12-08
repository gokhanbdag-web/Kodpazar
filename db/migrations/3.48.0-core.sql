CREATE TABLE IF NOT EXISTS shipping_tracking_events (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL,
 connection_id BIGINT UNSIGNED NOT NULL,
 record_kind VARCHAR(16) NOT NULL,
 record_id BIGINT UNSIGNED NOT NULL,
 event_reference VARCHAR(190) NOT NULL,
 event_at DATETIME NOT NULL,
 event_status VARCHAR(30) NOT NULL,
 description VARCHAR(500) NOT NULL DEFAULT '',
 fingerprint CHAR(64) NOT NULL,
 UNIQUE KEY(tenant_id,connection_id,record_kind,record_id,event_reference),
 FOREIGN KEY(tenant_id,connection_id) REFERENCES connections(tenant_id,id)
) ENGINE=InnoDB;
