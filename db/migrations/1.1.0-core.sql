CREATE TABLE IF NOT EXISTS tenant_roles (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(180) NOT NULL,
    UNIQUE(tenant_id,name),
    UNIQUE(tenant_id,id),
    FOREIGN KEY(tenant_id) REFERENCES tenants(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS role_permissions (
    tenant_id BIGINT UNSIGNED NOT NULL,
    role_id BIGINT UNSIGNED NOT NULL,
    permission VARCHAR(80) NOT NULL,
    PRIMARY KEY(tenant_id,role_id,permission),
    FOREIGN KEY(tenant_id,role_id) REFERENCES tenant_roles(tenant_id,id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS staff_roles (
    tenant_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    role_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY(tenant_id,user_id),
    FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY(tenant_id,role_id) REFERENCES tenant_roles(tenant_id,id) ON DELETE CASCADE
) ENGINE=InnoDB;
