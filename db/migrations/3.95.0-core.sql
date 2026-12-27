CREATE TABLE IF NOT EXISTS hub_catalog_receipts (
    target_app_id BIGINT UNSIGNED NOT NULL,
    snapshot_token CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    key_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    target_app_revision BIGINT UNSIGNED NOT NULL,
    selected_count INT UNSIGNED NOT NULL,
    node_count INT UNSIGNED NOT NULL,
    attribute_count INT UNSIGNED NOT NULL,
    value_count INT UNSIGNED NOT NULL,
    acknowledged_at DATETIME NOT NULL,
    active TINYINT NOT NULL DEFAULT 1,
    PRIMARY KEY(target_app_id,snapshot_token),
    FOREIGN KEY(target_app_id) REFERENCES hub_projection_targets(target_app_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
