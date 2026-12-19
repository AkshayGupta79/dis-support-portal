# ADR-007: Vendor Panel Clean Navigation & 6-Stage Repair Flow

- **Date:** 2026-12-20
- **Status:** Implemented & Syntax Verified

---

## 1. Navigation & Auth Hygiene
- Cleaned leftover broken links (`ticket_add.php`, `ticket_request.php`, `ticket`) from [vendor/header.php](file:///opt/lampp/htdocs/dis-support/vendor/header.php#L416-L434) and replaced them with valid `vendor/` links (`index.php`, `order_request.php`, `notifications.php`, `profile.php`, `logout.php`).
- Kept Vendor login restricted to Admin-provisioned accounts (`status='1'`) with `activity_logs` tracking.

## 2. Linked Vendor Tickets (`vendor_tickets`) & 6-Stage Flow
- Extended [includes/core_schema_helper.php](file:///opt/lampp/htdocs/dis-support/includes/core_schema_helper.php) with `diagnosis_notes` and `quote_file` on `vendor_tickets`.
- Upgraded [vendor/order_request.php](file:///opt/lampp/htdocs/dis-support/vendor/order_request.php) with:
  - Visual 6-stage flow stepper (`assigned` → `diagnosed_quoted` → `ok_signal_sent` → `in_repair` → `completed_sent_to_office` → `received_at_office`).
  - Diagnosis, repair cost, ETA, and screenshot/PDF quote upload (`finfo_file()` MIME check, max 5MB).
  - Strict server-side **OK Signal** lock: Vendor cannot move to `in_repair` until Back-Office/Admin/Manager sets `ok_signal_sent`.
  - Email (`send_custom_notification_email`) and WhatsApp (`send_whatsapp_notification`) hooks + `activity_logs` on vendor updates.
