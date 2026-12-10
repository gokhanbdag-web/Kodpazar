CREATE TABLE IF NOT EXISTS personnel_password_resets (
 user_id BIGINT UNSIGNED PRIMARY KEY,
 token_hash CHAR(64) NOT NULL,
 credential_stamp CHAR(64) NOT NULL,
 expires_at DATETIME NOT NULL,
 FOREIGN KEY(user_id) REFERENCES personnel_users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;
START TRANSACTION;
DELETE r FROM password_resets r JOIN personnel_users p ON p.user_id=r.user_id;
COMMIT;
