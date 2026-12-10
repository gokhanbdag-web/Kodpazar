CREATE TABLE IF NOT EXISTS platform_admins (
 user_id BIGINT UNSIGNED PRIMARY KEY,
 password_hash VARCHAR(255) NOT NULL,
 FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS admin_sessions (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id BIGINT UNSIGNED NOT NULL,
 token_hash CHAR(64) NOT NULL UNIQUE,
 credential_stamp CHAR(64) NOT NULL,
 device VARCHAR(200) NOT NULL DEFAULT '',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 last_seen DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 revoked_at DATETIME NULL,
 INDEX(user_id,last_seen),
 FOREIGN KEY(user_id) REFERENCES platform_admins(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS admin_mfa (
 user_id BIGINT UNSIGNED PRIMARY KEY, secret TEXT NOT NULL, last_counter BIGINT NOT NULL,
 enabled_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(user_id) REFERENCES platform_admins(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS admin_recovery_codes (
 user_id BIGINT UNSIGNED NOT NULL, code_hash CHAR(64) NOT NULL,
 PRIMARY KEY(user_id,code_hash), FOREIGN KEY(user_id) REFERENCES platform_admins(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS personnel_users (
 user_id BIGINT UNSIGNED PRIMARY KEY,
 password_hash VARCHAR(255) NOT NULL,
 FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS personnel_sessions (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id BIGINT UNSIGNED NOT NULL,
 token_hash CHAR(64) NOT NULL UNIQUE,
 credential_stamp CHAR(64) NOT NULL,
 device VARCHAR(200) NOT NULL DEFAULT '',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 last_seen DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 revoked_at DATETIME NULL,
 INDEX(user_id,last_seen),
 FOREIGN KEY(user_id) REFERENCES personnel_users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS personnel_mfa (
 user_id BIGINT UNSIGNED PRIMARY KEY, secret TEXT NOT NULL, last_counter BIGINT NOT NULL,
 enabled_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(user_id) REFERENCES personnel_users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS personnel_recovery_codes (
 user_id BIGINT UNSIGNED NOT NULL, code_hash CHAR(64) NOT NULL,
 PRIMARY KEY(user_id,code_hash), FOREIGN KEY(user_id) REFERENCES personnel_users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;
START TRANSACTION;
INSERT IGNORE INTO platform_admins(user_id,password_hash) SELECT id,password_hash FROM users WHERE role='platform_admin' AND password_hash<>'';
INSERT IGNORE INTO admin_mfa(user_id,secret,last_counter,enabled_at) SELECT m.user_id,m.secret,m.last_counter,m.enabled_at FROM user_mfa m JOIN platform_admins a ON a.user_id=m.user_id;
INSERT IGNORE INTO admin_recovery_codes(user_id,code_hash) SELECT m.user_id,m.code_hash FROM mfa_recovery_codes m JOIN platform_admins a ON a.user_id=m.user_id;
DELETE m FROM mfa_recovery_codes m JOIN platform_admins a ON a.user_id=m.user_id;
DELETE m FROM user_mfa m JOIN platform_admins a ON a.user_id=m.user_id;
DELETE s FROM user_sessions s JOIN platform_admins a ON a.user_id=s.user_id;
DELETE p FROM password_resets p JOIN platform_admins a ON a.user_id=p.user_id;
UPDATE users u JOIN platform_admins a ON a.user_id=u.id SET u.password_hash='' WHERE u.role='platform_admin';
INSERT IGNORE INTO personnel_users(user_id,password_hash) SELECT id,password_hash FROM users WHERE role='staff' AND password_hash<>'';
INSERT IGNORE INTO personnel_mfa(user_id,secret,last_counter,enabled_at) SELECT m.user_id,m.secret,m.last_counter,m.enabled_at FROM user_mfa m JOIN personnel_users a ON a.user_id=m.user_id;
INSERT IGNORE INTO personnel_recovery_codes(user_id,code_hash) SELECT m.user_id,m.code_hash FROM mfa_recovery_codes m JOIN personnel_users a ON a.user_id=m.user_id;
DELETE m FROM mfa_recovery_codes m JOIN personnel_users a ON a.user_id=m.user_id;
DELETE m FROM user_mfa m JOIN personnel_users a ON a.user_id=m.user_id;
DELETE s FROM user_sessions s JOIN personnel_users a ON a.user_id=s.user_id;
DELETE p FROM password_resets p JOIN personnel_users a ON a.user_id=p.user_id;
UPDATE users u JOIN personnel_users a ON a.user_id=u.id SET u.password_hash='' WHERE u.role='staff';
COMMIT;
