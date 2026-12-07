CREATE TABLE IF NOT EXISTS module_metrics (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id BIGINT UNSIGNED NOT NULL,
    connection_id BIGINT UNSIGNED NOT NULL,
    job_id BIGINT UNSIGNED NOT NULL,
    metric_key VARCHAR(64) NOT NULL,
    metric_value DECIMAL(18,4) NOT NULL,
    recorded_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(tenant_id,job_id,metric_key),
    INDEX(tenant_id,connection_id,metric_key,recorded_at),
    FOREIGN KEY(tenant_id,connection_id) REFERENCES connections(tenant_id,id),
    FOREIGN KEY(job_id) REFERENCES jobs(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS dashboard_preferences (
    tenant_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    preferences JSON NOT NULL,
    PRIMARY KEY(tenant_id,user_id),
    FOREIGN KEY(tenant_id) REFERENCES tenants(id),
    FOREIGN KEY(user_id) REFERENCES users(id)
) ENGINE=InnoDB;
