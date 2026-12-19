# ADR-008: User Panel KYC, Smart AMC Engine, Sub-Query Payments & E-Commerce Storefront

- **Date:** 2026-12-20
- **Status:** Implemented & Syntax Verified

---

## 1. Company vs Direct Users + KYC
- Upgraded [user/register.php](file:///opt/lampp/htdocs/dis-support/user/register.php) and [user/profile.php](file:///opt/lampp/htdocs/dis-support/user/profile.php) with Location (`address`), `reference_name`, `PAN Card` / `Aadhaar` upload (`finfo_file()` MIME check), KYC verification badge, and Company Group shared AMC pool display.

## 2. Smart Ticket Creation & 4-Call / 10-Call AMC Engine
- Created [user/amc_plans.php](file:///opt/lampp/htdocs/dis-support/user/amc_plans.php) for viewing remaining AMC calls (personal + company pool) and purchasing/renewing AMC plans.
- Upgraded [user/ticket_add.php](file:///opt/lampp/htdocs/dis-support/user/ticket_add.php) to check active AMC coverage, display remaining calls live, support `AMC`, `Non-AMC (Yearly)`, `Chargeable`, and `Other (Without Charge)` call types, and compute mode-based Pay-Per-Call charges (`Online`, `Call`, `On-Site`).

## 3. Transparent Ticket Tracking & Sub-Query Online Payments
- Upgraded [user/ticket_history.php](file:///opt/lampp/htdocs/dis-support/user/ticket_history.php) with clear status badges (`New`, `Pending`, `Active`, `Field Visit`, `Completed`), `ticket_queries` display, online Payment Gateway checkout for `pending_payment` queries, and AMC call auto-deduction on ticket closure.

## 4. Hardware E-Commerce Storefront
- Created [user/cart.php](file:///opt/lampp/htdocs/dis-support/user/cart.php) and [user/orders.php](file:///opt/lampp/htdocs/dis-support/user/orders.php), and added `Buy Now` / `Add to Cart` buttons in [user/product.php](file:///opt/lampp/htdocs/dis-support/user/product.php) and [index.php](file:///opt/lampp/htdocs/dis-support/index.php) with automatic stock deduction, `activity_logs`, and Email + WhatsApp confirmations.
- Linked `Shopping Cart`, `My Orders`, and `AMC Plans` in [user/header.php](file:///opt/lampp/htdocs/dis-support/user/header.php).
