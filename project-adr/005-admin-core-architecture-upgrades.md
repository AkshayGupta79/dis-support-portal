# ADR-005: Admin Panel & Shared Core Architecture Upgrades

- **Date:** 2026-12-20
- **Status:** Implemented & Syntax Verified

---

## 1. Schema & Auto-Bootstrap
- Created [sql/002_admin_core_upgrades.sql](file:///opt/lampp/htdocs/dis-support/sql/002_admin_core_upgrades.sql) and [includes/core_schema_helper.php](file:///opt/lampp/htdocs/dis-support/includes/core_schema_helper.php) (`core_ensure_schema($con)`) for idempotent table/column creation.

## 2. Core Modules Implemented
1. **Global Immutable Activity Log (`activity_logs`)**:
   - Created [includes/activity_helper.php](file:///opt/lampp/htdocs/dis-support/includes/activity_helper.php) (`log_activity(...)`) and [admin/activity_logs.php](file:///opt/lampp/htdocs/dis-support/admin/activity_logs.php) (Admin-only, read-only, filterable).
   - Hooked logins, failed logins, and logouts across all 4 panels (`admin/`, `manager/`, `user/`, `vendor/`) and Admin mutations.
2. **RBAC `perm_version` & Admin Hard-Lock**:
   - Added `rbac_bump_manager_perm_version()` in [includes/rbac_helper.php](file:///opt/lampp/htdocs/dis-support/includes/rbac_helper.php), hooked into `admin/manager_privileges.php` and `admin/roles.php`.
   - Synced `perm_version` in `manager/login.php` & `manager/header.php`, and hard-locked `activity_logs.php`, `roles.php`, and `manager_privileges.php` strictly to `admin/` (`manager/roles.php` returns 403).
3. **Company Grouping, Reference & KYC**:
   - Added `company_groups` linking, `reference_name`, and `PAN Card` / `Aadhaar` upload (`finfo_file()` MIME check) + Admin verification in [admin/user.php](file:///opt/lampp/htdocs/dis-support/admin/user.php).
4. **Configurable AMC Engine & Pay-Per-Call**:
   - Created [admin/amc_plans.php](file:///opt/lampp/htdocs/dis-support/admin/amc_plans.php) (`amc_plans`, `user_amc_subscriptions`) and added mode-based charge override & `Verified` workflow in [admin/ticket_history.php](file:///opt/lampp/htdocs/dis-support/admin/ticket_history.php).
5. **Structured Ticket Sub-Queries & Vendor Flow Tracker**:
   - Added `ticket_queries` (`part_purchase`, `service_charge`, `repair_intake`, `courtesy_zero`) & Back-Office verification in [admin/ticket_history.php](file:///opt/lampp/htdocs/dis-support/admin/ticket_history.php).
   - Locked vendor creation strictly to `admin/vendor.php` (blocked in `manager/vendor.php`) and added `vendor_tickets` 6-stage flow tracker in [admin/vendor_problem.php](file:///opt/lampp/htdocs/dis-support/admin/vendor_problem.php).
6. **Hardware E-Commerce, Orders & Notification Hooks**:
   - Added hardware `category`, `stock_qty`, and `is_ecommerce_visible` in [admin/product.php](file:///opt/lampp/htdocs/dis-support/admin/product.php).
   - Created [admin/orders.php](file:///opt/lampp/htdocs/dis-support/admin/orders.php), [includes/whatsapp_helper.php](file:///opt/lampp/htdocs/dis-support/includes/whatsapp_helper.php), and `send_custom_notification_email()` in [includes/mailer_helper.php](file:///opt/lampp/htdocs/dis-support/includes/mailer_helper.php).
