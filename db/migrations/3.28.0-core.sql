CREATE TABLE IF NOT EXISTS return_invoice_refs (
    return_id BIGINT UNSIGNED PRIMARY KEY,
    invoice_number VARCHAR(190) NOT NULL,
    original_invoice_number VARCHAR(190) NOT NULL,
    issued_on DATE NOT NULL,
    recorded_by BIGINT UNSIGNED NOT NULL,
    recorded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY(return_id) REFERENCES order_returns(id)
) ENGINE=InnoDB;
