CREATE TABLE IF NOT EXISTS global_catalog_releases (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 source VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 source_version VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 locale VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 content_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 status ENUM('staged','approved','retired','rejected') NOT NULL DEFAULT 'staged',
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE(source,source_version,locale)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS global_catalog_categories (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 source VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 source_key VARCHAR(190) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 parent_id BIGINT UNSIGNED NULL,
 name VARCHAR(255) NOT NULL,
 active TINYINT(1) NOT NULL DEFAULT 0,
 selectable TINYINT(1) NOT NULL DEFAULT 0,
 release_id BIGINT UNSIGNED NOT NULL,
 UNIQUE(source,source_key),
 INDEX(parent_id,active,selectable),
 FOREIGN KEY(parent_id) REFERENCES global_catalog_categories(id),
 FOREIGN KEY(release_id) REFERENCES global_catalog_releases(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS global_catalog_attributes (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 source VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 source_key VARCHAR(190) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 name VARCHAR(255) NOT NULL,
 data_type VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 active TINYINT(1) NOT NULL DEFAULT 0,
 release_id BIGINT UNSIGNED NOT NULL,
 UNIQUE(source,source_key),
 FOREIGN KEY(release_id) REFERENCES global_catalog_releases(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS global_catalog_values (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 attribute_id BIGINT UNSIGNED NOT NULL,
 source_key VARCHAR(190) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 name VARCHAR(255) NOT NULL,
 active TINYINT(1) NOT NULL DEFAULT 0,
 release_id BIGINT UNSIGNED NOT NULL,
 UNIQUE(attribute_id,source_key),
 UNIQUE(attribute_id,id),
 FOREIGN KEY(attribute_id) REFERENCES global_catalog_attributes(id),
 FOREIGN KEY(release_id) REFERENCES global_catalog_releases(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS global_catalog_category_attributes (
 category_id BIGINT UNSIGNED NOT NULL,
 attribute_id BIGINT UNSIGNED NOT NULL,
 required TINYINT(1) NOT NULL DEFAULT 0,
 variation TINYINT(1) NOT NULL DEFAULT 0,
 active TINYINT(1) NOT NULL DEFAULT 0,
 PRIMARY KEY(category_id,attribute_id),
 FOREIGN KEY(category_id) REFERENCES global_catalog_categories(id),
 FOREIGN KEY(attribute_id) REFERENCES global_catalog_attributes(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS global_catalog_provider_categories (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 provider VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 category_id BIGINT UNSIGNED NOT NULL,
 external_id VARCHAR(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
 schema_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
 schema_json JSON NULL,
 status ENUM('candidate','verified','stale','rejected') NOT NULL DEFAULT 'candidate',
 provenance VARCHAR(500) NOT NULL,
 verified_at DATETIME NULL,
 UNIQUE(provider,category_id,external_id),
 UNIQUE(id,category_id),
 FOREIGN KEY(category_id) REFERENCES global_catalog_categories(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS global_catalog_provider_attributes (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 mapping_id BIGINT UNSIGNED NOT NULL,
 category_id BIGINT UNSIGNED NOT NULL,
 attribute_id BIGINT UNSIGNED NOT NULL,
 external_id VARCHAR(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
 status ENUM('candidate','verified','stale','rejected') NOT NULL DEFAULT 'candidate',
 UNIQUE(mapping_id,attribute_id,external_id),
 UNIQUE(id,attribute_id),
 FOREIGN KEY(mapping_id,category_id) REFERENCES global_catalog_provider_categories(id,category_id),
 FOREIGN KEY(category_id,attribute_id) REFERENCES global_catalog_category_attributes(category_id,attribute_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS global_catalog_provider_values (
 mapping_id BIGINT UNSIGNED NOT NULL,
 attribute_id BIGINT UNSIGNED NOT NULL,
 value_id BIGINT UNSIGNED NOT NULL,
 external_id VARCHAR(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
 status ENUM('candidate','verified','stale','rejected') NOT NULL DEFAULT 'candidate',
 PRIMARY KEY(mapping_id,value_id,external_id),
 FOREIGN KEY(mapping_id,attribute_id) REFERENCES global_catalog_provider_attributes(id,attribute_id),
 FOREIGN KEY(attribute_id,value_id) REFERENCES global_catalog_values(attribute_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
