-- Additive financial controls migration. Existing records are preserved.
ALTER TABLE tenants_room_allocations ADD COLUMN settlement_until_date DATE NULL AFTER move_in_date;
ALTER TABLE tenants_settings ADD COLUMN transaction_pin_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER settle_odd_days_first;
CREATE TABLE IF NOT EXISTS tenants_transaction_users (
 id BIGINT AUTO_INCREMENT PRIMARY KEY,
 subscriber_id INT NOT NULL,
 username VARCHAR(80) NOT NULL,
 display_name VARCHAR(160) NOT NULL,
 pin_hash VARCHAR(255) NOT NULL,
 is_enabled TINYINT(1) NOT NULL DEFAULT 1,
 created_by VARCHAR(64) DEFAULT '',
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_tm_tx_user (subscriber_id, username),
 INDEX idx_tm_tx_user_enabled (subscriber_id,is_enabled),
 CONSTRAINT fk_tm_tx_user_sub FOREIGN KEY (subscriber_id) REFERENCES organizations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS tenants_transaction_audit (
 id BIGINT AUTO_INCREMENT PRIMARY KEY,
 transaction_uuid CHAR(36) NOT NULL,
 subscriber_id INT NOT NULL,
 tenant_id INT NULL,
 tenant_name VARCHAR(180) DEFAULT '',
 transaction_type VARCHAR(80) NOT NULL,
 amount DECIMAL(14,2) NOT NULL DEFAULT 0,
 transaction_status VARCHAR(40) NOT NULL DEFAULT 'completed',
 actor_username VARCHAR(80) DEFAULT '',
 actor_display_name VARCHAR(160) DEFAULT '',
 actor_user_id VARCHAR(64) DEFAULT '',
 previous_values_json LONGTEXT NULL,
 updated_values_json LONGTEXT NULL,
 notes TEXT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_tm_tx_audit_sub_date (subscriber_id,created_at),
 INDEX idx_tm_tx_audit_tenant (subscriber_id,tenant_id),
 INDEX idx_tm_tx_audit_type (subscriber_id,transaction_type),
 INDEX idx_tm_tx_audit_actor (subscriber_id,actor_username),
 UNIQUE KEY uq_tm_tx_audit_uuid (transaction_uuid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
