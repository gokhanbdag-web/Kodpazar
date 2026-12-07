CREATE TABLE IF NOT EXISTS partial_shipments (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL,
 connection_id BIGINT UNSIGNED NOT NULL, order_id BIGINT UNSIGNED NOT NULL,
 desi DECIMAL(12,2) NOT NULL DEFAULT 0, weight DECIMAL(12,3) NOT NULL DEFAULT 0,
 status VARCHAR(30) NOT NULL DEFAULT 'queued', external_id VARCHAR(190) NULL, tracking_number VARCHAR(190) NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX(tenant_id,order_id), UNIQUE(tenant_id,id),
 FOREIGN KEY(tenant_id,connection_id) REFERENCES connections(tenant_id,id),
 FOREIGN KEY(tenant_id,order_id) REFERENCES orders(tenant_id,id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS partial_shipment_items (
 tenant_id BIGINT UNSIGNED NOT NULL, shipment_id BIGINT UNSIGNED NOT NULL,
 item_id BIGINT UNSIGNED NOT NULL, quantity INT UNSIGNED NOT NULL,
 PRIMARY KEY(tenant_id,shipment_id,item_id), INDEX(tenant_id,item_id),
 FOREIGN KEY(tenant_id,shipment_id) REFERENCES partial_shipments(tenant_id,id), FOREIGN KEY(item_id) REFERENCES order_items(id)
) ENGINE=InnoDB;
