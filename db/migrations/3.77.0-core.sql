CREATE TABLE IF NOT EXISTS global_catalog_product_categories (
 tenant_id BIGINT UNSIGNED NOT NULL,
 product_id BIGINT UNSIGNED NOT NULL,
 category_id BIGINT UNSIGNED NOT NULL,
 assigned_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(tenant_id,product_id),
 UNIQUE(tenant_id,product_id,category_id),
 INDEX(category_id),
 FOREIGN KEY(tenant_id,product_id) REFERENCES products(tenant_id,id) ON DELETE CASCADE,
 FOREIGN KEY(category_id) REFERENCES global_catalog_categories(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS global_catalog_product_values (
 tenant_id BIGINT UNSIGNED NOT NULL,
 product_id BIGINT UNSIGNED NOT NULL,
 category_id BIGINT UNSIGNED NOT NULL,
 attribute_id BIGINT UNSIGNED NOT NULL,
 value_id BIGINT UNSIGNED NULL,
 text_value VARCHAR(1000) NULL,
 PRIMARY KEY(tenant_id,product_id,attribute_id),
 FOREIGN KEY(tenant_id,product_id,category_id) REFERENCES global_catalog_product_categories(tenant_id,product_id,category_id) ON DELETE CASCADE,
 FOREIGN KEY(category_id,attribute_id) REFERENCES global_catalog_category_attributes(category_id,attribute_id),
 FOREIGN KEY(attribute_id,value_id) REFERENCES global_catalog_values(attribute_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
