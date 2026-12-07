CREATE TABLE IF NOT EXISTS audit_api_actors (
    audit_id BIGINT UNSIGNED PRIMARY KEY,
    token_id BIGINT UNSIGNED NOT NULL,
    FOREIGN KEY(audit_id) REFERENCES audit_log(id) ON DELETE CASCADE,
    INDEX(token_id)
) ENGINE=InnoDB;
