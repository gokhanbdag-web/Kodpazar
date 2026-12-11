CREATE TABLE IF NOT EXISTS provider_cancellation_batch_items (
 tenant_id BIGINT UNSIGNED NOT NULL,
 connection_id BIGINT UNSIGNED NOT NULL,
 external_id VARCHAR(190) NOT NULL,
 claim_id VARCHAR(190) NOT NULL,
 item_id BIGINT UNSIGNED NOT NULL,
 return_id BIGINT UNSIGNED NOT NULL,
 quantity INT UNSIGNED NOT NULL,
 refund_amount DECIMAL(14,2) NOT NULL,
 PRIMARY KEY(tenant_id,connection_id,external_id,claim_id,item_id),
 UNIQUE(return_id),
 FOREIGN KEY(tenant_id,connection_id,external_id,claim_id) REFERENCES provider_cancellation_resolutions(tenant_id,connection_id,external_id,claim_id),
 FOREIGN KEY(item_id) REFERENCES order_items(id),
 FOREIGN KEY(return_id) REFERENCES order_returns(id)
) ENGINE=InnoDB;
