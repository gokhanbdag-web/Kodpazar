CREATE TABLE IF NOT EXISTS hub_applications (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 app_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
 name VARCHAR(180) NOT NULL,
 contract_version VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 source_kind ENUM('sector_erp','web_panel','external_erp') NOT NULL DEFAULT 'sector_erp',
 status ENUM('disabled','active','revoked') NOT NULL DEFAULT 'disabled',
 revision BIGINT UNSIGNED NOT NULL DEFAULT 1,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS hub_sector_profiles (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 namespace VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
 schema_version VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 active TINYINT NOT NULL DEFAULT 0,
 revision BIGINT UNSIGNED NOT NULL DEFAULT 1
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS hub_application_sectors (
 app_id BIGINT UNSIGNED NOT NULL,
 sector_id BIGINT UNSIGNED NOT NULL,
 active TINYINT NOT NULL DEFAULT 0,
 revision BIGINT UNSIGNED NOT NULL DEFAULT 1,
 PRIMARY KEY(app_id,sector_id),
 FOREIGN KEY(app_id) REFERENCES hub_applications(id),
 FOREIGN KEY(sector_id) REFERENCES hub_sector_profiles(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS hub_tenant_bindings (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 app_id BIGINT UNSIGNED NOT NULL,
 external_tenant_id VARCHAR(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
 tenant_id BIGINT UNSIGNED NOT NULL,
 status ENUM('pending','active','suspended','revoked') NOT NULL DEFAULT 'pending',
 revision BIGINT UNSIGNED NOT NULL DEFAULT 1,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE(app_id,external_tenant_id),
 UNIQUE(app_id,id),
 UNIQUE(id,tenant_id),
 FOREIGN KEY(app_id) REFERENCES hub_applications(id),
 FOREIGN KEY(tenant_id) REFERENCES tenants(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS hub_binding_sectors (
 app_id BIGINT UNSIGNED NOT NULL,
 binding_id BIGINT UNSIGNED NOT NULL,
 sector_id BIGINT UNSIGNED NOT NULL,
 active TINYINT NOT NULL DEFAULT 0,
 revision BIGINT UNSIGNED NOT NULL DEFAULT 1,
 PRIMARY KEY(binding_id,sector_id),
 FOREIGN KEY(app_id,binding_id) REFERENCES hub_tenant_bindings(app_id,id),
 FOREIGN KEY(app_id,sector_id) REFERENCES hub_application_sectors(app_id,sector_id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS hub_provisioning_requests (
 app_id BIGINT UNSIGNED NOT NULL,
 request_key VARCHAR(190) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 payload_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 binding_id BIGINT UNSIGNED NULL,
 status ENUM('pending','complete','rejected') NOT NULL DEFAULT 'pending',
 expires_at DATETIME NOT NULL,
 PRIMARY KEY(app_id,request_key),
 FOREIGN KEY(app_id) REFERENCES hub_applications(id),
 FOREIGN KEY(app_id,binding_id) REFERENCES hub_tenant_bindings(app_id,id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS hub_connection_bindings (
 binding_id BIGINT UNSIGNED NOT NULL,
 tenant_id BIGINT UNSIGNED NOT NULL,
 connection_id BIGINT UNSIGNED NOT NULL,
 sector_id BIGINT UNSIGNED NOT NULL,
 authority_pool_ref VARCHAR(190) CHARACTER SET ascii COLLATE ascii_bin NULL,
 active TINYINT NOT NULL DEFAULT 0,
 PRIMARY KEY(binding_id,connection_id,sector_id),
 UNIQUE(connection_id),
 FOREIGN KEY(binding_id,sector_id) REFERENCES hub_binding_sectors(binding_id,sector_id),
 FOREIGN KEY(binding_id,tenant_id) REFERENCES hub_tenant_bindings(id,tenant_id),
 FOREIGN KEY(tenant_id,connection_id) REFERENCES connections(tenant_id,id)
) ENGINE=InnoDB;
