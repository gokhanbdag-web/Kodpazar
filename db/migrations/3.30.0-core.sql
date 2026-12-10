CREATE TABLE IF NOT EXISTS staff_module_pages (
 tenant_id BIGINT UNSIGNED NOT NULL,
 user_id BIGINT UNSIGNED NOT NULL,
 module_id VARCHAR(80) NOT NULL,
 can_execute TINYINT NOT NULL DEFAULT 0,
 PRIMARY KEY(tenant_id,user_id,module_id),
 FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
 FOREIGN KEY(tenant_id) REFERENCES tenants(id)
) ENGINE=InnoDB;
