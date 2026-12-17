# ADR-002: Enterprise REST API v1 (`api/v1/`)

- **Date:** 2026-12-18
- **Scope:** Full RESTful JSON API for mobile/cross-platform applications covering all four portals (`user`, `manager`, `vendor`, `admin`) in `/opt/lampp/htdocs/dis-support/api/v1/`.

## Summary of Implementation
- **Core (`api/v1/_core/`):**
  - `bootstrap.php`: JSON/CORS headers, exception handler, includes root `config.php` (`$con`).
  - `auth.php`: SHA-256 Bearer token verification via `api_tokens` (90-day expiry), role guards (`user`, `manager`, `vendor`, `admin`), and `team_member` capability aggregation for managers.
  - `rate_limit.php`: IP + endpoint throttling via `api_rate_limits`.
  - `sync.php`: Idempotency via `api_sync_log` (`X-Client-UUID` / `client_uuid`).
  - `validator.php` & `response.php`: Standardized JSON envelope, pagination, ticket/ARN resolver, SLA calculator, and `finfo_file()` upload validation.
- **Endpoints Implemented (50 PHP files):**
  - `public/`: `company.php`, `products.php`, `track.php`
  - `auth/`: `login.php`, `register.php`, `logout.php`, `me.php`, `profile.php`, `device_token.php`
  - `dashboard/`: `summary.php`, `manager_report.php`
  - `tickets/`: `index.php`, `create.php`, `show.php`, `assign.php`, `call_type.php`, `close.php`, `csat.php`, `delete.php`, `messages.php`, `gate_pass.php`, `download_pdf.php`
  - `diagnosis/`: `index.php`, `create.php`
  - `problems/`: `index.php`, `create.php`, `quote.php`, `level1_review.php`, `level2_review.php`, `chat.php`, `delete.php`
  - `notifications/`: `index.php`, `read.php`, `delete.php`
  - `chat/`: `admin_manager.php`
  - `canned_responses/`: `index.php`
  - `master/`: `call_types.php`, `products.php`, `promocodes.php`
  - `admin/`: `teams.php`, `managers.php`, `vendors.php`, `users.php`, `contactus.php`

## Verification
- `/opt/lampp/bin/php -l` passed on all 50 files in `api/v1/`.
- Live HTTP integration tests passed against `http://127.0.0.1/dis-support/api/v1/` (public catalog, 401 unauth guard, register, Bearer auth, 403 role guard, ticket create/chat/show/gate_pass/close/CSAT, logout).
