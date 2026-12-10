CREATE TABLE IF NOT EXISTS product_specs (
 tenant_id BIGINT UNSIGNED NOT NULL, product_id BIGINT UNSIGNED NOT NULL,
 vat_rate DECIMAL(5,2) NOT NULL DEFAULT 0, weight DECIMAL(10,3) NOT NULL DEFAULT 0,
 length_cm DECIMAL(10,2) NOT NULL DEFAULT 0, width_cm DECIMAL(10,2) NOT NULL DEFAULT 0,
 height_cm DECIMAL(10,2) NOT NULL DEFAULT 0, desi DECIMAL(10,2) NOT NULL DEFAULT 0,
 PRIMARY KEY(tenant_id,product_id), FOREIGN KEY(tenant_id,product_id) REFERENCES products(tenant_id,id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS variant_costs (
 tenant_id BIGINT UNSIGNED NOT NULL, variant_id BIGINT UNSIGNED NOT NULL, cost DECIMAL(14,2) NOT NULL,
 PRIMARY KEY(tenant_id,variant_id), FOREIGN KEY(tenant_id,variant_id) REFERENCES variants(tenant_id,id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS warehouse_profiles (
 tenant_id BIGINT UNSIGNED NOT NULL, warehouse_id BIGINT UNSIGNED NOT NULL,
 address VARCHAR(1000) NOT NULL DEFAULT '', city VARCHAR(120) NOT NULL DEFAULT '',
 district VARCHAR(120) NOT NULL DEFAULT '', postcode VARCHAR(20) NOT NULL DEFAULT '',
 phone VARCHAR(60) NOT NULL DEFAULT '', priority INT UNSIGNED NOT NULL DEFAULT 100,
 PRIMARY KEY(tenant_id,warehouse_id), FOREIGN KEY(tenant_id,warehouse_id) REFERENCES warehouses(tenant_id,id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS inventory_policies (
 tenant_id BIGINT UNSIGNED NOT NULL, variant_id BIGINT UNSIGNED NOT NULL, warehouse_id BIGINT UNSIGNED NOT NULL,
 minimum_stock INT UNSIGNED NOT NULL DEFAULT 0, safety_stock INT UNSIGNED NOT NULL DEFAULT 0,
 PRIMARY KEY(tenant_id,variant_id,warehouse_id),
 FOREIGN KEY(tenant_id,variant_id) REFERENCES variants(tenant_id,id),
 FOREIGN KEY(tenant_id,warehouse_id) REFERENCES warehouses(tenant_id,id)
) ENGINE=InnoDB;
