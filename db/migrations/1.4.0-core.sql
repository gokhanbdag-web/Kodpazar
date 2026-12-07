CREATE TABLE IF NOT EXISTS module_versions (
    module_id VARCHAR(80) NOT NULL,
    version VARCHAR(30) NOT NULL,
    manifest JSON NOT NULL,
    installed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY(module_id,version),
    FOREIGN KEY(module_id) REFERENCES modules(id)
) ENGINE=InnoDB;
