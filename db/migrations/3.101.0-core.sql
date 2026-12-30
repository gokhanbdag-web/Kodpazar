CREATE TABLE IF NOT EXISTS hub_catalog_selection_profile_events (
    owner_scope BIGINT UNSIGNED NOT NULL,
    profile_key VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    revision INT UNSIGNED NOT NULL,
    event_no INT UNSIGNED NOT NULL,
    event_type ENUM('created','cancelled','restore_quarantine') NOT NULL,
    content_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY(owner_scope,profile_key,revision,event_no),
    CONSTRAINT fk_hub_catalog_profile_event_version FOREIGN KEY(owner_scope,profile_key,revision)
        REFERENCES hub_catalog_selection_profiles(owner_scope,profile_key,revision)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO hub_catalog_selection_profile_events(owner_scope,profile_key,revision,event_no,event_type,content_sha256,created_at)
SELECT p.owner_scope,p.profile_key,p.revision,1,'created',SHA2(p.category_ids_json,256),p.created_at
FROM hub_catalog_selection_profiles p;
