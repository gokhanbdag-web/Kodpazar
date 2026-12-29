CREATE TABLE IF NOT EXISTS hub_event_streams (
 app_id BIGINT UNSIGNED NOT NULL,
 tenant_id BIGINT UNSIGNED NOT NULL,
 connection_id BIGINT UNSIGNED NOT NULL,
 stream_name VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 next_sequence BIGINT UNSIGNED NOT NULL DEFAULT 1,
 acknowledged_sequence BIGINT UNSIGNED NOT NULL DEFAULT 0,
 paused TINYINT NOT NULL DEFAULT 0,
 last_served_at DATETIME NULL,
 created_at DATETIME NOT NULL,
 updated_at DATETIME NOT NULL,
 PRIMARY KEY(app_id,tenant_id,connection_id,stream_name),
 KEY(tenant_id,last_served_at,paused),
 FOREIGN KEY(app_id) REFERENCES hub_applications(id),
 FOREIGN KEY(tenant_id,connection_id) REFERENCES connections(tenant_id,id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS hub_event_tenant_fairness (
 app_id BIGINT UNSIGNED NOT NULL,
 tenant_id BIGINT UNSIGNED NOT NULL,
 last_served_at DATETIME(6) NOT NULL,
 PRIMARY KEY(app_id,tenant_id),
 KEY(app_id,last_served_at,tenant_id),
 FOREIGN KEY(app_id) REFERENCES hub_applications(id),
 FOREIGN KEY(tenant_id) REFERENCES tenants(id)
) ENGINE=InnoDB;
INSERT IGNORE INTO hub_event_tenant_fairness(app_id,tenant_id,last_served_at)
 SELECT app_id,tenant_id,COALESCE(MAX(last_served_at),UTC_TIMESTAMP(6))
 FROM hub_event_streams GROUP BY app_id,tenant_id;
CREATE TABLE IF NOT EXISTS hub_event_outbox (
 event_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
 app_id BIGINT UNSIGNED NOT NULL,
 tenant_id BIGINT UNSIGNED NOT NULL,
 connection_id BIGINT UNSIGNED NOT NULL,
 stream_name VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 sequence BIGINT UNSIGNED NOT NULL,
 dedupe_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 event_type VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 payload_json MEDIUMTEXT NOT NULL,
 payload_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 signature VARBINARY(64) NOT NULL,
 signing_key_id CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 status ENUM('queued','leased','acked','review') NOT NULL DEFAULT 'queued',
 attempts INT UNSIGNED NOT NULL DEFAULT 0,
 available_at DATETIME NOT NULL,
 lease_token CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL,
 lease_until DATETIME NULL,
 last_error VARCHAR(200) NULL,
 created_at DATETIME NOT NULL,
 acked_at DATETIME NULL,
 UNIQUE(app_id,tenant_id,connection_id,stream_name,sequence),
 UNIQUE(app_id,tenant_id,connection_id,stream_name,dedupe_key),
 KEY(app_id,status,available_at),
 KEY(status,lease_until),
 FOREIGN KEY(app_id,tenant_id,connection_id,stream_name)
  REFERENCES hub_event_streams(app_id,tenant_id,connection_id,stream_name)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS hub_event_inbox (
 app_id BIGINT UNSIGNED NOT NULL,
 event_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 payload_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 sequence BIGINT UNSIGNED NOT NULL,
 outcome ENUM('acknowledged') NOT NULL,
 received_at DATETIME NOT NULL,
 PRIMARY KEY(app_id,event_id),
 KEY(app_id,received_at),
 FOREIGN KEY(app_id) REFERENCES hub_applications(id)
) ENGINE=InnoDB;
