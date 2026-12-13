CREATE TABLE IF NOT EXISTS global_catalog_brands (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 name VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
 active TINYINT(1) NOT NULL DEFAULT 1,
 UNIQUE(name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS global_catalog_provider_brands (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 brand_id BIGINT UNSIGNED NOT NULL,
 provider VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 external_id VARCHAR(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
 status ENUM('verified','stale') NOT NULL,
 evidence_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 verified_at DATETIME NOT NULL,
 UNIQUE(provider,brand_id),
 UNIQUE(provider,external_id),
 FOREIGN KEY(brand_id) REFERENCES global_catalog_brands(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS global_catalog_product_brands (
 tenant_id BIGINT UNSIGNED NOT NULL,
 product_id BIGINT UNSIGNED NOT NULL,
 brand_id BIGINT UNSIGNED NOT NULL,
 PRIMARY KEY(tenant_id,product_id),
 INDEX(brand_id),
 FOREIGN KEY(tenant_id,product_id) REFERENCES products(tenant_id,id) ON DELETE CASCADE,
 FOREIGN KEY(brand_id) REFERENCES global_catalog_brands(id)
) ENGINE=InnoDB;
