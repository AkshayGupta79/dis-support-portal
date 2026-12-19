# ADR-002: Multi-Role RBAC, Flat Multi-Team Inheritance, Inline Policies & Admin-Parity Manager Panel

- **Date:** 2026-12-18
- **Status:** Implemented & Verified

---

## 1. Context
The Manager Panel previously had limited hardcoded permissions via `team_member` flags and lacked parity with several Admin Panel modules. The requirement was to:
1. Support multiple reusable Roles with granular **View / Create / Edit / Delete** permissions per module.
2. Allow Roles to be assigned directly to **Managers** and/or to **Teams/Groups**.
3. Allow Managers to belong to **multiple Teams**, with a strict **flat team hierarchy** (no team can belong to another team).
4. Support per-manager **Inline Policies** (Inherit / Allow / **Deny**), where Explicit Deny always overrides Role/Team permissions.
5. Bring all Admin tasks into the Manager Panel, gated by RBAC, and allow both **Admin** and **delegated Managers** (with anti-escalation guards) to manage roles and permissions.

---

## 2. Database Schema (`sql/001_rbac_schema.sql`)
- `roles` — Role definitions (`is_system`, `status`, `created_by_type`, `created_by_id`). Seeded with `Super Manager` (system role) and 4 preset roles.
- `role_permissions` — Granular `can_view`, `can_create`, `can_edit`, `can_delete` per `(role_id, module_key)`.
- `manager_role_map` — Direct multi-role assignments to managers.
- `team_role_map` — Multi-role assignments to teams (inherited by active team members).
- `manager_inline_policies` — Tri-state (`0=Inherit`, `1=Allow`, `-1=Deny`) overrides per `(manager_id, module_key)`.

---

## 3. Shared RBAC Engine (`includes/rbac_helper.php`)
- `resolve_manager_permissions($con, $manager_id, $legacy_can_manage_teams)`:
  - **Layer 1 & 2 (Base Union)**: Merges permissions from `manager_role_map`, `team_member` -> `team_role_map`, and legacy `team_member`/`manager.can_manage_teams` flags.
  - **Layer 3 (Inline Policy)**: Applies `manager_inline_policies` where `-1` (Deny) always forces `0`, `1` (Allow) forces `1`, and `0` (Inherit) keeps the Base Union.
- `has_perm($module, $action)` & `require_perm($module, $action, $is_ajax)` enforce UI visibility and server-side access control.
- `csrf_token()`, `csrf_field()`, `verify_csrf()` protect state-changing forms.

---

## 4. Portal Changes
- **Admin Panel (`admin/`)**:
  - Added `admin/roles.php` (Role & Permission Matrix CRUD) and linked in `admin/header.php`.
  - Updated `admin/manager.php` (multi-role assignment + Inline Policy modal; removed password hash exposure from table).
  - Updated `admin/team.php` (multi-role assignment per team).
- **Manager Panel (`manager/`)**:
  - Updated `manager/header.php` to resolve 3-layer RBAC and dynamically filter the sidebar (also fixed broken `ticket` link to `ticket.php`).
  - Added `require_perm` guards + CSRF + missing CRUD on existing pages: `ticket_add.php`, `ticket_request.php`, `ticket.php`, `ticket_history.php`, `ticket_history_complete.php`, `ticket_logs.php`, `diagnose.php`, `admin_chat.php`, `team.php`, `product.php`, `user.php`, `vendor.php`.
  - Added Admin-parity pages with RBAC & anti-escalation guards: `manager/roles.php`, `manager/manager.php`, `manager/team_member.php`, `manager/call_type.php`, `manager/promocode.php`, `manager/contactus.php`, `manager/vendor_problem_request.php`, `manager/vendor_problem.php`, `manager/manager_report.php`, `manager/get_manager_activity_ajax.php`.

---

## 5. Verification
- Full repo `php -l` syntax sweep (excluding `vendor/` and `ckeditor/`): `ALL_PHP_OK` (0 syntax errors).
- Live MariaDB test of `resolve_manager_permissions()` confirmed multi-team union, inline allow override, and explicit deny overriding team/role permissions.
