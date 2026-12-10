-- ============================================================================
-- Vivasha Tenant & Room Rental Management Module — Initial Schema Migration
-- All module tables are prefixed with `tenants_` and enforce strict
-- `subscriber_id` scoping referencing `organizations.id`.
-- ============================================================================

SET NAMES utf8mb4;

-- 1. Subscriber Settings (Currency, Electricity Rate, Late Fees, Receipt Prefix)
CREATE TABLE IF NOT EXISTS tenants_settings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    subscriber_id INT NOT NULL UNIQUE,
    business_name VARCHAR(255) DEFAULT '',
    business_address TEXT NULL,
    business_phone VARCHAR(60) DEFAULT '',
    business_email VARCHAR(180) DEFAULT '',
    currency_code VARCHAR(10) NOT NULL DEFAULT 'INR',
    currency_symbol VARCHAR(10) NOT NULL DEFAULT '₹',
    default_monthly_rent DECIMAL(12,2) NOT NULL DEFAULT 5000.00,
    rent_due_day TINYINT NOT NULL DEFAULT 5,
    grace_period_days TINYINT NOT NULL DEFAULT 5,
    late_fee_type ENUM('fixed','percent') NOT NULL DEFAULT 'fixed',
    late_fee_value DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    electricity_enabled TINYINT(1) NOT NULL DEFAULT 1,
    electricity_unit_rate DECIMAL(10,4) NOT NULL DEFAULT 8.0000,
    electricity_frequency ENUM('monthly','bi_monthly','on_settlement') NOT NULL DEFAULT 'monthly',
    electricity_billing_method ENUM('unit_based','fixed','included') NOT NULL DEFAULT 'unit_based',
    electricity_precision TINYINT NOT NULL DEFAULT 2,
    electricity_rounding ENUM('nearest','up','down','none') NOT NULL DEFAULT 'nearest',
    invoice_prefix VARCHAR(30) NOT NULL DEFAULT 'TM-INV-',
    receipt_prefix VARCHAR(30) NOT NULL DEFAULT 'TM-RCPT-',
    receipt_format ENUM('thermal','a4','compact') NOT NULL DEFAULT 'a4',
    default_payment_method ENUM('cash','upi','bank_transfer','other') NOT NULL DEFAULT 'cash',
    advance_handling ENUM('auto_apply','manual_apply','hold_credit') NOT NULL DEFAULT 'auto_apply',
    prorate_partial_month TINYINT(1) NOT NULL DEFAULT 0,
    settle_odd_days_first TINYINT(1) NOT NULL DEFAULT 0,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_tm_set_sub FOREIGN KEY (subscriber_id) REFERENCES organizations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 2. Properties
