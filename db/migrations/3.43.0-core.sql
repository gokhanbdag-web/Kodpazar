CREATE TABLE IF NOT EXISTS module_actor_revisions (
 user_id BIGINT UNSIGNED PRIMARY KEY,
 revision BIGINT UNSIGNED NOT NULL,
 FOREIGN KEY(user_id) REFERENCES account_identities(id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS module_job_grants (
 job_id BIGINT UNSIGNED PRIMARY KEY,
 actor_revision BIGINT UNSIGNED NOT NULL,
 FOREIGN KEY(job_id) REFERENCES module_job_authorizations(job_id) ON DELETE CASCADE
) ENGINE=InnoDB;
