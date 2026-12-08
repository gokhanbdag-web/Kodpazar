CREATE TABLE IF NOT EXISTS billing_serial (id TINYINT UNSIGNED PRIMARY KEY) ENGINE=InnoDB;
INSERT IGNORE INTO billing_serial(id) VALUES(1);
CREATE TABLE IF NOT EXISTS purchase_intents (
 id CHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 email VARCHAR(190) NOT NULL, company VARCHAR(180) NOT NULL,
 plan_id BIGINT UNSIGNED NOT NULL, months TINYINT UNSIGNED NOT NULL,
 amount DECIMAL(14,2) NOT NULL, currency CHAR(3) NOT NULL DEFAULT 'TRY',
 state VARCHAR(20) NOT NULL DEFAULT 'pending',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, expires_at DATETIME NOT NULL,
 reference VARCHAR(160) NULL UNIQUE, paid_at DATETIME NULL,
 activation_hash CHAR(64) NULL, activation_expires DATETIME NULL,
 activation_sent_at DATETIME NULL, activated_at DATETIME NULL,
 tenant_id BIGINT UNSIGNED NULL, payment_id BIGINT UNSIGNED NULL,
 FOREIGN KEY(plan_id) REFERENCES plans(id), FOREIGN KEY(tenant_id) REFERENCES tenants(id),
 FOREIGN KEY(payment_id) REFERENCES subscription_payments(id),
 INDEX(email,state), INDEX(state,expires_at)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS purchase_events (
 event_hash CHAR(64) PRIMARY KEY, body_hash CHAR(64) NOT NULL,
 intent_id CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 FOREIGN KEY(intent_id) REFERENCES purchase_intents(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS subscription_periods (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL, plan_id BIGINT UNSIGNED NOT NULL,
 payment_id BIGINT UNSIGNED NOT NULL UNIQUE,
 months TINYINT UNSIGNED NOT NULL, starts_at DATETIME NOT NULL, ends_at DATETIME NOT NULL,
 list_price DECIMAL(14,2) NOT NULL, paid_price DECIMAL(14,2) NOT NULL,
 FOREIGN KEY(tenant_id) REFERENCES tenants(id), FOREIGN KEY(plan_id) REFERENCES plans(id),
 FOREIGN KEY(payment_id) REFERENCES subscription_payments(id), INDEX(tenant_id,starts_at,ends_at)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS subscription_policies (
 tenant_id BIGINT UNSIGNED PRIMARY KEY, grace_days TINYINT UNSIGNED NOT NULL DEFAULT 7,
 cancel_at_end TINYINT NOT NULL DEFAULT 0, next_plan_id BIGINT UNSIGNED NULL,
 next_months TINYINT UNSIGNED NULL, suspended_status VARCHAR(20) NULL,
 FOREIGN KEY(tenant_id) REFERENCES tenants(id), FOREIGN KEY(next_plan_id) REFERENCES plans(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS subscription_payment_quotes (
 payment_id BIGINT UNSIGNED PRIMARY KEY, kind VARCHAR(20) NOT NULL,
 expires_at DATETIME NOT NULL, expected_plan_id BIGINT UNSIGNED NULL,
 expected_end DATETIME NULL, period_id BIGINT UNSIGNED NULL,
 period_price DECIMAL(14,2) NULL, period_paid DECIMAL(14,2) NULL,
 FOREIGN KEY(payment_id) REFERENCES subscription_payments(id),
 FOREIGN KEY(period_id) REFERENCES subscription_periods(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS subscription_change_history (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL,
 payment_id BIGINT UNSIGNED NULL UNIQUE, from_plan_id BIGINT UNSIGNED NULL,
 to_plan_id BIGINT UNSIGNED NULL, kind VARCHAR(30) NOT NULL,
 amount DECIMAL(14,2) NULL, effective_at DATETIME NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(tenant_id) REFERENCES tenants(id), FOREIGN KEY(payment_id) REFERENCES subscription_payments(id),
 INDEX(tenant_id,id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS billing_review_events (
 body_hash CHAR(64) PRIMARY KEY, event_hash CHAR(64) NOT NULL,
 intent_id CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL, payment_id BIGINT UNSIGNED NULL,
 reference VARCHAR(160) NOT NULL, amount DECIMAL(14,2) NOT NULL,
 reason VARCHAR(500) NOT NULL, received_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX(received_at)
) ENGINE=InnoDB;
