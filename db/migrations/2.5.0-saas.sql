CREATE TABLE IF NOT EXISTS registration_verifications (
 request_id BIGINT UNSIGNED PRIMARY KEY,
 token_hash CHAR(64) NOT NULL,
 expires_at DATETIME NOT NULL,
 verified_at DATETIME NULL,
 FOREIGN KEY(request_id) REFERENCES registration_requests(id) ON DELETE CASCADE
) ENGINE=InnoDB;
