CREATE TABLE IF NOT EXISTS hub_stock_recovery_reviews (
 review_ref CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL,
 pool_ref VARCHAR(190) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 context_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 reviewed_at DATETIME NOT NULL,
 active TINYINT NOT NULL DEFAULT 1,
 completed_at DATETIME NULL,
 KEY(tenant_id,pool_ref,active),
 FOREIGN KEY(tenant_id,pool_ref) REFERENCES hub_stock_authorities(tenant_id,pool_ref)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS hub_stock_recovery_floors (
 tenant_id BIGINT UNSIGNED NOT NULL,
 pool_ref VARCHAR(190) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 sku VARCHAR(190) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 minimum_version INT UNSIGNED NOT NULL,
 PRIMARY KEY(tenant_id,pool_ref,sku),
 FOREIGN KEY(tenant_id,pool_ref,sku) REFERENCES hub_stock_snapshots(tenant_id,pool_ref,sku)
) ENGINE=InnoDB;
