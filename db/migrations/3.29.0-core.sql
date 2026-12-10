CREATE TABLE IF NOT EXISTS return_invoice_ref_revisions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    return_id BIGINT UNSIGNED NOT NULL,
    action VARCHAR(16) NOT NULL,
    reason VARCHAR(32) NOT NULL,
    invoice_number VARCHAR(190) NOT NULL,
    original_invoice_number VARCHAR(190) NOT NULL,
    issued_on DATE NOT NULL,
    recorded_by BIGINT UNSIGNED NOT NULL,
    recorded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX(return_id,id),
    FOREIGN KEY(return_id) REFERENCES return_invoice_refs(return_id)
) ENGINE=InnoDB;
