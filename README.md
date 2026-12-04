# UniSwap – Campus Second-Hand Marketplace

> **BCA Final-Semester Major Project · Academic Year 2025–2026**  
> **Faculty of IT & Computer Applications · JECRC University, Jaipur, Rajasthan**

[![PHP Version](https://img.shields.io/badge/PHP-8.0%2B-777bb4.svg?style=flat-square&logo=php&logoColor=white)](https://www.php.net/)
[![Database](https://img.shields.io/badge/Database-MySQL%208.0%20%2F%20MariaDB-4479a1.svg?style=flat-square&logo=mysql&logoColor=white)](https://www.mysql.com/)
[![Frontend](https://img.shields.io/badge/Frontend-Bootstrap%205.3%20%2B%20Vanilla%20ES6-7952b3.svg?style=flat-square&logo=bootstrap&logoColor=white)](https://getbootstrap.com/)
[![Security](https://img.shields.io/badge/Security-CSRF%20%2B%20PDO%20Prepared%20Statements-15803d.svg?style=flat-square)](https://owasp.org/)

---

## 1. Project Overview

**UniSwap** is a full-stack campus marketplace built specifically for verified students at **JECRC University, Jaipur**. It promotes a circular student economy by enabling peers to buy and sell textbooks, bicycles, electronics, hostel appliances, and study essentials safely inside designated campus zones with algorithmic fair-price transparency and escrow protection.

---

## 2. Complete Feature List

- **Authentication & Campus Identity Verification**:
  - Multi-field student registration, 6-digit OTP email verification (SMTP via PHPMailer or instant `DEV_MODE` alert + `logs/otp.log`), login brute-force lockout, password reset, and `session.use_strict_mode` + session ID regeneration.
  - Student ID card upload stored in protected `uploads/id_cards/` with Apache `.htaccess` deny rules and authenticated streaming via `serve_file.php`.
- **Proprietary Algorithmic Price Transparency Engine (`includes/price_engine.php`)**:
  - Computes fair recommended price and ±12% band using category depreciation rate ($r$), item age, condition multipliers, verified-invoice trust factor ($1.0$ vs $0.8$), and comparable sold-item median blending (`60/40`).
  - Automatic price-mismatch warning banner when declared retail value exceeds verified ownership history by >30%.
- **Listings, Multi-Image Upload & Provenance Ledger**:
  - Drag-and-drop multi-photo upload (up to 6 images) with GD thumbnails (`450x350` max, graceful original fallback if GD is absent) and optional purchase bill/invoice PDF/image proof.
  - Complete ownership ledger (`product_history`) and one-click **Relist** carry-over (history, verified proof, and images) strictly restricted to verified buyers of completed orders.
- **Live Discovery, Wishlist & Notifications**:
  - Debounced AJAX search (`/api/search.php`) using MySQL `FULLTEXT` + category, price range, condition, verified seller, and verified proof filters.
  - Wishlist toggle with automatic price-drop notifications when sellers lower prices, plus polled notification bell and unread chat counter.
- **Direct 1:1 Campus Chat**:
  - Per-product `(product_id, buyer_id)` conversations, quick-reply chips, 3-second AJAX polling (pauses when tab is hidden), read receipts, 1000-character limit, and 15 msg/min rate limiting.
- **Tri-Modal Checkout & Order State Machine (`includes/order_service.php`)**:
  - Atomic `SELECT ... FOR UPDATE` row locking prevents concurrent double reservations.
  - **Razorpay Test Mode Escrow** (server-side price & HMAC SHA256 verification), **Seller Direct UPI QR** (dynamic `upi://pay` link + QR + 12-digit UTR), and **Cash on Meetup**.
  - State machine transitions (`placed` → `seller_confirmed` → `completed`, `cancelled`, `disputed`), mutual 1–5 star reviews, and printable A4 handover invoices (`orders/invoice.php`).
- **Student & Admin Dashboards + Governance**:
  - Student dashboard (`student/dashboard.php`) with 6 stat cards, 2 Chart.js graphs, recent activity, quick actions, and verification status banner.
  - Admin console (`admin/dashboard.php`) with live KPIs, pending action queue banner, 4 Chart.js graphs, user management & inspection, category CRUD with delete-lock on active products, listing/proof/report moderation, escrow refund overrides, formula-safe CSV exports, and searchable `activity_log`.
- **Static & Legal Pages**: `about.php`, `contact.php` (stored to `contact_messages` + admin email in non-DEV mode), `faq.php`, `terms.php`, and `privacy.php`.

---

## 3. Prerequisites

1. **XAMPP** (recommended on Windows) or standalone **PHP 8.0+** (`8.3` tested) with extensions:
   - `pdo_mysql`, `mysqli`, `mbstring`, `fileinfo`, `openssl`, `curl`
   - `gd` (recommended for automatic product thumbnail generation)
2. **MySQL 8.0+** or **MariaDB 10.4+** (bundled with XAMPP on port `3306`).
3. **Composer** (optional/recommended for installing `phpmailer/phpmailer` and `razorpay/razorpay` when running in live SMTP/Gateway mode).
4. **Modern Web Browser** (Google Chrome, Microsoft Edge, or Firefox).

---

## 4. Setup & Installation (Fresh Clone to Working App)

### Step 1: Clone / Extract Repository
Place the project folder either in XAMPP's web root or any local directory:
- **XAMPP Apache path:** `C:\xampp\htdocs\uniswap`
- **Standalone CLI path:** `C:\Users\<YourUser>\Uniswap`

Ensure the following directories exist and are writable by PHP:
`uploads/products`, `uploads/proofs`, `uploads/id_cards`, `uploads/avatars`, `logs`.

### Step 2: Install PHP Dependencies via Composer (Recommended)
Run inside the project root if Composer is installed:
```bash
composer install
```
*(Dependencies in `composer.json`: `phpmailer/phpmailer` `^6.8` and `razorpay/razorpay` `^2.9`. In local `DEV_MODE`, UniSwap also functions without `vendor/` by logging OTPs to `logs/otp.log` and using server-signed HMAC Razorpay test-mode verification.)*

### Step 3: Start XAMPP & Enable GD Extension
1. Open **XAMPP Control Panel** and start **MySQL** (port `3306`) and **Apache** (if using `http://localhost/uniswap`).
2. *(Recommended)* Open `C:\xampp\php\php.ini`, uncomment `extension=gd`, and restart Apache so `create_thumbnail()` compresses uploaded images automatically.

### Step 4: Create Database & Import Schema + Seed Data
Option A — Using MySQL CLI (`C:\xampp\mysql\bin\mysql.exe` on Windows XAMPP):
```bash
mysql -h 127.0.0.1 -P 3306 -u root -e "CREATE DATABASE IF NOT EXISTS uniswap CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -h 127.0.0.1 -P 3306 -u root --default-character-set=utf8mb4 uniswap < database/schema.sql
mysql -h 127.0.0.1 -P 3306 -u root --default-character-set=utf8mb4 uniswap < database/seed.sql
```

Option B — Using phpMyAdmin (`http://localhost/phpmyadmin`):
1. Create a database named `uniswap` with collation `utf8mb4_unicode_ci`.
2. Import `database/schema.sql` (creates all **18** normalized tables & indexes).
3. Import `database/seed.sql` (loads admin, 5 student accounts, 10 categories, 26 products, proofs, history, orders, and reviews).

Option C — Automated CLI Migrator:
```bash
php database/migrate.php
```

### Step 5: Configure `config/config.php`
Copy `config/config.example.php` to `config/config.php` and verify database & environment settings:
```php
define('DEV_MODE', true); // true = shows OTPs on screen & logs/otp.log; false = SMTP email

define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306');
define('DB_NAME', 'uniswap');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');
```
*(Tip: If serving via XAMPP subfolder `http://localhost/uniswap`, leave `BASE_URL` auto-detection intact in `config/config.php` or define `BASE_URL` explicitly if running behind a custom virtual host.)*

### Step 6: Razorpay Test Mode Setup
UniSwap ships pre-configured for local test checkout in `config/config.php`:
```php
define('RAZORPAY_KEY_ID', 'rzp_test_JuDemoKey1029');
define('RAZORPAY_KEY_SECRET', 'JuDemoSecretKey983710');
define('RAZORPAY_CURRENCY', 'INR');
```
- With `DEV_MODE = true` and the built-in demo key above, `api/razorpay_order.php` creates a server-side order and signs a test payment payload with HMAC SHA256 (`hash_hmac('sha256', order_id . '|' . payment_id, RAZORPAY_KEY_SECRET)`), which `api/razorpay_verify.php` verifies strictly before marking the payment `held` in escrow.
- To test against your own **Razorpay Sandbox** account, replace `RAZORPAY_KEY_ID` and `RAZORPAY_KEY_SECRET` with keys from the Razorpay Test Dashboard; Checkout.js will launch automatically with your key.

### Step 7: Launch the Application
- **Via XAMPP Apache:** Open `http://localhost/uniswap`
- **Via PHP Built-in Server (with GD enabled):**
  ```bash
  C:\xampp\php\php.exe -d extension=gd -S localhost:8000 -t .
  ```
  Then open `http://localhost:8000`.
  *(Note: PHP's built-in development server does not parse Apache `.htaccess` files; use XAMPP Apache in production-like setups to enforce directory-level `.htaccess` blocks on `uploads/id_cards/`, `uploads/proofs/`, `logs/`, and `config/`.)*

---

## 5. Pre-Seeded Demo Credentials

### Platform Administrator
- **Email:** `admin@uniswap.local`
- **Password:** `Admin@123`

### Demo Students (`database/seed.sql`)
All seeded student accounts use password: **`Student@123`**

| Name | Email | University ID | Course & Year | ID Verification Status |
|---|---|---|---|---|
| **Aarav Sharma** | `aarav.sharma@jecrcu.edu.in` | `JU-2023-BCA-042` | BCA · 3rd Year | Verified |
| **Priya Patel** | `priya.patel@jecrcu.edu.in` | `JU-2023-BTECH-115` | B.Tech CSE · 3rd Year | Verified |
| **Rohan Verma** | `rohan.verma@jecrcu.edu.in` | `JU-2024-BBA-089` | BBA · 2nd Year | Verified |
| **Ananya Gupta** | `ananya.gupta@jecrcu.edu.in` | `JU-2022-MCA-014` | MCA · Final Year | Verified |
| **Vikram Singh** | `vikram.singh@jecrcu.edu.in` | `JU-2025-BCA-102` | BCA · 1st Year | Pending Review |

---

## 6. Algorithmic Price Transparency Formula

$$P_{\text{base}} = (P_{\text{original}} \times T_{\text{trust}}) \times (1 - r)^{\text{age}} \times C_{\text{condition}}$$

- $T_{\text{trust}}$: `1.00` (admin-verified purchase proof) or `0.80` (unverified claim).
- $r$: Category annual depreciation rate (`0.15`–`0.30`).
- $C_{\text{condition}}$: `0.95` (New), `0.85` (Like New), `0.70` (Good), `0.55` (Fair), `0.40` (Poor).
- Comparable blending (when $\ge 3$ sold campus comparables exist): $P_{\text{final}} = 0.60 \times P_{\text{base}} + 0.40 \times M_{\text{median}}$, with fair range $[0.88 \cdot P_{\text{final}},\, 1.12 \cdot P_{\text{final}}]$.

---

## 7. Documentation & Mermaid Diagrams (`/docs`)

- [System Architecture & Future Scope](docs/architecture.md) · ([architecture .mmd](docs/diagrams/system_architecture.mmd))
- [Entity-Relationship Diagram (18 Tables)](docs/ERD.md) · ([erd.mmd](docs/diagrams/erd.mmd))
- [Data Flow Diagrams (Level 0 & Level 1)](docs/DFD.md) · ([dfd_level0.mmd](docs/diagrams/dfd_level0.mmd) · [dfd_level1.mmd](docs/diagrams/dfd_level1.mmd))
- [Use Case Specifications](docs/use_cases.md) · ([use_cases.mmd](docs/diagrams/use_cases.mmd))
- [Test Cases Matrix (45 Cases)](docs/test_cases.md)
- [Student & Admin User Manual](docs/user_manual.md)

---

## 8. Future Scope

1. **Automated OCR for Student ID Cards & Bills** to pre-extract enrollment IDs and retail totals before admin review.
2. **WebSocket Real-Time Chat & Web Push Notifications** replacing 3-second/5-second polling.
3. **Production Razorpay Route Automated Seller Payouts** triggered directly on buyer delivery confirmation.
4. **University Google Workspace OAuth (`@jecrcu.edu.in`)** one-click login alongside OTP fallback.
5. **Single-Use Campus Meetup QR Handover Token** scanned in-person to verify physical delivery.
6. **Multi-Campus Configuration** and **Move-Out Hostel Bundle Listings**.
