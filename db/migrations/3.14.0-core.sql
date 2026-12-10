CREATE TABLE IF NOT EXISTS order_line_adjustments (
 item_id BIGINT UNSIGNED PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, order_id BIGINT UNSIGNED NOT NULL,
 discount DECIMAL(14,2) NOT NULL, commission DECIMAL(14,2) NOT NULL, shipping_cost DECIMAL(14,2) NOT NULL, other_cost DECIMAL(14,2) NOT NULL,
 INDEX(tenant_id,order_id), FOREIGN KEY(item_id) REFERENCES order_items(id),
 FOREIGN KEY(tenant_id,order_id) REFERENCES orders(tenant_id,id)
) ENGINE=InnoDB;
