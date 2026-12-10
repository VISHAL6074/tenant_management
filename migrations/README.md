# Vivasha Tenant Management — Database Installation & Migrations

## Automatic Installation
Opening any page inside `admin/tenant_management/` or loading the admin dashboard automatically runs `tm_init_schema($pdo)` (`admin/tenant_management/migrations/schema.php`), which creates all 16 `tenants_*` InnoDB tables idempotently using `CREATE TABLE IF NOT EXISTS`.

## Manual SQL Installation
If you prefer to import the schema manually via phpMyAdmin or the MySQL CLI:

```bash
mysql -u root -p u883819004_Vivasha_AI < admin/tenant_management/migrations/001_initial_schema.sql
```

## Tables Created (All `tenants_` Prefixed)
1. `tenants_settings`
2. `tenants_properties`
3. `tenants_floors`
4. `tenants_rooms`
5. `tenants_renters`
6. `tenants_renter_documents`
7. `tenants_room_allocations`
8. `tenants_rent_agreements`
9. `tenants_additional_charge_types`
10. `tenants_rent_history`
11. `tenants_electricity_readings`
12. `tenants_additional_charges`
13. `tenants_rent_payments`
14. `tenants_rent_payment_allocations`
15. `tenants_payment_receipts`
16. `tenants_audit_logs`

## Subscriber Integration
- Subscribers of type `Tenants` are registered in the shared `organizations` table (`business_type = 'tenants'`) with an admin user in `users` (`role = 'tenantowner'`).
- All module rows store `subscriber_id` referencing `organizations.id`.
- Destructive Superadmin cleanup operations (`data_management.php`) touch only `tenants_*` rows/tables and `admin/tenant_management/uploads/` files, leaving `organizations`, `users`, and unrelated modules untouched while appending an immutable audit entry to `admin/tenant_management/protected_logs/superadmin_audit.jsonl`.


## 002 — Settlement dates, transaction operators and audit register

The module schema runner (`tm_init_schema`) applies the additive changes automatically on the next authenticated module request:

- `tenants_room_allocations.settlement_until_date` (nullable paid-through date)
- `tenants_settings.transaction_pin_enabled` (disabled by default)
- `tenants_transaction_users` (operator accounts; PINs use PHP `password_hash`)
- `tenants_transaction_audit` (structured append-only transaction register)

The schema runner also attempts to install database triggers that reject UPDATE and DELETE against the structured audit table. Trigger installation is best-effort because some shared-hosting database accounts do not have TRIGGER privilege; in that case the application still exposes the audit register read-only and does not provide mutation endpoints. For high-assurance deployments, grant trigger privileges and verify both triggers exist before enabling PIN verification.

Back up the database before deployment. The SQL file `002_transaction_controls.sql` documents the equivalent DDL; do not run its ALTER statements repeatedly on an already-migrated database.

The `tenants_transaction_audit` table is intentionally excluded from module record cleanup and table-drop lists. It is included in subscriber and full-module backups. The application provides no update/delete endpoint for it.
