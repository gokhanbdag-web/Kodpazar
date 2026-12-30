CREATE TABLE IF NOT EXISTS hub_order_reservations (
 id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
 target_app_id BIGINT UNSIGNED NOT NULL,
 target_order_ref CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 projection_ref CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 projection_revision INT UNSIGNED NOT NULL,
 source_connection_id BIGINT UNSIGNED NOT NULL,
 quantity INT UNSIGNED NOT NULL,
 order_revision INT UNSIGNED NOT NULL,
 state ENUM('requested','reserved','consumed','cancelled','returned','rejected') NOT NULL,
 pending_action ENUM('reserve','consume','cancel','return') NULL,
 UNIQUE(target_app_id,target_order_ref),
 KEY(projection_ref,projection_revision,state),
 FOREIGN KEY(target_app_id) REFERENCES hub_projection_targets(target_app_id),
 FOREIGN KEY(projection_ref,projection_revision) REFERENCES hub_projection_versions(projection_ref,revision),
 FOREIGN KEY(source_connection_id) REFERENCES hub_stock_authorities(connection_id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS hub_order_events (
 order_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 revision INT UNSIGNED NOT NULL,
 action ENUM('reserve','consume','cancel','return') NOT NULL,
 request_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 prior_state ENUM('requested','reserved','consumed','cancelled','returned','rejected') NOT NULL,
 source_connection_id BIGINT UNSIGNED NOT NULL,
 receipt_ref CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
 accepted TINYINT NULL,
 result_state ENUM('requested','reserved','consumed','cancelled','returned','rejected') NULL,
 created_at DATETIME NOT NULL,
 confirmed_at DATETIME NULL,
 PRIMARY KEY(order_id,revision),
 UNIQUE(source_connection_id,receipt_ref),
 FOREIGN KEY(order_id) REFERENCES hub_order_reservations(id),
 FOREIGN KEY(source_connection_id) REFERENCES hub_stock_authorities(connection_id)
) ENGINE=InnoDB;
