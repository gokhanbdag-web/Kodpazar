CREATE TABLE IF NOT EXISTS order_reservation_deadlines (
 tenant_id BIGINT UNSIGNED NOT NULL,
 order_id BIGINT UNSIGNED NOT NULL,
 expires_at DATETIME NOT NULL,
 PRIMARY KEY(tenant_id,order_id),
 INDEX(expires_at),
 FOREIGN KEY(tenant_id,order_id) REFERENCES orders(tenant_id,id)
) ENGINE=InnoDB;
