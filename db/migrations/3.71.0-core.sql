CREATE TABLE IF NOT EXISTS provider_custody_return_links (
 tenant_id BIGINT UNSIGNED NOT NULL,
 connection_id BIGINT UNSIGNED NOT NULL,
 external_id VARCHAR(190) NOT NULL,
 claim_id VARCHAR(190) NOT NULL,
 quantity INT UNSIGNED NOT NULL,
 refund_reference VARCHAR(190) NOT NULL,
 refund_amount DECIMAL(14,2) NOT NULL,
 return_request_id BIGINT UNSIGNED NULL,
 PRIMARY KEY(tenant_id,connection_id,external_id,claim_id),
 UNIQUE(tenant_id,refund_reference),
 UNIQUE(return_request_id),
 FOREIGN KEY(tenant_id,connection_id,external_id,claim_id) REFERENCES provider_cancellation_shipment_holds(tenant_id,connection_id,external_id,claim_id),
 FOREIGN KEY(return_request_id) REFERENCES return_requests(id)
) ENGINE=InnoDB;
