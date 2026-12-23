# Golden Stitch & Fabric — Tailor Shop Management System

A complete, production-ready **Men's Tailoring & Stitching Management System** built with **PHP 8+**, **MySQL/MariaDB (PDO)**, **Bootstrap 5**, **Chart.js**, **HTML5/CSS3/JavaScript**, and browser print/PDF functionality.

Designed with an executive **Obsidian Black, Antique Gold & Ivory** interface with full **Dark & Light mode**, offline-bundled vendor assets (`Bootstrap 5.3.3`, `Bootstrap Icons 1.11.3`, `Chart.js 4.4.3`), and responsive mobile navigation.

---

## Key Features

- **Main Admin Dashboard**: Live MySQL KPIs (Total Customers, Total Orders, Pending/Ready/Delivered Suits, Total Revenue, Pending Payments, Today's Orders, Upcoming Deliveries), Chart.js monthly revenue & billing chart, order status doughnut chart, pending & ready suit tables, recent customers & orders, quick action buttons, and atelier hero banner.
- **Customer Management & Unified Records**: Add, edit, safe delete (protects historical billing records), view full customer profile, search by name/phone/customer ID, WhatsApp click-to-chat button, and a dedicated **Search & Records** page with date, customer, and order status filters.
- **Suit Measurement Management**: Full men's tailoring profile form (`Length`, `Shoulder`, `Chest`, `Waist`, `Hip`, `Sleeves`, `Armhole`, `Neck`, `Collar`, `Ban`, `Upper Waist`, `Trouser/Bottom Waist`, `Shalwar`, `Pancha`, `Additional Measurements`, `Special Instructions`). Multiple profiles per customer, configurable unit (`in`/`cm`), duplicate-to-preserve-history on edit, one-click reuse in new orders (AJAX snapshot), and printable cutting sheets.
- **Order Management**: Dedicated pages for **All Orders**, **Pending Suits**, **In Progress Suits**, **Ready Suits**, and **Delivered Suits**. Multi-item suit builder with real-time totals, linked measurement snapshot JSON, clear overdue order highlighting, quick status updater, and transactional advance payment + auto-receipt creation.
- **Payment Management**: Advance, partial, remaining, and full payments with **database UNIQUE `idempotency_key` + `SELECT ... FOR UPDATE`** protection against duplicate submissions and overpayments. Daily & Monthly Collection KPIs, Outstanding Balances queue, and Super Admin payment voiding with required audit reason.
- **Billing & Receipts**: Auto-generated unique receipt numbers, printable luxury **A4** and **80mm Thermal** receipt layouts, Save/Download PDF via browser print dialog, reprint counter tracking, WhatsApp share link, and live totals calculated directly from actual order and payment records.
- **Reports & Analytics**: Daily, Monthly, and Yearly sales reports, Orders, Customer, Payment, and Outstanding Balances tabs with date-range filters, Chart.js sales chart, formula-safe **CSV export**, and printable PDF report view.
- **Notifications**: Live header bell dropdown & sidebar badges for overdue orders, upcoming deliveries (next 3 days), ready suits, today's orders, and pending balances, with optional manual WhatsApp links (never sends automatic messages).
- **Admin Settings, Users & Audit Logs**: Editable business name, tagline, address, phone, WhatsApp, email, currency, prefixes, default measurement unit, payment methods, secure logo upload (PNG/JPG/WebP, MIME + `getimagesize` validated, 2 MB limit), Role-Based Access Control (`Super Admin`, `Manager`, `Staff`), and full Activity Audit Logs.

---

## XAMPP Installation Instructions

1. **Start Apache & MySQL** in XAMPP Control Panel.
   - Project location: `d:\New folder\hello\htdocs\Tailor Shop Management Website`
   - If your active XAMPP Apache serves `C:\xampp\htdocs`, copy this folder there OR run it via PHP's built-in server:
     ```powershell
     & "D:\New folder\hello\php\php.exe" -S 127.0.0.1:8088 -t "D:\New folder\hello\htdocs\Tailor Shop Management Website"
     ```
2. **Import / Migrate the Database**:
   - **Option A (Recommended CLI — safe & idempotent with sample data):**
     ```powershell
     & "D:\New folder\hello\php\php.exe" "D:\New folder\hello\htdocs\Tailor Shop Management Website\database\migrate.php" --with-demo
     ```
     *(Omit `--with-demo` for an empty production database.)*
   - **Option B (phpMyAdmin):** Open `http://localhost/phpmyadmin`, import `database/schema.sql`, then `database/migrations/002_seed_defaults.sql`.
3. **Configure Database Credentials** (if different from default XAMPP `root` / empty password):
   - Edit `config/app.php` or set environment variables `GS_DB_HOST`, `GS_DB_PORT`, `GS_DB_NAME`, `GS_DB_USER`, `GS_DB_PASS`.
4. **Open the App**:
   - Via XAMPP Apache: `http://localhost/Tailor%20Shop%20Management%20Website/`
   - Via PHP built-in server: `http://127.0.0.1:8088/`

---

## Initial Login Accounts

> Change these passwords immediately after first login via **My Profile & Password** or **Admin → Users & Roles**.

| Role | Username | Email | Password |
| :--- | :--- | :--- | :--- |
| Super Admin | `admin` | `admin@goldenstitch.local` | `Admin@12345` |
| Manager | `manager` | `manager@goldenstitch.local` | `Manager@12345` |
| Staff | `staff` | `staff@goldenstitch.local` | `Staff@12345` |

---

## Security Highlights

- **PDO Prepared Statements** (`EMULATE_PREPARES => false`) across every query.
- **CSRF Protection** (`hash_equals`) on every POST mutation.
- **Output Escaping** (`e()` with `ENT_QUOTES | ENT_SUBSTITUTE`) across views.
- **Session Hardening** (`HttpOnly`, `SameSite=Lax`, `use_strict_mode`, session ID regeneration on login, 2-hour idle timeout, brute-force attempt throttling).
- **Password Hashing** with `password_hash(..., PASSWORD_DEFAULT)` / `password_verify()`.
- **Idempotency & Transactions** (`FOR UPDATE` row locks + UNIQUE `idempotency_key`) preventing duplicate payments and overpayments.
- **Secure Logo Uploads** (extension + `finfo` MIME + `getimagesize`, randomized filename, `.htaccess` disables PHP/SVG execution inside `/uploads/`).
- **CSV Formula-Injection Neutralization** in `reports/export.php`.
- **Protected Directories**: `.htaccess` blocks direct web access to `/config`, `/includes`, `/database`, `/logs`, and `.sql/.log/.md/.env` files.

---

## Project Structure

```
/Tailor Shop Management Website
├── admin/          (settings.php, users.php, logs.php)
├── auth/           (login.php, logout.php, profile.php, unauthorized.php)
├── customers/      (index.php, create.php, edit.php, view.php, records.php, delete.php)
├── measurements/   (index.php, create.php, edit.php, history.php, print.php, delete.php)
├── orders/         (index.php, pending.php, in_progress.php, ready.php, delivered.php, create.php, edit.php, view.php, status.php, delete.php, customer_data.php)
├── payments/       (index.php, create.php, outstanding.php, void.php)
├── receipts/       (index.php, generate.php, view.php, print.php)
├── reports/        (index.php, export.php)
├── assets/
│   ├── css/        (app.css, print.css)
│   ├── js/         (app.js, orders.js)
│   ├── images/     (login-hero.jpg, atelier-banner.jpg)
│   └── vendor/     (bootstrap, bootstrap-icons, chartjs — bundled offline)
├── config/         (app.php, database.php)
├── includes/       (bootstrap.php, auth.php, functions.php, header.php, sidebar.php, footer.php, logo.php, notifications_data.php)
├── database/       (schema.sql, migrate.php, migrations/)
├── uploads/logos/
├── logs/
├── index.php
├── dashboard.php
└── README.md
```
