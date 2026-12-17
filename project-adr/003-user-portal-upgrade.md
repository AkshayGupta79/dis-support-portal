# ADR-003: User / Client Portal (`user/`) 3-Phase Security & Hardware Intake Upgrade

- **Date:** 2026-12-18
- **Scope:** Security hardening, structured hardware intake, `user_devices` asset management, client transparency UX, and `api/v1/` sync.

## Changes Implemented
- **Database Additions:**
  - `ticket`: Added `hardware_category`, `service_mode` (`ON_SITE|CARRY_IN|PICKUP`), and `fault_photo`.
  - `user_devices`: Created table for client hardware assets (`id`, `arn`, `user_id`, `device_name`, `hardware_category`, `device_brand`, `device_model`, `device_serial`, `warranty_note`, `status`, `created_at`).
- **Phase 1 (Security & Bug Fixes):**
  - `user/header.php`: Fixed broken `ticket` -> `ticket.php` sidebar link; added `user_csrf_token()` / `user_verify_csrf()` helpers and `devices.php` menu link.
  - `user/gate_pass.php`: Fixed broken `$_SESSION['user']` check to resolve `$current_user_id` from `$_SESSION['userits_ecom_b']` via prepared statement.
  - `user/ticket_request.php`: Replaced insecure `?did=` GET delete with POST + CSRF + ownership + `status = 0` check; converted queries to prepared statements.
  - `user/profile.php` & `api/v1/auth/profile.php`: Made `amc` read-only for clients so users cannot self-upgrade their AMC/SLA tier.
- **Phase 2 (Hardware Intake & Devices):**
  - `user/devices.php`: Added "My Hardware & Devices" CRUD with 1-click "Raise Repair Ticket" link.
  - `user/ticket_add.php` & `api/v1/tickets/create.php`: Added saved device quick-fill, `hardware_category`, `device_brand`, `device_model`, `device_serial`, `service_mode`, `priority`, and validated fault photo upload (`finfo_file()` MIME check, max 5MB).
- **Phase 3 (Client Transparency & UX):**
  - `user/index.php`: Added read-only AMC / Service Plan summary card and 6-step repair stage progress bar on active tickets.
  - `user/ticket_request.php` & `user/ticket.php`: Added direct "Track" (`../track.php`) and "Gate Pass" (`gate_pass.php`) action buttons.
  - `user/ticket_history.php` & `user/ticket_history_complete.php`: Added Engineer Diagnosis & Evidence Photos card and 7-day time-bound "Reopen Ticket" (`parent_ticket_id`).
  - `user/product.php`: Added "Request Quote" button linking to `ticket_add.php?product_id=...`.

## Verification
- `/opt/lampp/bin/php -l` passed with zero syntax errors across all `user/*.php` and `api/v1/**/*.php` files.
