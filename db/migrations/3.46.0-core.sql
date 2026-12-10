CREATE TABLE IF NOT EXISTS incoming_documents (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL,
 connection_id BIGINT UNSIGNED NOT NULL,
 external_id VARCHAR(190) NOT NULL,
 kind VARCHAR(24) NOT NULL,
 document_number VARCHAR(190) NOT NULL,
 issued_on DATE NOT NULL,
 gross_amount DECIMAL(14,2) UNSIGNED NOT NULL,
 fingerprint CHAR(64) NOT NULL,
 ubl MEDIUMBLOB NOT NULL,
 pdf MEDIUMBLOB NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY(tenant_id,connection_id,external_id),
 FOREIGN KEY(tenant_id,connection_id) REFERENCES connections(tenant_id,id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS document_exchanges (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL,
 connection_id BIGINT UNSIGNED NOT NULL,
 operation VARCHAR(40) NOT NULL,
 target_id BIGINT UNSIGNED NOT NULL,
 reason VARCHAR(500) NOT NULL DEFAULT '',
 job_id BIGINT UNSIGNED NULL,
 state VARCHAR(20) NOT NULL DEFAULT 'queued',
 provider_reference VARCHAR(190) NULL,
 ubl MEDIUMBLOB NULL,
 pdf MEDIUMBLOB NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY(tenant_id,connection_id,operation,target_id),
 FOREIGN KEY(tenant_id,connection_id) REFERENCES connections(tenant_id,id),
 FOREIGN KEY(job_id) REFERENCES jobs(id)
) ENGINE=InnoDB;
