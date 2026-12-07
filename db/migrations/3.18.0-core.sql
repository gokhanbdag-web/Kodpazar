CREATE TABLE IF NOT EXISTS customers (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL,
 customer_name VARCHAR(180) NOT NULL, customer_email VARCHAR(190) NOT NULL DEFAULT '', customer_phone VARCHAR(60) NOT NULL DEFAULT '',
 tax_number VARCHAR(32) NOT NULL DEFAULT '', tax_office VARCHAR(120) NOT NULL DEFAULT '', active TINYINT NOT NULL DEFAULT 1,
 UNIQUE(tenant_id,id), INDEX(tenant_id,customer_name), FOREIGN KEY(tenant_id) REFERENCES tenants(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS customer_addresses (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, customer_id BIGINT UNSIGNED NOT NULL,
 label VARCHAR(120) NOT NULL, billing_address VARCHAR(2000) NOT NULL, shipping_address VARCHAR(2000) NOT NULL,
 shipping_city VARCHAR(120) NOT NULL, shipping_district VARCHAR(120) NOT NULL, shipping_postcode VARCHAR(20) NOT NULL,
 shipping_country CHAR(2) NOT NULL DEFAULT 'TR', active TINYINT NOT NULL DEFAULT 1,
 UNIQUE(tenant_id,id), UNIQUE(tenant_id,customer_id,label), FOREIGN KEY(tenant_id,customer_id) REFERENCES customers(tenant_id,id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS order_customer_links (
 tenant_id BIGINT UNSIGNED NOT NULL, order_id BIGINT UNSIGNED NOT NULL, address_id BIGINT UNSIGNED NOT NULL,
 PRIMARY KEY(tenant_id,order_id), FOREIGN KEY(tenant_id,order_id) REFERENCES orders(tenant_id,id),
 FOREIGN KEY(tenant_id,address_id) REFERENCES customer_addresses(tenant_id,id)
) ENGINE=InnoDB;
