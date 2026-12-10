# ADR-001: Current Project Flow & GitHub Repository Setup

- **Date:** 2026-12-10
- **Project:** `dis-web-support` (DIS-Ticket Enterprise Field Service Management)
- **GitHub Repository:** `https://github.com/AkshayGupta79/dis-support-portal.git` (`AkshayGupta79/dis-support-portal`)
- **Branch:** `main` (initial codebase pushed at commit `1301714`)
- **Audit Rule:** Every future task or update in this project will be recorded as a new numbered file inside `project-adr/` (`002-...`, `003-...`, etc.) for clear tracking and auditing.

---

## 1. Core Configuration & Session Layer
- **`config.php`**:
  - Configures 1-year persistent PHP sessions stored in `sessions/` (with `.htaccess` `Deny from all` protection and `SameSite=Lax` cookie params).
  - Provides a dual-environment MySQL connector (`$con`) that switches automatically between localhost / private LAN IPs and the Hostinger shared server.

## 2. Entry Points & Session-Aware Routing
- **`index.php`**:
  - Checks active portal sessions and automatically redirects logged-in users to their respective dashboard:
    - `$_SESSION['ADMINits_ecom_b']` -> `admin/index.php`
    - `$_SESSION['Manaits_ecom_b']` -> `manager/index.php`
    - `$_SESSION['Venits_ecom_b']` -> `vendor/index.php`
    - `$_SESSION['userits_ecom_b']` -> `user/index.php`
  - For unauthenticated visitors, renders the public landing & services showcase (company details from `admin` table + active `product` rows) with CTAs to `user/login.php` and `user/register.php`.
- **`login.php`**:
  - Redirects direct `/login.php` requests to `user/login.php`.

## 3. Role-Based Portals
1. **Admin Portal (`admin/`)**:
   - Full system management: tickets (`ticket.php`, `ticket_add.php`, `ticket_request.php`, `ticket_history.php`, `ticket_history_complete.php`, `ticket_logs.php`), managers (`manager.php`, `manager_chat.php`, `manager_report.php`, `get_manager_activity_ajax.php`), teams (`team.php`, `team_member.php`), users (`user.php`), vendors & vendor problems (`vendor.php`, `vendor_problem.php`, `vendor_problem_request.php`), products (`product.php`), call types (`call_type.php`), promocodes (`promocode.php`), gate passes (`gate_pass.php`), and notifications (`notifications.php`, `read_notification.php`).
2. **Manager Portal (`manager/`)**:
   - Ticket handling & diagnostics (`ticket.php`, `ticket_add.php`, `ticket_request.php`, `ticket_history.php`, `ticket_history_complete.php`, `ticket_logs.php`, `diagnose.php`), canned responses (`save_canned_response.php`, `delete_canned_response.php`), admin chat (`admin_chat.php`), team/user/vendor/product views, gate passes (`gate_pass.php`), and notifications.
3. **User / Client Portal (`user/`)**:
   - Client authentication (`login.php`, `register.php`, `logout.php`), ticket submission & tracking (`ticket_add.php`, `ticket.php`, `ticket_request.php`, `ticket_history.php`, `ticket_history_complete.php`), product catalog (`product.php`), gate passes (`gate_pass.php`), profile & notifications.
4. **Vendor Portal (`vendor/`)**:
   - Vendor authentication (`login.php`, `logout.php`), order request handling (`order_request.php`), profile & notifications.

## 4. Ticket Tracking, Shared Helpers & Automation
- **`track.php`**: Authenticated self-service ticket tracking portal (`/track.php?arn=...` or `?ticket_id=...`); redirects unauthenticated requests to `user/login.php`.
- **`includes/`**:
  - `gate_pass_helper.php` & `gate_pass_view.php` (gate pass logic and rendering)
  - `mailer_helper.php` (email notification helper)
- **`cron/sla_escalation_runner.php`**: Automated SLA escalation runner.
- **`check_new_notifications.php`**: Notification polling endpoint.
