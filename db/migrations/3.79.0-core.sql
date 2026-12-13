CREATE TABLE IF NOT EXISTS global_catalog_policy (
 id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
 legacy_locked TINYINT(1) NOT NULL DEFAULT 0,
 locked_at DATETIME NULL
) ENGINE=InnoDB;
INSERT IGNORE INTO global_catalog_policy(id,legacy_locked) VALUES(1,0);
