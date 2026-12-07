CREATE TABLE IF NOT EXISTS listing_content (
 tenant_id BIGINT UNSIGNED NOT NULL, product_id BIGINT UNSIGNED NOT NULL, connection_id BIGINT UNSIGNED NOT NULL,
 title VARCHAR(240) NOT NULL DEFAULT '', description TEXT NOT NULL,
 PRIMARY KEY(tenant_id,product_id,connection_id),
 FOREIGN KEY(tenant_id,product_id) REFERENCES products(tenant_id,id), FOREIGN KEY(tenant_id,connection_id) REFERENCES connections(tenant_id,id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS listing_variant_prices (
 tenant_id BIGINT UNSIGNED NOT NULL, variant_id BIGINT UNSIGNED NOT NULL, connection_id BIGINT UNSIGNED NOT NULL,
 price DECIMAL(14,2) NOT NULL, PRIMARY KEY(tenant_id,variant_id,connection_id),
 FOREIGN KEY(tenant_id,variant_id) REFERENCES variants(tenant_id,id), FOREIGN KEY(tenant_id,connection_id) REFERENCES connections(tenant_id,id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS return_shipments (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, connection_id BIGINT UNSIGNED NOT NULL,
 return_request_id BIGINT UNSIGNED NOT NULL, order_id BIGINT UNSIGNED NOT NULL, warehouse_id BIGINT UNSIGNED NOT NULL,
 status VARCHAR(30) NOT NULL DEFAULT 'queued', external_id VARCHAR(190) NULL, tracking_number VARCHAR(190) NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE(tenant_id,return_request_id), FOREIGN KEY(tenant_id,connection_id) REFERENCES connections(tenant_id,id),
 FOREIGN KEY(tenant_id,return_request_id) REFERENCES return_requests(tenant_id,id),
 FOREIGN KEY(tenant_id,order_id) REFERENCES orders(tenant_id,id), FOREIGN KEY(tenant_id,warehouse_id) REFERENCES warehouses(tenant_id,id)
) ENGINE=InnoDB;
