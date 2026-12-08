CREATE TABLE IF NOT EXISTS staff_module_page_scopes (
 tenant_id BIGINT UNSIGNED NOT NULL,
 user_id BIGINT UNSIGNED NOT NULL,
 module_id VARCHAR(80) NOT NULL,
 scope_json JSON NOT NULL,
 PRIMARY KEY(tenant_id,user_id,module_id),
 FOREIGN KEY(tenant_id,user_id,module_id) REFERENCES staff_module_pages(tenant_id,user_id,module_id) ON DELETE CASCADE
) ENGINE=InnoDB;
