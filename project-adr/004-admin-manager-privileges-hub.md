# ADR-004: Admin Panel Manager & Team Privileges Hub

- **Date:** 2026-12-18
- **Status:** Implemented & Verified

---

## 1. Context
Admin needed a unified, clear privilege management console in `admin/` to:
1. Create Teams with multiple Managers and assign Team Privileges in one workflow.
2. Assign Direct Privileges to individual Managers/Members.
3. Grant Admin-level privileges to Managers with strict restrictions (anti-escalation, no self-privilege editing, no system-role tampering, and restricted sensitive deletes).
4. Inspect how Direct Permissions, Team Permissions, and Inline Permissions combine into effective access.

---

## 2. Changes Implemented
- **`includes/rbac_helper.php`**:
  - Added `rbac_restricted_admin_matrix()` defining operational Admin parity while keeping `roles`, `managers`, and destructive `delete` actions restricted by default.
  - Added `resolve_manager_permissions_detailed()` returning effective permissions alongside source attribution (`Direct: ...`, `Team (...): ...`, `Inline Allow`, `Inline Deny`, `Legacy Flag`).
- **`admin/header.php`**:
  - Grouped Manager privilege tools under a dedicated **Manager & Privileges** sidebar menu (`manager_privileges.php`, `manager.php`, `team.php`, `roles.php`).
- **`admin/manager_privileges.php`** *(new)*:
  - Unified console for selecting any Manager and managing Direct Roles, one-click Restricted Admin (Delegated) preset, Multi-Team memberships, Inline Allow/Deny/Inherit overrides, and viewing the live Effective Permissions Breakdown.
- **`admin/team.php` & `admin/team_member.php`**:
  - Added multi-manager selection (`team_manager_ids[]`) directly inside the Team modal in `admin/team.php`.
  - Added CSRF protection (`verify_csrf()`), multi-select bulk-add (`manager_ids[]`), and direct `manager_privileges.php?manager_id=...` links in `admin/team_member.php`.
- **`admin/manager.php` & `admin/roles.php`**:
  - Added a direct `Privileges` button per manager in `admin/manager.php`.
  - Added a `Restricted Admin Preset` button in `admin/roles.php`.
