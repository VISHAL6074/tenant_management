# Tenant Management – Financial Integrity Update

This update preserves the existing page structure, visual styling, responsive/mobile layout, and existing module files. It does not include a database dump or modify existing renter/payment records.

## Code-level changes

- Register-and-allocate now uses the renter's entered registration date when the move-in date field is blank. An explicitly supplied move-in date remains authoritative.
- Monthly invoice generation validates the selected period against the allocation's move-in and move-out months.
- Invoice generation uses the agreement rent, with a room-rent fallback for legacy allocations that do not have a rent-agreement row.
- Archived invoices are not silently revived or replaced. If an archived invoice is encountered while backfilling a renter's ledger, generation/settlement stops with a review message.
- Settlement invoice selection excludes archived invoices and continues to allocate money oldest-unpaid-month-first (FIFO).
- Settlement validates renter, allocation, period, and amount inputs. Preview endpoints verify that the selected allocation belongs to the requested renter.
- Previous-due, renter totals, dashboard totals, reports, and API totals have been aligned to exclude archived rent-history rows.
- Rule-generated additional charges that become stale are soft-archived rather than physically deleted.
- Rent ledger mobile cards and desktop rows have subtle staggered entrance motion. Existing geometry and responsive breakpoints are unchanged; reduced-motion preferences disable the animation.

## Important production deployment checks

1. Take a full database backup and a copy of the current module before replacing files.
2. Deploy the module files during a maintenance window.
3. Confirm the production schema migration has completed successfully. The module's existing schema runner adds `deleted_at`, `sync_version`, and related metadata columns to supported tables.
4. For each renter with a disputed balance, verify `tenants_room_allocations.move_in_date` (the billing start date) separately from `tenants_renters.registration_date` (the registration date).
5. Verify the invoice rows in `tenants_rent_history` for every month from move-in through the selected billing period, and reconcile `amount_paid`, `advance_applied`, `remaining_balance`, and payment-allocation rows before accepting any balance as final.
6. If an invoice has `deleted_at` set, review its audit/payment history and restore or formally void it through an audited administrative process. Do not manually insert a replacement invoice because the allocation/month unique key is retained.
7. Test with a staging copy of production data before accepting real payments.

## Scope and limitations

This archive contains code-level safeguards only. It cannot determine whether a particular production renter actually moved in on 8 November, whether November was paid, or whether an advance was applied. Those facts exist in the production database. Do not change a renter's historical move-in date or create a backdated debt without checking the signed agreement, occupancy record, and payment history.

No live production database, payment gateway, or Flutter offline-sync session was available for end-to-end testing. PHP syntax and archive integrity checks are included in the handoff; production financial reconciliation remains required before taking payments.
