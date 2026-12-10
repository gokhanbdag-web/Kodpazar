CREATE TABLE IF NOT EXISTS api_tokens (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(120) NOT NULL,
    token_hash CHAR(64) NOT NULL UNIQUE,
    scopes JSON NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    last_used_at DATETIME NULL,
    revoked_at DATETIME NULL,
    FOREIGN KEY(tenant_id) REFERENCES tenants(id),
    INDEX(tenant_id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS webhook_receipts (
    tenant_id BIGINT UNSIGNED NOT NULL,
    connection_id BIGINT UNSIGNED NOT NULL,
    event_hash CHAR(64) NOT NULL,
    job_id BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY(tenant_id,connection_id,event_hash),
    FOREIGN KEY(tenant_id,connection_id) REFERENCES connections(tenant_id,id),
    FOREIGN KEY(job_id) REFERENCES jobs(id)
) ENGINE=InnoDB;
