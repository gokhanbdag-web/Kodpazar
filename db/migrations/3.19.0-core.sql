CREATE TABLE IF NOT EXISTS invoice_lookup_rules (
 rule_id BIGINT UNSIGNED PRIMARY KEY, FOREIGN KEY(rule_id) REFERENCES fulfillment_rules(id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS taxpayer_checks (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL,
 task_id BIGINT UNSIGNED NOT NULL, job_id BIGINT UNSIGNED NOT NULL UNIQUE,
 connection_id BIGINT UNSIGNED NOT NULL, automatic TINYINT NOT NULL DEFAULT 0,
 status VARCHAR(24) NOT NULL DEFAULT 'queued', provider_reference VARCHAR(190) NULL,
 checked_at DATETIME NULL, INDEX(tenant_id,task_id,id),
 FOREIGN KEY(task_id) REFERENCES fulfillment_tasks(id), FOREIGN KEY(job_id) REFERENCES jobs(id),
 FOREIGN KEY(tenant_id,connection_id) REFERENCES connections(tenant_id,id)
) ENGINE=InnoDB;
