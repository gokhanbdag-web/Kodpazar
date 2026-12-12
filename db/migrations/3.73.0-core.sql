CREATE TABLE IF NOT EXISTS provider_custody_packages (
 tenant_id BIGINT UNSIGNED NOT NULL,
 connection_id BIGINT UNSIGNED NOT NULL,
 external_id VARCHAR(190) NOT NULL,
 claim_id VARCHAR(190) NOT NULL,
 shipment_kind VARCHAR(12) NOT NULL,
 shipment_id BIGINT UNSIGNED NOT NULL,
 carrier_connection_id BIGINT UNSIGNED NOT NULL,
 carrier_reference VARCHAR(190) NOT NULL,
 quantity INT UNSIGNED NOT NULL,
 PRIMARY KEY(tenant_id,connection_id,external_id,claim_id,shipment_kind,shipment_id),
 INDEX(tenant_id,shipment_kind,shipment_id),
 FOREIGN KEY(tenant_id,connection_id,external_id,claim_id) REFERENCES provider_cancellation_shipment_holds(tenant_id,connection_id,external_id,claim_id),
 FOREIGN KEY(tenant_id,carrier_connection_id) REFERENCES connections(tenant_id,id)
) ENGINE=InnoDB;
