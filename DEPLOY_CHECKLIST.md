# UniSwap – InfinityFree Shared Hosting Deployment Checklist

Target Environment: **InfinityFree** (PHP 8.3, MySQL/MariaDB via vPanel + phpMyAdmin, Apache `.htaccess`, no SSH, no Composer on server).

---

## 1. What to UPLOAD to `/htdocs/`

Upload these folders and files directly into your domain's `/htdocs/` root (so `index.php` sits at `/htdocs/index.php`):

### Folders to Upload
- `admin/` — Admin dashboard, verifications, products, categories, reports, orders, users, price reference, activity log
- `api/` — JSON API endpoints (`search`, `messages_*`, `notifications`, `price_suggest`, `razorpay_*`, `report`, `wishlist_toggle`)
- `assets/` — Custom CSS, JS (`app.js`), demo product thumbnails/avatars
- `auth/` — Registration, OTP verification, login, logout, password reset
- `chat/` — Inbox & 3s polled conversation view
- `config/` — `config.php` (edited with InfinityFree MySQL credentials), `config.example.php`, `db.php`, `.htaccess`
- `includes/` — Core auth, CSRF, helpers, mailer, order service, pricing engine, `.htaccess`
- `logs/` — `.htaccess`, `.gitkeep`, `otp.log`, `error.log`
- `orders/` — Checkout, delivery confirmation, printable invoice, payment success
- `products/` — Browse, create, edit, delete, product detail
- `student/` — Student dashboard, listings, orders, sales, notifications, profile, ID verification, wishlist
- `uploads/` — `.htaccess` plus subdirectories (`avatars/`, `id_cards/`, `products/`, `proofs/`) and their `.htaccess` / `.gitkeep` files
- `vendor/` — Complete pre-installed Composer packages (`phpmailer/phpmailer`, `razorpay/razorpay`, `rmccue/requests`, `autoload.php`)

### Root Files to Upload
- `.htaccess`
- `index.php`
- `403.php`, `404.php`
- `about.php`, `contact.php`, `faq.php`, `privacy.php`, `terms.php`
- `serve_file.php`

---

## 2. What to SKIP (Do NOT Upload)

- `mysql_data/` — Local database binary files (not used on shared hosting; ~large size)
- `database/` — Keep local (`schema.sql`, `seed.sql`, `migrate.php`, `uniswap_export.sql` is imported via phpMyAdmin, not uploaded to web root)
- `docs/` — Academic documentation & Mermaid diagrams (`ERD.md`, `DFD.md`, `diagrams/`, etc.)
- `tests/` — CLI unit test runner (`price_engine_test.php`)
- `composer.json`, `composer.lock` — Dependencies are already pre-bundled inside `vendor/`
- `README.md`, `DEPLOY_CHECKLIST.md`, `implementation_plan_Uniswap`, `.gitignore` — Repository metadata & guides

---

## 3. Step-by-Step InfinityFree Deployment Steps

### Step 1: Create MySQL Database in InfinityFree
1. Log in to **InfinityFree Client Area** → open **Control Panel (vPanel)** → **MySQL Databases**.
2. Create a new database (e.g., `epiz_XXXXXXXX_uniswap`).
3. Note your **MySQL Hostname** (e.g., `sql123.infinityfree.com`), **Database Name**, **Username** (`epiz_XXXXXXXX`), and **vPanel Password**.

### Step 2: Import Database via phpMyAdmin
1. In **vPanel → MySQL Databases**, click **phpMyAdmin** next to your newly created database.
2. Open the **Import** tab, select `database/uniswap_export.sql` from your local computer, and click **Go / Import**.
3. Verify all **18 tables** appear (`users`, `categories`, `products`, `orders`, `activity_log`, etc.).

### Step 3: Edit `config/config.php` Before Uploading
Open `config/config.php` and update the top section with your InfinityFree MySQL details:
```php
define('DEV_MODE', true); // Keep true so OTPs show on screen & logs/otp.log (InfinityFree blocks mail())

define('DB_HOST', 'sqlXXX.infinityfree.com'); // From InfinityFree vPanel
define('DB_PORT', '3306');
define('DB_NAME', 'epiz_XXXXXXXX_uniswap');
define('DB_USER', 'epiz_XXXXXXXX');
define('DB_PASS', 'YOUR_VPANEL_DB_PASSWORD');
```
- **BASE_URL:** Auto-detection in `config/config.php` detects `http://` / `https://` (`HTTP_X_FORWARDED_PROTO` supported) and your subdomain root automatically (`https://yoursite.infinityfreeapp.com`). Only uncomment `define('BASE_URL', ...)` if you use a custom reverse-proxy path.

### Step 4: Upload Files via FTP (FileZilla)
1. Connect to InfinityFree FTP (`ftpupload.net`) using your vPanel FTP username/password.
2. Navigate into `/htdocs/` on the remote server.
3. Upload all **Folders & Root Files** listed in Section 1 directly into `/htdocs/` (ensure hidden dotfiles `.htaccess` are shown and uploaded!).

### Step 5: Verify Permissions & InfinityFree Limits
1. Confirm folders `uploads/`, `uploads/products/`, `uploads/id_cards/`, `uploads/proofs/`, `uploads/avatars/`, and `logs/` have `755` permissions in FileZilla so PHP can save uploads and logs.
2. **File Size Note:** InfinityFree enforces a 10 MB max file limit (UniSwap enforces 5 MB per image/proof, well within limit) and deletes unused `.htaccess` overrides if `php_flag` is present—all `php_flag`, `php_value`, and `Options` directives have already been removed from every `.htaccess` file.
3. **InfinityFree Admin Panel Security Check:**
   - Open `https://your-subdomain.infinityfreeapp.com/` → homepage should render cleanly (`HTTP 200`).
   - Open `https://your-subdomain.infinityfreeapp.com/config/config.php` → must return **403 Forbidden** (`.htaccess`).
   - Open `https://your-subdomain.infinityfreeapp.com/logs/otp.log` → must return **403 Forbidden** (`.htaccess`).
   - Open `https://your-subdomain.infinityfreeapp.com/auth/login.php` and sign in as `admin@uniswap.local` / `Admin@123` (change the admin password in Student Profile / database after first login!).
   - Test student registration: in `DEV_MODE = true`, the 6-digit OTP displays directly in the verification banner without needing PHP `mail()`.
