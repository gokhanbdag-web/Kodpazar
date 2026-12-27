ALTER TABLE hub_delegations MODIFY scope_name ENUM('credential.write','credential.refresh','credential.revoke','connection.read','connection.authenticate','category.manage','stock.write') NOT NULL;
CREATE TABLE IF NOT EXISTS hub_stock_authorities (
 tenant_id BIGINT UNSIGNED NOT NULL,
 pool_ref VARCHAR(190) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 binding_id BIGINT UNSIGNED NOT NULL,
 connection_id BIGINT UNSIGNED NOT NULL,
 sector_id BIGINT UNSIGNED NOT NULL,
 PRIMARY KEY(tenant_id,pool_ref),
 UNIQUE(connection_id),
 FOREIGN KEY(binding_id,tenant_id) REFERENCES hub_tenant_bindings(id,tenant_id),
 FOREIGN KEY(binding_id,connection_id,sector_id) REFERENCES hub_connection_bindings(binding_id,connection_id,sector_id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS hub_stock_snapshots (
 tenant_id BIGINT UNSIGNED NOT NULL,
 pool_ref VARCHAR(190) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 sku VARCHAR(190) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 source_version INT UNSIGNED NOT NULL,
 offered_quantity INT UNSIGNED NOT NULL,
 category_id BIGINT UNSIGNED NOT NULL,
 product_type VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 country VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 payload_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 policy_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 app_revision BIGINT UNSIGNED NOT NULL,
 binding_revision BIGINT UNSIGNED NOT NULL,
 received_at DATETIME NOT NULL,
 PRIMARY KEY(tenant_id,pool_ref,sku),
 FOREIGN KEY(tenant_id,pool_ref) REFERENCES hub_stock_authorities(tenant_id,pool_ref),
 FOREIGN KEY(category_id) REFERENCES global_catalog_categories(id)
) ENGINE=InnoDB;
