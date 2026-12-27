ALTER TABLE hub_delegations MODIFY scope_name ENUM('credential.write','credential.refresh','credential.revoke','connection.read','connection.authenticate','category.manage','stock.write','projection.write') NOT NULL;
CREATE TABLE IF NOT EXISTS hub_source_pool_reviews (
 tenant_id BIGINT UNSIGNED NOT NULL,
 pool_ref VARCHAR(190) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 binding_id BIGINT UNSIGNED NOT NULL,
 connection_id BIGINT UNSIGNED NOT NULL UNIQUE,
 sector_id BIGINT UNSIGNED NOT NULL,
 PRIMARY KEY(tenant_id,pool_ref),
 FOREIGN KEY(binding_id,tenant_id) REFERENCES hub_tenant_bindings(id,tenant_id),
 FOREIGN KEY(binding_id,connection_id,sector_id) REFERENCES hub_connection_bindings(binding_id,connection_id,sector_id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS hub_stock_cutoffs (
 tenant_id BIGINT UNSIGNED NOT NULL,
 pool_ref VARCHAR(190) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 cut_at DATETIME NOT NULL,
 PRIMARY KEY(tenant_id,pool_ref),
 FOREIGN KEY(tenant_id,pool_ref) REFERENCES hub_stock_authorities(tenant_id,pool_ref)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS hub_projection_targets (
 target_app_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
 module_id VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
 active TINYINT NOT NULL DEFAULT 1,
 FOREIGN KEY(target_app_id) REFERENCES hub_applications(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS hub_projection_categories (
 target_app_id BIGINT UNSIGNED NOT NULL,
 category_id BIGINT UNSIGNED NOT NULL,
 active TINYINT NOT NULL DEFAULT 1,
 revision INT UNSIGNED NOT NULL DEFAULT 1,
 PRIMARY KEY(target_app_id,category_id),
 FOREIGN KEY(target_app_id) REFERENCES hub_projection_targets(target_app_id),
 FOREIGN KEY(category_id) REFERENCES global_catalog_categories(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS hub_projection_tariffs (
 target_app_id BIGINT UNSIGNED NOT NULL,
 category_id BIGINT UNSIGNED NOT NULL,
 revision INT UNSIGNED NOT NULL,
 valid_from DATETIME NOT NULL,
 commission_bps INT UNSIGNED NOT NULL,
 vat_bps INT UNSIGNED NOT NULL,
 inherit_children TINYINT NOT NULL,
 PRIMARY KEY(target_app_id,category_id,revision),
 FOREIGN KEY(target_app_id,category_id) REFERENCES hub_projection_categories(target_app_id,category_id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS hub_stock_projections (
 ref CHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL,
 pool_ref VARCHAR(190) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 sku VARCHAR(190) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 binding_id BIGINT UNSIGNED NOT NULL,
 sector_id BIGINT UNSIGNED NOT NULL,
 target_connection_id BIGINT UNSIGNED NOT NULL,
 target_app_id BIGINT UNSIGNED NOT NULL,
 revision INT UNSIGNED NOT NULL,
 quantity INT UNSIGNED NOT NULL,
 state ENUM('held','closed') NOT NULL,
 UNIQUE(tenant_id,pool_ref,sku,target_connection_id),
 FOREIGN KEY(tenant_id,pool_ref,sku) REFERENCES hub_stock_snapshots(tenant_id,pool_ref,sku),
 FOREIGN KEY(binding_id,tenant_id) REFERENCES hub_tenant_bindings(id,tenant_id),
 FOREIGN KEY(binding_id,target_connection_id,sector_id) REFERENCES hub_connection_bindings(binding_id,connection_id,sector_id),
 FOREIGN KEY(target_app_id) REFERENCES hub_projection_targets(target_app_id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS hub_projection_versions (
 projection_ref CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 revision INT UNSIGNED NOT NULL,
 source_version INT UNSIGNED NOT NULL,
 source_grant CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 app_revision BIGINT UNSIGNED NOT NULL,
 binding_revision BIGINT UNSIGNED NOT NULL,
 target_app_revision BIGINT UNSIGNED NOT NULL,
 source_policy_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 target_policy_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 request_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 payload_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 payload_json MEDIUMTEXT NOT NULL,
 created_at DATETIME NOT NULL,
 closed_at DATETIME NULL,
 PRIMARY KEY(projection_ref,revision),
 FOREIGN KEY(projection_ref) REFERENCES hub_stock_projections(ref)
) ENGINE=InnoDB;
