CREATE TABLE IF NOT EXISTS provider_cancellation_shipment_holds (
 tenant_id BIGINT UNSIGNED NOT NULL,
 connection_id BIGINT UNSIGNED NOT NULL,
 external_id VARCHAR(190) NOT NULL,
 claim_id VARCHAR(190) NOT NULL,
 claim_hash CHAR(64) NOT NULL,
 shipment_kind VARCHAR(12) NOT NULL,
 shipment_id BIGINT UNSIGNED NOT NULL,
 item_id BIGINT UNSIGNED NOT NULL,
 carrier_connection_id BIGINT UNSIGNED NOT NULL,
 carrier_reference VARCHAR(190) NOT NULL,
 job_id BIGINT UNSIGNED NOT NULL,
 confirmed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(tenant_id,connection_id,external_id,claim_id),
 UNIQUE(tenant_id,shipment_kind,shipment_id,item_id),
 FOREIGN KEY(tenant_id,connection_id) REFERENCES connections(tenant_id,id),
 FOREIGN KEY(tenant_id,carrier_connection_id) REFERENCES connections(tenant_id,id),
 FOREIGN KEY(item_id) REFERENCES order_items(id)
) ENGINE=InnoDB;
