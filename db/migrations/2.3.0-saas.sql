CREATE TABLE IF NOT EXISTS plan_resource_limits (
 plan_id BIGINT UNSIGNED NOT NULL,
 resource VARCHAR(40) NOT NULL,
 maximum INT UNSIGNED NOT NULL,
 PRIMARY KEY(plan_id,resource),
 FOREIGN KEY(plan_id) REFERENCES plans(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS subscription_coupons (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 code VARCHAR(40) NOT NULL UNIQUE,
 percent INT UNSIGNED NOT NULL,
 max_uses INT UNSIGNED NULL,
 expires_at DATETIME NULL,
 active TINYINT NOT NULL DEFAULT 1
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS coupon_redemptions (
 payment_id BIGINT UNSIGNED PRIMARY KEY,
 coupon_id BIGINT UNSIGNED NOT NULL,
 tenant_id BIGINT UNSIGNED NOT NULL,
 original_amount DECIMAL(14,2) NOT NULL,
 discount_amount DECIMAL(14,2) NOT NULL,
 FOREIGN KEY(payment_id) REFERENCES subscription_payments(id),
 FOREIGN KEY(coupon_id) REFERENCES subscription_coupons(id),
 FOREIGN KEY(tenant_id) REFERENCES tenants(id),
 INDEX(coupon_id,tenant_id)
) ENGINE=InnoDB;
