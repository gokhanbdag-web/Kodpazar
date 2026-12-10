CREATE TABLE IF NOT EXISTS module_schedules (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, connection_id BIGINT UNSIGNED NOT NULL,
 operation VARCHAR(60) NOT NULL, interval_minutes INT UNSIGNED NOT NULL, enabled TINYINT NOT NULL DEFAULT 1,
 next_run DATETIME NOT NULL, last_enqueued DATETIME NULL,
 UNIQUE(tenant_id,connection_id,operation), INDEX(enabled,next_run),
 FOREIGN KEY(tenant_id,connection_id) REFERENCES connections(tenant_id,id)
) ENGINE=InnoDB;
