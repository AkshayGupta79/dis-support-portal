# ADR-006: Manager Panel RBAC Hardening, Ticket Triage, Sub-Queries, Vendor OK Signal & Rewards

- **Date:** 2026-12-20
- **Status:** Implemented & Syntax Verified

---

## 1. Schema & RBAC Hardening
- Created [sql/003_manager_panel_upgrades.sql](file:///opt/lampp/htdocs/dis-support/sql/003_manager_panel_upgrades.sql) and updated [includes/core_schema_helper.php](file:///opt/lampp/htdocs/dis-support/includes/core_schema_helper.php) (`ticket` triage columns, `diagnosis.hardware_category`, `manager_rewards_log`).
- Added `amc_plans`, `orders`, and `verify_payments` to `rbac_modules()` in [includes/rbac_helper.php](file:///opt/lampp/htdocs/dis-support/includes/rbac_helper.php) and added `activity_logs` recording on HTTP 403 denials inside `require_perm()`.
- Added [manager/amc_plans.php](file:///opt/lampp/htdocs/dis-support/manager/amc_plans.php) and [manager/orders.php](file:///opt/lampp/htdocs/dis-support/manager/orders.php) for privileged managers, and guarded `manager/gate_pass.php`, `manager/save_canned_response.php`, and `manager/delete_canned_response.php`.

## 2. Ticket Triage, Diagnosis, Sub-Queries & Vendor OK Signal
- Updated [manager/ticket_history.php](file:///opt/lampp/htdocs/dis-support/manager/ticket_history.php) and [manager/ticket_request.php](file:///opt/lampp/htdocs/dis-support/manager/ticket_request.php) with Accept, Reject (mandatory reason + reassignment flag), Online/Call Solve (reason + how resolved), and Field Visit Required actions.
- Updated [manager/diagnose.php](file:///opt/lampp/htdocs/dis-support/manager/diagnose.php) with `hardware_category` and reward point logging.
- Added `ticket_queries` raising/verification and `vendor_tickets` monitoring / OK Signal dispatch in [manager/ticket_history.php](file:///opt/lampp/htdocs/dis-support/manager/ticket_history.php).

## 3. Performance & Rewards
- Created [manager/rewards.php](file:///opt/lampp/htdocs/dis-support/manager/rewards.php) and added the My Performance & Rewards banner on [manager/index.php](file:///opt/lampp/htdocs/dis-support/manager/index.php).
