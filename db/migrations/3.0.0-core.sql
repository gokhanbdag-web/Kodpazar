CREATE TABLE IF NOT EXISTS category_parents (
 tenant_id BIGINT UNSIGNED NOT NULL,
 category_id BIGINT UNSIGNED NOT NULL,
 parent_id BIGINT UNSIGNED NOT NULL,
 PRIMARY KEY(tenant_id,category_id),
 INDEX(tenant_id,parent_id),
 FOREIGN KEY(tenant_id,category_id) REFERENCES categories(tenant_id,id) ON DELETE CASCADE,
 FOREIGN KEY(tenant_id,parent_id) REFERENCES categories(tenant_id,id)
) ENGINE=InnoDB;
