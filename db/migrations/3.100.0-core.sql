CREATE TABLE IF NOT EXISTS hub_event_tenant_fairness (
 app_id BIGINT UNSIGNED NOT NULL,
 tenant_id BIGINT UNSIGNED NOT NULL,
 last_served_at DATETIME(6) NOT NULL,
 PRIMARY KEY(app_id,tenant_id),
 KEY(app_id,last_served_at,tenant_id),
 FOREIGN KEY(app_id) REFERENCES hub_applications(id),
 FOREIGN KEY(tenant_id) REFERENCES tenants(id)
) ENGINE=InnoDB;
INSERT IGNORE INTO hub_event_tenant_fairness(app_id,tenant_id,last_served_at)
 SELECT app_id,tenant_id,COALESCE(MAX(last_served_at),UTC_TIMESTAMP(6))
 FROM hub_event_streams GROUP BY app_id,tenant_id;
