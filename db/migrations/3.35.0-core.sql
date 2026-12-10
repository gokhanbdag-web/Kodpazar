CREATE TABLE IF NOT EXISTS shipping_charge_revisions (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL,
 connection_id BIGINT UNSIGNED NOT NULL,
 record_kind VARCHAR(10) NOT NULL,
 record_id BIGINT UNSIGNED NOT NULL,
 action VARCHAR(10) NOT NULL,
 reason VARCHAR(30) NOT NULL,
 gross_amount DECIMAL(14,2) NOT NULL,
 invoice_reference VARCHAR(190) NOT NULL,
 billed_on DATE NOT NULL,
 recorded_by BIGINT UNSIGNED NOT NULL,
 recorded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX(tenant_id,connection_id,record_kind,record_id,id),
 FOREIGN KEY(tenant_id,connection_id,record_kind,record_id) REFERENCES shipping_charge_records(tenant_id,connection_id,record_kind,record_id)
) ENGINE=InnoDB;
