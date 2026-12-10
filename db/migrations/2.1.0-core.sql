CREATE TABLE IF NOT EXISTS order_returns (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL,
 order_id BIGINT UNSIGNED NOT NULL,
 item_id BIGINT UNSIGNED NOT NULL,
 quantity INT UNSIGNED NOT NULL,
 refund_amount DECIMAL(14,2) NOT NULL,
 vat_adjustment DECIMAL(14,2) NOT NULL,
 recovered_cost DECIMAL(14,2) NOT NULL,
 restocked TINYINT NOT NULL,
 reference VARCHAR(190) NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE(tenant_id,reference),
 FOREIGN KEY(tenant_id,order_id) REFERENCES orders(tenant_id,id),
 FOREIGN KEY(item_id) REFERENCES order_items(id),
 INDEX(tenant_id,order_id,item_id)
) ENGINE=InnoDB;
