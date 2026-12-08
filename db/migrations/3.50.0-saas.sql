CREATE TABLE IF NOT EXISTS platform_dashboard_preferences (
 user_id BIGINT UNSIGNED PRIMARY KEY,
 preferences JSON NOT NULL,
 FOREIGN KEY(user_id) REFERENCES account_identities(id) ON DELETE CASCADE
) ENGINE=InnoDB;
