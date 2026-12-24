CREATE TABLE IF NOT EXISTS hub_projection_variant_keys (
 tenant_id BIGINT UNSIGNED NOT NULL,
 pool_ref VARCHAR(190) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 target_connection_id BIGINT UNSIGNED NOT NULL,
 product_ref VARCHAR(190) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 variant_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 projection_ref CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
 PRIMARY KEY(tenant_id,pool_ref,target_connection_id,product_ref,variant_digest),
 FOREIGN KEY(projection_ref) REFERENCES hub_stock_projections(ref)
) ENGINE=InnoDB;
