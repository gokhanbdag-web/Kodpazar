CREATE TABLE IF NOT EXISTS product_images (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id BIGINT UNSIGNED NOT NULL,
    product_id BIGINT UNSIGNED NOT NULL,
    variant_id BIGINT UNSIGNED NULL,
    storage_key CHAR(64) NOT NULL UNIQUE,
    mime VARCHAR(30) NOT NULL,
    bytes INT UNSIGNED NOT NULL,
    position INT UNSIGNED NOT NULL DEFAULT 0,
    UNIQUE(tenant_id,id),
    INDEX(tenant_id,product_id,position),
    FOREIGN KEY(tenant_id,product_id) REFERENCES products(tenant_id,id),
    FOREIGN KEY(tenant_id,variant_id) REFERENCES variants(tenant_id,id)
) ENGINE=InnoDB;
