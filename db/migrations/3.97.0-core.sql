CREATE TABLE IF NOT EXISTS hub_target_recovery_state (
 target_app_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
 barrier_revision BIGINT UNSIGNED NOT NULL,
 state ENUM('prepared','recovered','quarantined') NOT NULL,
 recovered_revision BIGINT UNSIGNED NULL,
 recovered_at DATETIME NULL,
 FOREIGN KEY(target_app_id) REFERENCES hub_projection_targets(target_app_id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS hub_target_tariff_floors (
 target_app_id BIGINT UNSIGNED NOT NULL,
 category_id BIGINT UNSIGNED NOT NULL,
 minimum_revision INT UNSIGNED NOT NULL,
 PRIMARY KEY(target_app_id,category_id),
 FOREIGN KEY(target_app_id,category_id) REFERENCES hub_projection_categories(target_app_id,category_id)
) ENGINE=InnoDB;
