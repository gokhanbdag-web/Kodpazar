CREATE TABLE IF NOT EXISTS catalog_attributes (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL,
 name VARCHAR(100) NOT NULL,
 variation TINYINT NOT NULL DEFAULT 0,
 UNIQUE(tenant_id,id), UNIQUE(tenant_id,name),
 FOREIGN KEY(tenant_id) REFERENCES tenants(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS catalog_attribute_values (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL,
 attribute_id BIGINT UNSIGNED NOT NULL,
 name VARCHAR(120) NOT NULL,
 UNIQUE(tenant_id,id), UNIQUE(tenant_id,attribute_id,id), UNIQUE(tenant_id,attribute_id,name),
 FOREIGN KEY(tenant_id,attribute_id) REFERENCES catalog_attributes(tenant_id,id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS category_attributes (
 tenant_id BIGINT UNSIGNED NOT NULL,
 category_id BIGINT UNSIGNED NOT NULL,
 attribute_id BIGINT UNSIGNED NOT NULL,
 required TINYINT NOT NULL DEFAULT 0,
 PRIMARY KEY(tenant_id,category_id,attribute_id),
 FOREIGN KEY(tenant_id,category_id) REFERENCES categories(tenant_id,id) ON DELETE CASCADE,
 FOREIGN KEY(tenant_id,attribute_id) REFERENCES catalog_attributes(tenant_id,id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS product_attribute_values (
 tenant_id BIGINT UNSIGNED NOT NULL,
 product_id BIGINT UNSIGNED NOT NULL,
 attribute_id BIGINT UNSIGNED NOT NULL,
 value_id BIGINT UNSIGNED NOT NULL,
 PRIMARY KEY(tenant_id,product_id,attribute_id),
 FOREIGN KEY(tenant_id,product_id) REFERENCES products(tenant_id,id) ON DELETE CASCADE,
 FOREIGN KEY(tenant_id,attribute_id,value_id) REFERENCES catalog_attribute_values(tenant_id,attribute_id,id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS variant_attribute_values (
 tenant_id BIGINT UNSIGNED NOT NULL,
 variant_id BIGINT UNSIGNED NOT NULL,
 attribute_id BIGINT UNSIGNED NOT NULL,
 value_id BIGINT UNSIGNED NOT NULL,
 PRIMARY KEY(tenant_id,variant_id,attribute_id),
 FOREIGN KEY(tenant_id,variant_id) REFERENCES variants(tenant_id,id) ON DELETE CASCADE,
 FOREIGN KEY(tenant_id,attribute_id,value_id) REFERENCES catalog_attribute_values(tenant_id,attribute_id,id)
) ENGINE=InnoDB;
