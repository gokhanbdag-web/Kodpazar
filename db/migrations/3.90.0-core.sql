ALTER TABLE hub_delegations MODIFY scope_name ENUM('credential.write','credential.refresh','credential.revoke','connection.read','connection.authenticate','category.manage') NOT NULL;
CREATE TABLE IF NOT EXISTS hub_category_targets (
 binding_id BIGINT UNSIGNED NOT NULL,
 tenant_id BIGINT UNSIGNED NOT NULL,
 connection_id BIGINT UNSIGNED NOT NULL,
 sector_id BIGINT UNSIGNED NOT NULL,
 category_id BIGINT UNSIGNED NOT NULL,
 mapping_id BIGINT UNSIGNED NOT NULL,
 schema_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 approval_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 policy_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 app_revision BIGINT UNSIGNED NOT NULL,
 binding_revision BIGINT UNSIGNED NOT NULL,
 revision BIGINT UNSIGNED NOT NULL DEFAULT 1,
 active TINYINT NOT NULL DEFAULT 1,
 approved_at DATETIME NOT NULL,
 PRIMARY KEY(connection_id,category_id),
 FOREIGN KEY(binding_id,tenant_id) REFERENCES hub_tenant_bindings(id,tenant_id),
 FOREIGN KEY(binding_id,connection_id,sector_id) REFERENCES hub_connection_bindings(binding_id,connection_id,sector_id),
 FOREIGN KEY(mapping_id,category_id) REFERENCES global_catalog_provider_categories(id,category_id)
) ENGINE=InnoDB;
