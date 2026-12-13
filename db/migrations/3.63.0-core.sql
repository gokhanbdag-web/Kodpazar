CREATE TABLE IF NOT EXISTS module_action_artifacts (
 job_id BIGINT UNSIGNED NOT NULL,
 name VARCHAR(40) NOT NULL,
 mime VARCHAR(40) NOT NULL,
 checksum CHAR(64) NOT NULL,
 encrypted_content MEDIUMTEXT NOT NULL,
 expires_at DATETIME NOT NULL,
 PRIMARY KEY(job_id,name),
 INDEX(expires_at),
 FOREIGN KEY(job_id) REFERENCES jobs(id) ON DELETE CASCADE
) ENGINE=InnoDB;
