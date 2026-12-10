CREATE TABLE IF NOT EXISTS return_shipment_coverage (
 return_id BIGINT UNSIGNED PRIMARY KEY,
 delivered_quantity INT UNSIGNED NOT NULL,
 FOREIGN KEY(return_id) REFERENCES order_returns(id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS order_creation_requests (
 order_id BIGINT UNSIGNED PRIMARY KEY,
 request_hash CHAR(64) NOT NULL,
 FOREIGN KEY(order_id) REFERENCES orders(id) ON DELETE CASCADE
) ENGINE=InnoDB;
