CREATE TABLE IF NOT EXISTS hub_auto_provisioning (
 app_id BIGINT UNSIGNED PRIMARY KEY,
 active TINYINT NOT NULL DEFAULT 0,
 FOREIGN KEY(app_id) REFERENCES hub_applications(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS hub_service_tenants (
 binding_id BIGINT UNSIGNED PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL UNIQUE,
 owner_subject_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 FOREIGN KEY(binding_id,tenant_id) REFERENCES hub_tenant_bindings(id,tenant_id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS hub_application_origins (
 app_id BIGINT UNSIGNED NOT NULL,
 origin VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 active TINYINT NOT NULL DEFAULT 0,
 PRIMARY KEY(app_id,origin),
 FOREIGN KEY(app_id) REFERENCES hub_applications(id)
) ENGINE=InnoDB;