CREATE TABLE IF NOT EXISTS tenants_properties (
    id INT AUTO_INCREMENT PRIMARY KEY,
    subscriber_id INT NOT NULL,
    name VARCHAR(180) NOT NULL,
    property_code VARCHAR(40) DEFAULT '',
    address TEXT NULL,
    city VARCHAR(100) DEFAULT '',
    state VARCHAR(100) DEFAULT '',
    postal_code VARCHAR(25) DEFAULT '',
    description TEXT NULL,
    contact_person VARCHAR(140) DEFAULT '',
    contact_phone VARCHAR(50) DEFAULT '',
    contact_email VARCHAR(160) DEFAULT '',
    is_archived TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_tm_prop_sub (subscriber_id, is_archived),
    CONSTRAINT fk_tm_prop_sub FOREIGN KEY (subscriber_id) REFERENCES organizations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 3. Floors
CREATE TABLE IF NOT EXISTS tenants_floors (
    id INT AUTO_INCREMENT PRIMARY KEY,
    subscriber_id INT NOT NULL,
    property_id INT NOT NULL,
    floor_name VARCHAR(100) NOT NULL,
    floor_number VARCHAR(30) NOT NULL DEFAULT '1',
    sort_order INT NOT NULL DEFAULT 1,
    notes VARCHAR(255) DEFAULT '',
    is_archived TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_tm_flr_sub_prop (subscriber_id, property_id, is_archived, sort_order),
    CONSTRAINT fk_tm_flr_sub FOREIGN KEY (subscriber_id) REFERENCES organizations(id) ON DELETE CASCADE,
    CONSTRAINT fk_tm_flr_prop FOREIGN KEY (property_id) REFERENCES tenants_properties(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 4. Rooms
CREATE TABLE IF NOT EXISTS tenants_rooms (
    id INT AUTO_INCREMENT PRIMARY KEY,
    subscriber_id INT NOT NULL,
    property_id INT NOT NULL,
    floor_id INT NOT NULL,
    room_number VARCHAR(50) NOT NULL,
    room_type VARCHAR(80) NOT NULL DEFAULT 'Single',
    monthly_rent DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    status ENUM('vacant','occupied','reserved','maintenance') NOT NULL DEFAULT 'vacant',
    description TEXT NULL,
    photos_json TEXT NULL,
    is_archived TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_tm_room_num (subscriber_id, property_id, floor_id, room_number),
    INDEX idx_tm_rm_sub_status (subscriber_id, status, is_archived),
    CONSTRAINT fk_tm_rm_sub FOREIGN KEY (subscriber_id) REFERENCES organizations(id) ON DELETE CASCADE,
    CONSTRAINT fk_tm_rm_prop FOREIGN KEY (property_id) REFERENCES tenants_properties(id) ON DELETE CASCADE,
    CONSTRAINT fk_tm_rm_flr FOREIGN KEY (floor_id) REFERENCES tenants_floors(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 5. Renters
CREATE TABLE IF NOT EXISTS tenants_renters (
    id INT AUTO_INCREMENT PRIMARY KEY,
    subscriber_id INT NOT NULL,
    renter_code VARCHAR(40) DEFAULT '',
    full_name VARCHAR(180) NOT NULL,
    father_name VARCHAR(180) DEFAULT '',
    mother_name VARCHAR(180) DEFAULT '',
    profile_photo VARCHAR(255) NULL,
    mobile_number VARCHAR(40) NOT NULL,
    email VARCHAR(180) DEFAULT '',
    gender ENUM('','male','female','other') NOT NULL DEFAULT '',
    date_of_birth DATE NULL,
    permanent_address TEXT NULL,
    emergency_contact_name VARCHAR(140) DEFAULT '',
    emergency_contact_phone VARCHAR(40) DEFAULT '',
    id_doc_type VARCHAR(80) DEFAULT 'Aadhaar',
    id_doc_number VARCHAR(100) DEFAULT '',
    registration_date DATE NOT NULL,
    advance_balance DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    status ENUM('active','moved_out','archived') NOT NULL DEFAULT 'active',
    notes TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_tm_rnt_sub (subscriber_id, status),
    INDEX idx_tm_rnt_phone (subscriber_id, mobile_number),
    CONSTRAINT fk_tm_rnt_sub FOREIGN KEY (subscriber_id) REFERENCES organizations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 6. Renter Documents (Private Storage)
CREATE TABLE IF NOT EXISTS tenants_renter_documents (
    id INT AUTO_INCREMENT PRIMARY KEY,
    subscriber_id INT NOT NULL,
    renter_id INT NOT NULL,
    document_type VARCHAR(80) NOT NULL DEFAULT 'ID Proof',
    title VARCHAR(180) NOT NULL,
    file_path VARCHAR(255) NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    mime_type VARCHAR(120) NOT NULL,
    file_size INT NOT NULL DEFAULT 0,
    is_archived TINYINT(1) NOT NULL DEFAULT 0,
    uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_tm_doc_sub_rnt (subscriber_id, renter_id, is_archived),
    CONSTRAINT fk_tm_doc_sub FOREIGN KEY (subscriber_id) REFERENCES organizations(id) ON DELETE CASCADE,
    CONSTRAINT fk_tm_doc_rnt FOREIGN KEY (renter_id) REFERENCES tenants_renters(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 7. Room Allocations
-- `active_room_lock` stays NULL for inactive/closed rows so MySQL UNIQUE allows unlimited history
-- while preventing two active allocations on the same room simultaneously.
CREATE TABLE IF NOT EXISTS tenants_room_allocations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    subscriber_id INT NOT NULL,
    renter_id INT NOT NULL,
    property_id INT NOT NULL,
    floor_id INT NOT NULL,
    room_id INT NOT NULL,
    move_in_date DATE NOT NULL,
    move_out_date DATE NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    active_room_lock INT NULL,
    close_reason VARCHAR(255) DEFAULT '',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_tm_active_room (active_room_lock),
    INDEX idx_tm_alloc_sub_rnt (subscriber_id, renter_id, is_active),
    INDEX idx_tm_alloc_sub_rm (subscriber_id, room_id, is_active),
    CONSTRAINT fk_tm_alloc_sub FOREIGN KEY (subscriber_id) REFERENCES organizations(id) ON DELETE CASCADE,
    CONSTRAINT fk_tm_alloc_rnt FOREIGN KEY (renter_id) REFERENCES tenants_renters(id) ON DELETE CASCADE,
    CONSTRAINT fk_tm_alloc_prop FOREIGN KEY (property_id) REFERENCES tenants_properties(id) ON DELETE CASCADE,
    CONSTRAINT fk_tm_alloc_flr FOREIGN KEY (floor_id) REFERENCES tenants_floors(id) ON DELETE CASCADE,
    CONSTRAINT fk_tm_alloc_rm FOREIGN KEY (room_id) REFERENCES tenants_rooms(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 8. Rent Agreements
CREATE TABLE IF NOT EXISTS tenants_rent_agreements (
    id INT AUTO_INCREMENT PRIMARY KEY,
    subscriber_id INT NOT NULL,
    allocation_id INT NOT NULL,
    renter_id INT NOT NULL,
    room_id INT NOT NULL,
    monthly_rent DECIMAL(12,2) NOT NULL,
    security_deposit DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    start_date DATE NOT NULL,
    end_date DATE NULL,
    rent_due_day TINYINT NOT NULL DEFAULT 5,
    billing_cycle ENUM('monthly','quarterly','yearly') NOT NULL DEFAULT 'monthly',
    electricity_billing_method ENUM('unit_based','fixed','included') NOT NULL DEFAULT 'unit_based',
    electricity_rate_override DECIMAL(10,4) NULL,
    initial_meter_reading DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    recurring_charges_json TEXT NULL,
    terms_notes TEXT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_tm_agr_sub_alloc (subscriber_id, allocation_id, is_active),
    CONSTRAINT fk_tm_agr_sub FOREIGN KEY (subscriber_id) REFERENCES organizations(id) ON DELETE CASCADE,
    CONSTRAINT fk_tm_agr_alloc FOREIGN KEY (allocation_id) REFERENCES tenants_room_allocations(id) ON DELETE CASCADE,
    CONSTRAINT fk_tm_agr_rnt FOREIGN KEY (renter_id) REFERENCES tenants_renters(id) ON DELETE CASCADE,
    CONSTRAINT fk_tm_agr_rm FOREIGN KEY (room_id) REFERENCES tenants_rooms(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 9. Additional Charge Types
CREATE TABLE IF NOT EXISTS tenants_additional_charge_types (
    id INT AUTO_INCREMENT PRIMARY KEY,
    subscriber_id INT NOT NULL,
    name VARCHAR(120) NOT NULL,
    charge_mode ENUM('fixed','variable') NOT NULL DEFAULT 'fixed',
    frequency ENUM('recurring','one_time') NOT NULL DEFAULT 'recurring',
    default_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    description VARCHAR(255) DEFAULT '',
    is_enabled TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_tm_ct_sub (subscriber_id, is_enabled),
    CONSTRAINT fk_tm_ct_sub FOREIGN KEY (subscriber_id) REFERENCES organizations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 10. Monthly Rent Ledger / History
CREATE TABLE IF NOT EXISTS tenants_rent_history (
    id INT AUTO_INCREMENT PRIMARY KEY,
    subscriber_id INT NOT NULL,
    renter_id INT NOT NULL,
    allocation_id INT NOT NULL,
    agreement_id INT NULL,
    property_id INT NOT NULL,
    room_id INT NOT NULL,
    invoice_number VARCHAR(60) NOT NULL,
    billing_year SMALLINT NOT NULL,
    billing_month TINYINT NOT NULL,
    period_label VARCHAR(40) NOT NULL,
    due_date DATE NOT NULL,
    base_rent DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    electricity_charge DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    additional_charges_total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    late_fee DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    discount_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    total_payable DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    amount_paid DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    advance_applied DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    remaining_balance DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    status ENUM('pending','partially_paid','paid','overdue','advance_paid') NOT NULL DEFAULT 'pending',
    notes TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_tm_ledger_period (subscriber_id, allocation_id, billing_year, billing_month),
    INDEX idx_tm_rh_sub_period (subscriber_id, billing_year, billing_month, status),
    INDEX idx_tm_rh_renter (subscriber_id, renter_id, status),
    CONSTRAINT fk_tm_rh_sub FOREIGN KEY (subscriber_id) REFERENCES organizations(id) ON DELETE CASCADE,
    CONSTRAINT fk_tm_rh_rnt FOREIGN KEY (renter_id) REFERENCES tenants_renters(id) ON DELETE CASCADE,
    CONSTRAINT fk_tm_rh_alloc FOREIGN KEY (allocation_id) REFERENCES tenants_room_allocations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 11. Electricity Meter Readings (Append-Only with Auditable Correction Links)
CREATE TABLE IF NOT EXISTS tenants_electricity_readings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    subscriber_id INT NOT NULL,
    property_id INT NOT NULL,
    room_id INT NOT NULL,
    renter_id INT NULL,
    allocation_id INT NULL,
    rent_history_id INT NULL,
    billing_year SMALLINT NOT NULL,
    billing_month TINYINT NOT NULL,
    previous_reading DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    current_reading DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    units_consumed DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    unit_rate DECIMAL(10,4) NOT NULL DEFAULT 0.0000,
    charge_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    reading_date DATE NOT NULL,
    is_meter_reset TINYINT(1) NOT NULL DEFAULT 0,
    is_correction TINYINT(1) NOT NULL DEFAULT 0,
    corrects_reading_id INT NULL,
    correction_reason VARCHAR(255) DEFAULT '',
    is_superseded TINYINT(1) NOT NULL DEFAULT 0,
    recorded_by VARCHAR(64) DEFAULT '',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_tm_el_sub_room (subscriber_id, room_id, billing_year, billing_month),
    INDEX idx_tm_el_sub_rnt (subscriber_id, renter_id),
    CONSTRAINT fk_tm_el_sub FOREIGN KEY (subscriber_id) REFERENCES organizations(id) ON DELETE CASCADE,
    CONSTRAINT fk_tm_el_rm FOREIGN KEY (room_id) REFERENCES tenants_rooms(id) ON DELETE CASCADE,
    CONSTRAINT fk_tm_el_rh FOREIGN KEY (rent_history_id) REFERENCES tenants_rent_history(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 12. Applied Additional Charges Ledger
CREATE TABLE IF NOT EXISTS tenants_additional_charges (
    id INT AUTO_INCREMENT PRIMARY KEY,
    subscriber_id INT NOT NULL,
    charge_type_id INT NULL,
    charge_rule_id INT NULL,
    property_id INT NULL,
    room_id INT NULL,
    renter_id INT NULL,
    allocation_id INT NULL,
    rent_history_id INT NULL,
    billing_year SMALLINT NOT NULL,
    billing_month TINYINT NOT NULL,
    charge_name VARCHAR(140) NOT NULL,
    entry_kind ENUM('charge','discount') NOT NULL DEFAULT 'charge',
    amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    notes VARCHAR(255) DEFAULT '',
    created_by VARCHAR(64) DEFAULT '',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_tm_ac_sub_period (subscriber_id, billing_year, billing_month),
    INDEX idx_tm_ac_rh (rent_history_id),
    INDEX idx_tm_ac_rule (charge_rule_id),
    CONSTRAINT fk_tm_ac_sub FOREIGN KEY (subscriber_id) REFERENCES organizations(id) ON DELETE CASCADE,
    CONSTRAINT fk_tm_ac_ct FOREIGN KEY (charge_type_id) REFERENCES tenants_additional_charge_types(id) ON DELETE SET NULL,
    CONSTRAINT fk_tm_ac_rh FOREIGN KEY (rent_history_id) REFERENCES tenants_rent_history(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 12b. Rule-Based Additional Charges & Exclusions
CREATE TABLE IF NOT EXISTS tenants_charge_rules (
    id INT AUTO_INCREMENT PRIMARY KEY,
    subscriber_id INT NOT NULL,
    charge_type_id INT NULL,
    rule_name VARCHAR(160) NOT NULL,
    charge_name VARCHAR(140) NOT NULL,
    entry_kind ENUM('charge','discount') NOT NULL DEFAULT 'charge',
    amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    frequency ENUM('recurring','one_time') NOT NULL DEFAULT 'recurring',
    billing_year SMALLINT NULL,
    billing_month TINYINT NULL,
    apply_scope ENUM('all','property','floor','room','renter') NOT NULL DEFAULT 'all',
    target_ids_json TEXT NULL,
    exclude_property_ids_json TEXT NULL,
    exclude_floor_ids_json TEXT NULL,
    exclude_room_ids_json TEXT NULL,
    exclude_renter_ids_json TEXT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by VARCHAR(64) DEFAULT '',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_tm_cr_sub (subscriber_id, is_active, frequency),
    CONSTRAINT fk_tm_cr_sub FOREIGN KEY (subscriber_id) REFERENCES organizations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 13. Rent Payments
CREATE TABLE IF NOT EXISTS tenants_rent_payments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    subscriber_id INT NOT NULL,
    renter_id INT NOT NULL,
    allocation_id INT NULL,
    idempotency_key VARCHAR(80) NOT NULL,
    payment_date DATETIME NOT NULL,
    amount_received DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    advance_used DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    excess_to_advance DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    payment_method ENUM('cash','upi','bank_transfer','other','advance_adjustment') NOT NULL DEFAULT 'cash',
    transaction_reference VARCHAR(120) DEFAULT '',
    allocation_strategy ENUM('fifo','manual') NOT NULL DEFAULT 'fifo',
    notes TEXT NULL,
    received_by VARCHAR(64) DEFAULT '',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_tm_pay_idem (subscriber_id, idempotency_key),
    INDEX idx_tm_pay_sub_date (subscriber_id, payment_date),
    INDEX idx_tm_pay_rnt (subscriber_id, renter_id),
    CONSTRAINT fk_tm_pay_sub FOREIGN KEY (subscriber_id) REFERENCES organizations(id) ON DELETE CASCADE,
    CONSTRAINT fk_tm_pay_rnt FOREIGN KEY (renter_id) REFERENCES tenants_renters(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 14. Rent Payment Allocations (FIFO or Manual Split Across Months + Advance Ledger)
CREATE TABLE IF NOT EXISTS tenants_rent_payment_allocations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    subscriber_id INT NOT NULL,
    payment_id INT NOT NULL,
    rent_history_id INT NULL,
    allocation_type ENUM('invoice','advance_credit','advance_used') NOT NULL DEFAULT 'invoice',
    allocated_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    notes VARCHAR(255) DEFAULT '',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_tm_pa_pay (payment_id),
    INDEX idx_tm_pa_rh (rent_history_id),
    CONSTRAINT fk_tm_pa_sub FOREIGN KEY (subscriber_id) REFERENCES organizations(id) ON DELETE CASCADE,
    CONSTRAINT fk_tm_pa_pay FOREIGN KEY (payment_id) REFERENCES tenants_rent_payments(id) ON DELETE CASCADE,
    CONSTRAINT fk_tm_pa_rh FOREIGN KEY (rent_history_id) REFERENCES tenants_rent_history(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 15. Payment Receipts (Immutable Snapshot for Print & Download)
CREATE TABLE IF NOT EXISTS tenants_payment_receipts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    subscriber_id INT NOT NULL,
    payment_id INT NOT NULL UNIQUE,
    renter_id INT NOT NULL,
    receipt_number VARCHAR(60) NOT NULL,
    receipt_snapshot_json LONGTEXT NOT NULL,
    issued_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_tm_rcpt_num (subscriber_id, receipt_number),
    CONSTRAINT fk_tm_rcpt_sub FOREIGN KEY (subscriber_id) REFERENCES organizations(id) ON DELETE CASCADE,
    CONSTRAINT fk_tm_rcpt_pay FOREIGN KEY (payment_id) REFERENCES tenants_rent_payments(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 16. Operational Audit Logs
CREATE TABLE IF NOT EXISTS tenants_audit_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    subscriber_id INT NULL,
    actor_user_id VARCHAR(64) DEFAULT '',
    actor_role VARCHAR(50) DEFAULT '',
    action_type VARCHAR(80) NOT NULL,
    entity_type VARCHAR(60) NOT NULL,
    entity_id VARCHAR(64) DEFAULT '',
    details_json LONGTEXT NULL,
    ip_address VARCHAR(45) DEFAULT '',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_tm_aud_sub (subscriber_id, created_at),
    INDEX idx_tm_aud_act (action_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================================
-- API Gateway, Auth Tokens, Devices, Rate Limits & Offline-First Sync Tables
-- ============================================================================

-- 17. Global API Configuration
CREATE TABLE IF NOT EXISTS tenants_api_config (
    id TINYINT PRIMARY KEY,
    is_api_enabled TINYINT(1) NOT NULL DEFAULT 1,
    is_auth_enabled TINYINT(1) NOT NULL DEFAULT 1,
    is_sync_enabled TINYINT(1) NOT NULL DEFAULT 1,
    maintenance_mode TINYINT(1) NOT NULL DEFAULT 0,
    maintenance_message VARCHAR(255) NOT NULL DEFAULT 'API is temporarily undergoing scheduled maintenance.',
    api_version VARCHAR(20) NOT NULL DEFAULT 'v1',
    schema_version VARCHAR(30) NOT NULL DEFAULT '2026.12.1',
    rate_limit_per_min INT NOT NULL DEFAULT 120,
    access_token_ttl_sec INT NOT NULL DEFAULT 3600,
    refresh_token_ttl_sec INT NOT NULL DEFAULT 2592000,
    enabled_modules_json TEXT NULL,
    instructions_generated_at DATETIME NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 18. Per-Subscriber API Access Controls & App Keys
CREATE TABLE IF NOT EXISTS tenants_api_subscriber_access (
    id INT AUTO_INCREMENT PRIMARY KEY,
    subscriber_id INT NOT NULL UNIQUE,
    is_api_enabled TINYINT(1) NOT NULL DEFAULT 1,
    api_key_prefix VARCHAR(24) DEFAULT '',
    api_secret_hash VARCHAR(255) DEFAULT '',
    rate_limit_override INT NULL,
    allowed_modules_json TEXT NULL,
    last_sync_at DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_tm_apisub_sub FOREIGN KEY (subscriber_id) REFERENCES organizations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 19. Registered Mobile / Flutter Devices
CREATE TABLE IF NOT EXISTS tenants_api_devices (
    id INT AUTO_INCREMENT PRIMARY KEY,
    subscriber_id INT NOT NULL,
    user_id VARCHAR(64) NOT NULL,
    device_uuid VARCHAR(100) NOT NULL,
    device_name VARCHAR(120) DEFAULT '',
    platform ENUM('android','ios','web','other') NOT NULL DEFAULT 'android',
    app_version VARCHAR(40) DEFAULT '',
    push_token VARCHAR(255) DEFAULT '',
    is_revoked TINYINT(1) NOT NULL DEFAULT 0,
    last_seen_at DATETIME NULL,
    last_sync_cursor VARCHAR(64) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_tm_dev_user (subscriber_id, user_id, device_uuid),
    INDEX idx_tm_dev_sub (subscriber_id, is_revoked),
    CONSTRAINT fk_tm_dev_sub FOREIGN KEY (subscriber_id) REFERENCES organizations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 20. Bearer Access & Refresh Tokens
CREATE TABLE IF NOT EXISTS tenants_api_tokens (
    id INT AUTO_INCREMENT PRIMARY KEY,
    subscriber_id INT NOT NULL,
    user_id VARCHAR(64) NOT NULL,
    user_role VARCHAR(50) NOT NULL DEFAULT 'tenantowner',
    device_id INT NULL,
    token_hash CHAR(64) NOT NULL UNIQUE,
    refresh_token_hash CHAR(64) NOT NULL UNIQUE,
    expires_at DATETIME NOT NULL,
    refresh_expires_at DATETIME NOT NULL,
    is_revoked TINYINT(1) NOT NULL DEFAULT 0,
    last_used_at DATETIME NULL,
    ip_address VARCHAR(45) DEFAULT '',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_tm_tok_sub (subscriber_id, is_revoked, expires_at),
    INDEX idx_tm_tok_dev (device_id),
    CONSTRAINT fk_tm_tok_sub FOREIGN KEY (subscriber_id) REFERENCES organizations(id) ON DELETE CASCADE,
    CONSTRAINT fk_tm_tok_dev FOREIGN KEY (device_id) REFERENCES tenants_api_devices(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 21. API Request & Error Monitoring Logs
CREATE TABLE IF NOT EXISTS tenants_api_logs (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    subscriber_id INT NULL,
    user_id VARCHAR(64) DEFAULT '',
    device_id INT NULL,
    module_slug VARCHAR(40) DEFAULT '',
    endpoint VARCHAR(180) NOT NULL,
    http_method VARCHAR(12) NOT NULL,
    http_status SMALLINT NOT NULL DEFAULT 200,
    duration_ms INT NOT NULL DEFAULT 0,
    is_error TINYINT(1) NOT NULL DEFAULT 0,
    error_code VARCHAR(60) DEFAULT '',
    ip_address VARCHAR(45) DEFAULT '',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_tm_alog_sub (subscriber_id, created_at),
    INDEX idx_tm_alog_err (is_error, created_at),
    INDEX idx_tm_alog_mod (module_slug, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 22. Token / IP Rate Limiter Buckets
CREATE TABLE IF NOT EXISTS tenants_api_rate_limits (
    rate_key VARCHAR(128) PRIMARY KEY,
    window_start INT NOT NULL,
    hit_count INT NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 23. Offline-First Sync Batch History & Conflict Logs
CREATE TABLE IF NOT EXISTS tenants_sync_logs (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    subscriber_id INT NOT NULL,
    device_id INT NULL,
    user_id VARCHAR(64) DEFAULT '',
    direction ENUM('push','pull','conflict_resolve') NOT NULL DEFAULT 'push',
    batch_size INT NOT NULL DEFAULT 0,
    applied_count INT NOT NULL DEFAULT 0,
    conflict_count INT NOT NULL DEFAULT 0,
    error_count INT NOT NULL DEFAULT 0,
    cursor_before VARCHAR(64) NULL,
    cursor_after VARCHAR(64) NULL,
    details_json LONGTEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_tm_synclog_sub (subscriber_id, created_at),
    CONSTRAINT fk_tm_synclog_sub FOREIGN KEY (subscriber_id) REFERENCES organizations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
