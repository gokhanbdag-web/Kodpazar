CREATE TABLE IF NOT EXISTS global_catalog_mapping_history (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 mapping_id BIGINT UNSIGNED NOT NULL,
 evidence_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 snapshot JSON NOT NULL,
 archived_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX(mapping_id,id),
 FOREIGN KEY(mapping_id) REFERENCES global_catalog_provider_categories(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
