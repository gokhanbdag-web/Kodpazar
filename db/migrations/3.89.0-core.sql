CREATE TABLE IF NOT EXISTS hub_service_keys (
 app_id BIGINT UNSIGNED NOT NULL,
 key_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 public_key BINARY(32) NOT NULL,
 active TINYINT NOT NULL DEFAULT 1,
 expires_at DATETIME NOT NULL,
 PRIMARY KEY(app_id,key_id), UNIQUE(public_key),
 FOREIGN KEY(app_id) REFERENCES hub_applications(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS hub_assertion_replay (
 app_id BIGINT UNSIGNED NOT NULL,
 nonce_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 expires_at DATETIME NOT NULL,
 PRIMARY KEY(app_id,nonce_hash), KEY(expires_at),
 FOREIGN KEY(app_id) REFERENCES hub_applications(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS hub_delegations (
 id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 app_id BIGINT UNSIGNED NOT NULL,
 binding_id BIGINT UNSIGNED NOT NULL,
 tenant_id BIGINT UNSIGNED NOT NULL,
 sector_id BIGINT UNSIGNED NOT NULL,
 connection_id BIGINT UNSIGNED NOT NULL,
 owner_id BIGINT UNSIGNED NULL,
 owner_session_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
 owner_stamp CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
 subject_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 scope_name ENUM('credential.write','credential.refresh','credential.revoke','connection.read','connection.authenticate') NOT NULL,
 app_revision BIGINT UNSIGNED NOT NULL,
 binding_revision BIGINT UNSIGNED NOT NULL,
 expires_at DATETIME NOT NULL,
 revoked TINYINT NOT NULL DEFAULT 0,
 FOREIGN KEY(app_id,binding_id) REFERENCES hub_tenant_bindings(app_id,id),
 FOREIGN KEY(binding_id,tenant_id) REFERENCES hub_tenant_bindings(id,tenant_id),
 FOREIGN KEY(binding_id,connection_id,sector_id) REFERENCES hub_connection_bindings(binding_id,connection_id,sector_id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS hub_vault_credentials (
 connection_id BIGINT UNSIGNED PRIMARY KEY,
 binding_id BIGINT UNSIGNED NOT NULL,
 tenant_id BIGINT UNSIGNED NOT NULL,
 sector_id BIGINT UNSIGNED NOT NULL,
 credential_kind ENUM('api_key','oauth') NOT NULL,
 key_version VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 ciphertext MEDIUMBLOB NOT NULL,
 active TINYINT NOT NULL DEFAULT 1,
 revision BIGINT UNSIGNED NOT NULL DEFAULT 1,
 FOREIGN KEY(binding_id,tenant_id) REFERENCES hub_tenant_bindings(id,tenant_id),
 FOREIGN KEY(binding_id,connection_id,sector_id) REFERENCES hub_connection_bindings(binding_id,connection_id,sector_id)
) ENGINE=InnoDB;
