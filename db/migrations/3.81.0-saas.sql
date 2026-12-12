CREATE TABLE IF NOT EXISTS global_catalog_requests (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL,
 kind ENUM('category','brand','attribute','attribute_value','mapping') NOT NULL,
 label VARCHAR(180) NOT NULL,
 catalog_context VARCHAR(255) NOT NULL,
 fingerprint CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 status ENUM('pending','reviewed','rejected') NOT NULL DEFAULT 'pending',
 review_note VARCHAR(255) NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 reviewed_at DATETIME NULL,
 FOREIGN KEY(tenant_id) REFERENCES tenants(id),
 INDEX(tenant_id,id), INDEX(tenant_id,status,fingerprint), INDEX(tenant_id,created_at), INDEX(status,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
