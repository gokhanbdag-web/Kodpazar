CREATE TABLE IF NOT EXISTS module_version_observations (
 tenant_id BIGINT UNSIGNED NOT NULL,
 module_id VARCHAR(80) NOT NULL,
 observed_version VARCHAR(64) NOT NULL,
 observed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(tenant_id,module_id),
 FOREIGN KEY(tenant_id) REFERENCES tenants(id)
) ENGINE=InnoDB;
