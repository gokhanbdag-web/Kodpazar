CREATE TABLE IF NOT EXISTS hub_catalog_selection_profiles (
    owner_scope BIGINT UNSIGNED NOT NULL,
    profile_key VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    revision INT UNSIGNED NOT NULL,
    name VARCHAR(180) NOT NULL,
    category_ids_json MEDIUMTEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY(owner_scope,profile_key,revision)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
