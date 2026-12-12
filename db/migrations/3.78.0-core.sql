CREATE TABLE IF NOT EXISTS global_catalog_variant_values (
 tenant_id BIGINT UNSIGNED NOT NULL,
 product_id BIGINT UNSIGNED NOT NULL,
 variant_id BIGINT UNSIGNED NOT NULL,
 category_id BIGINT UNSIGNED NOT NULL,
 attribute_id BIGINT UNSIGNED NOT NULL,
 value_id BIGINT UNSIGNED NOT NULL,
 PRIMARY KEY(tenant_id,variant_id,attribute_id),
 INDEX(tenant_id,product_id,category_id),
 FOREIGN KEY(tenant_id,variant_id) REFERENCES variants(tenant_id,id) ON DELETE CASCADE,
 FOREIGN KEY(tenant_id,product_id,category_id) REFERENCES global_catalog_product_categories(tenant_id,product_id,category_id) ON DELETE CASCADE,
 FOREIGN KEY(category_id,attribute_id) REFERENCES global_catalog_category_attributes(category_id,attribute_id),
 FOREIGN KEY(attribute_id,value_id) REFERENCES global_catalog_values(attribute_id,id)
) ENGINE=InnoDB;
