# Tenant Management — Bulk Registration & Financial Controls

## Included changes

### Bulk tenant registration
- The sample CSV is generated from the subscriber's current properties, floors, and currently vacant/unallocated rooms.
- Columns include renter identity/contact data, property, floor, room number, registration date, move-in date, monthly rent, security deposit, opening advance, and Settlement Until Date.
- The CSV is UTF-8 with BOM so it opens cleanly in Excel. Complete it in Excel and save/export as CSV before uploading.
- Import validates the complete file before starting the database transaction, limits uploads to 500 rows / 2 MB, detects duplicate mobile numbers and room assignments, checks that rooms remain vacant, and reports row-level validation errors.
- A successful row can create the renter, allocate the selected room, create the rent agreement, record the security deposit, record an opening advance credit, and create an immutable receipt snapshot for that opening advance.

### Move-in and Settlement Until Date
- `move_in_date` and `settlement_until_date` are stored on the room allocation.
- Settlement Until Date means rent is covered through that date. Fully covered calendar months are skipped. If it ends part-way through a month, only the days after the paid-through date are billed for that month. Normal full-month billing resumes in the next uncovered month.
- The move-in odd-day and paid-through boundaries are combined into one billable-day calculation to avoid double-proration.
- Existing invoices are never silently rewritten when a paid-through date is edited. The edit endpoint refuses to mark a period as covered if invoices already exist in that period; reconcile existing records first.

### Move-out / archive
- Move-out displays outstanding dues, payments received, advance balance, security deposit, other adjustments, and the resulting payable/refund estimate.
- Move-out closes active allocations and agreements and makes the room vacant. Rent invoices, payment rows, receipt snapshots, and transaction allocations are retained.
- Renter archive is a soft status change. There is no hard-delete path for financial history.
- Advance and deposit are shown as potential credits for reconciliation; the application does not silently apply them against old invoices or issue a refund automatically.

### Transaction users, PIN and audit
- Settings now supports multiple transaction users with username, display name, enabled/disabled status, and a four-digit PIN stored with `password_hash()`.
- Leading-zero PINs are preserved because PIN values are handled as strings.
- PIN verification is OFF by default. When enabled, protected rent payments, room allocations, bulk allocation/advance registration, settlement-date changes, move-out/archive, additional charges, charge-rule changes, electricity readings, and API allocation/payment workflows require the matching username and PIN.
- When PIN verification is off, an operator username may still be selected to attribute the audit record without requiring a PIN.
- Structured audit entries include a UUID transaction ID, tenant, action, amount, status, operator, timestamp, before/after JSON where supplied, and notes.
- The audit page is read-only. Schema setup attempts database triggers to reject audit UPDATE/DELETE. If the hosting database account lacks TRIGGER privileges, the application still provides no audit mutation endpoint; verify trigger installation for database-level enforcement.
- Structured audit records are intentionally retained during module cleanup and included in subscriber/full-module backups.

## Database migration

The additive migration is applied by `tm_init_schema()` from `migrations/schema.php` on the next authenticated module request:

- Add `settlement_until_date` to `tenants_room_allocations`.
- Add `transaction_pin_enabled` to `tenants_settings`, default `0`.
- Create `tenants_transaction_users`.
- Create `tenants_transaction_audit`.

`migrations/002_transaction_controls.sql` documents equivalent DDL for review/manual migration. Do not run its `ALTER TABLE` statements repeatedly on a database already migrated by the schema runner.

## Deployment and verification checklist

1. Back up the complete module directory and production database.
2. Deploy to a staging copy first. Load the module once so the additive schema migration runs.
3. Verify the two new columns and both new tables exist. Check that the audit no-update/no-delete triggers exist if the database account supports triggers.
4. Download the CSV template and confirm property/floor/room choices match the subscriber's available inventory.
5. Import one tenant into a vacant room with move-in date, security deposit, opening advance, and a paid-through date. Verify allocation, agreement, advance balance, and receipt snapshot.
6. Verify the covered month has no rent invoice; verify the first uncovered month is billed correctly, including partial-month proration where applicable.
7. Create two transaction users, including one PIN beginning with zero. Test disabled and enabled PIN modes and confirm the audit log attributes the correct operator.
8. Test rent payment, additional charge, electricity reading, settlement-date edit, move-out, and archive. Verify invoices, payment allocations, receipts, and audit rows remain consistent.
9. Confirm move-out leaves financial history intact and the room becomes available.

## Validation performed for this delivery

- PHP syntax checks passed for all PHP files.
- Inline JavaScript syntax checks passed for the modified pages.
- ZIP integrity was checked after packaging.
- This environment did not have a connection to the production MySQL database or payment environment. Database migrations, trigger permissions, and live financial workflows must therefore be verified on staging before production rollout.
