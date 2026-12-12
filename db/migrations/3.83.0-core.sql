CREATE TABLE IF NOT EXISTS global_catalog_label_history (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 category_id BIGINT UNSIGNED NOT NULL,
 release_id BIGINT UNSIGNED NOT NULL,
 previous_release_id BIGINT UNSIGNED NOT NULL,
 previous_name VARCHAR(255) NOT NULL,
 next_name VARCHAR(255) NOT NULL,
 plan_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE(category_id,release_id),
 FOREIGN KEY(category_id) REFERENCES global_catalog_categories(id),
 FOREIGN KEY(release_id) REFERENCES global_catalog_releases(id),
 FOREIGN KEY(previous_release_id) REFERENCES global_catalog_releases(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
