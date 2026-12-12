CREATE TABLE IF NOT EXISTS provider_return_package_evidence (
 tenant_id BIGINT UNSIGNED NOT NULL,
 request_id BIGINT UNSIGNED NOT NULL,
 connection_id BIGINT UNSIGNED NOT NULL,
 order_id BIGINT UNSIGNED NOT NULL,
 item_id BIGINT UNSIGNED NOT NULL,
 refund_reference VARCHAR(190) NOT NULL,
 evidence_hash CHAR(64) NOT NULL,
 PRIMARY KEY(tenant_id,request_id),
 UNIQUE(tenant_id,refund_reference),
 FOREIGN KEY(request_id) REFERENCES return_requests(id),
 FOREIGN KEY(tenant_id,connection_id) REFERENCES connections(tenant_id,id),
 FOREIGN KEY(order_id) REFERENCES orders(id),
 FOREIGN KEY(item_id) REFERENCES order_items(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS provider_return_package_allocations (
 tenant_id BIGINT UNSIGNED NOT NULL,
 request_id BIGINT UNSIGNED NOT NULL,
 shipment_kind VARCHAR(12) NOT NULL,
 shipment_id BIGINT UNSIGNED NOT NULL,
 carrier_connection_id BIGINT UNSIGNED NOT NULL,
 carrier_reference VARCHAR(190) NOT NULL,
 quantity INT UNSIGNED NOT NULL,
 PRIMARY KEY(tenant_id,request_id,shipment_kind,shipment_id),
 INDEX(tenant_id,shipment_kind,shipment_id),
 FOREIGN KEY(tenant_id,request_id) REFERENCES provider_return_package_evidence(tenant_id,request_id),
 FOREIGN KEY(tenant_id,carrier_connection_id) REFERENCES connections(tenant_id,id)
) ENGINE=InnoDB;
