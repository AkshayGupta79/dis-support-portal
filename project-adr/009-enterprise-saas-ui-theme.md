# ADR-009: Enterprise SaaS UI/UX & Per-Portal Color Identity Polish

- **Date:** 2026-12-20
- **Status:** Implemented & Verified

---

## 1. Centralized Theme & Bloat Removal
- Removed unused `admin/assets/css/apple-glass-workspace.css` and `manager/assets/css/apple-glass-workspace.css`.
- Created [assets/css/dis-theme.css](file:///opt/lampp/htdocs/dis-support/assets/css/dis-theme.css) with solid neutral surfaces (`#f4f6f9` Light / `#0b1120` Dark), elevated `10px`-radius cards (`1px solid #e2e8f0`), **Plus Jakarta Sans** typography with `tabular-nums`, compact `12px 16px` tables, `6px` soft-tint status badges, separated internal vs client/vendor chat bubbles, and `4:3` touch-friendly (`>=44px`) hardware product cards.

## 2. Per-Portal Color Identities & Zero-Flicker Dark Mode
- Added `data-portal="admin|manager|vendor|user"` on `<html>` across all 4 `header.php` and `login.php` files:
  - `admin`: Deep Indigo (`#4f46e5`)
  - `manager`: Royal Purple (`#7c3aed`)
  - `user`: Emerald Teal (`#059669`)
  - `vendor`: Deep Amber (`#d97706`)
- Added zero-flicker `localStorage.getItem('dis_theme')` inline `<head>` script before CSS loads across all 4 `header.php` files and synced `.light-dark-mode` toggles.
- Linked `Plus Jakarta Sans` and `assets/css/dis-theme.css` on [index.php](file:///opt/lampp/htdocs/dis-support/index.php) and [track.php](file:///opt/lampp/htdocs/dis-support/track.php).
