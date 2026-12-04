# UniSwap – System Architecture & Future Scope

**Project:** UniSwap – Student-to-Student Second-Hand Marketplace  
**Institution:** JECRC University, Jaipur  
**Academic Degree:** Bachelor of Computer Applications (BCA) Final Semester Major Project  

---

## 1. System Architecture Overview

UniSwap follows a modular three-tier web architecture built on PHP 8+, MySQL/MariaDB (InnoDB, `utf8mb4`), Bootstrap 5.3, and Vanilla ES6 JavaScript.

```mermaid
flowchart TB
    subgraph Client ["Client Tier (Browser - 360px / 768px / 1280px)"]
        UI["HTML5 + Bootstrap 5.3 + Custom Indigo/Teal CSS"]
        JS["Vanilla ES6 JS (app.js): CSRF Fetch, Toasts, Confirm Modals, 3s/5s Pollers"]
        Libs["Chart.js Analytics & QRCode.js UPI Generator"]
    end

    subgraph Server ["Application Tier (Apache XAMPP / PHP 8.3)"]
        Router["Page Controllers: auth/, student/, products/, chat/, orders/, admin/, *.php"]
        API["JSON APIs: api/search, messages_send/poll, notifications, price_suggest, razorpay_*, report, wishlist"]
        Security["Security Layer: auth.php (Role/Strict Session), csrf.php, serve_file.php (realpath + nosniff)"]
        Domain["Domain Services: price_engine.php (Depreciation + Median Blend), order_service.php (State Machine + FOR UPDATE)"]
        Media["Media & Integrations: GD Thumbnails, PHPMailer / DEV OTP Log, Razorpay HMAC SHA256"]
    end

    subgraph Storage ["Persistence & File Tier"]
        DB[("MySQL 8.0 / MariaDB InnoDB (18 Tables, utf8mb4, FULLTEXT + B-Tree Indexes)")]
        PublicUploads["Public Uploads: uploads/products/, uploads/avatars/"]
        PrivateStorage["Protected Storage (.htaccess + serve_file.php): uploads/id_cards/, uploads/proofs/, logs/"]
    end

    UI <--> Router
    JS <--> API
    Libs <--> UI

    Router --> Security
    API --> Security
    Security --> Domain
    Domain --> Media

    Domain <--> DB
    API <--> DB
    Media --> PublicUploads
    Security <--> PrivateStorage
```

Source diagram: [diagrams/system_architecture.mmd](diagrams/system_architecture.mmd)

### Architectural Highlights
- **Role & Ownership Guards (`includes/auth.php`, `includes/order_service.php`)**: Strict separation between Guest, Unverified Student, Verified Student, and Campus Administrator across web controllers and JSON APIs.
- **Transactional Concurrency Control**: Order placement (`orders/checkout.php`, `api/razorpay_order.php`), Razorpay signature verification (`api/razorpay_verify.php`), and status transitions (`includes/order_service.php`) lock product/order rows using InnoDB `SELECT ... FOR UPDATE` inside database transactions.
- **Private Document Isolation**: Student ID cards (`uploads/id_cards/`) and purchase invoices (`uploads/proofs/`) are denied direct web access via `.htaccess` and streamed only after session, role, and ownership verification through `serve_file.php`.
- **Standalone Mermaid Files**:
  - [ERD (`docs/diagrams/erd.mmd`)](diagrams/erd.mmd)
  - [DFD Level 0 (`docs/diagrams/dfd_level0.mmd`)](diagrams/dfd_level0.mmd)
  - [DFD Level 1 (`docs/diagrams/dfd_level1.mmd`)](diagrams/dfd_level1.mmd)
  - [Use Cases (`docs/diagrams/use_cases.mmd`)](diagrams/use_cases.mmd)
  - [System Architecture (`docs/diagrams/system_architecture.mmd`)](diagrams/system_architecture.mmd)

---

## 2. Future Scope

1. **Automated OCR for Student ID Cards & Invoices**: Integrate Tesseract OCR or a vision API to pre-fill enrollment numbers, purchase dates, and original invoice totals before admin review.
2. **Real-Time WebSocket Chat & Push Notifications**: Upgrade 3-second AJAX polling to WebSockets (Ratchet / Node relay) with Web Push / PWA notifications for instant chat and price-drop alerts.
3. **Production Razorpay Route & Automated Payouts**: Integrate live Razorpay Webhooks and automated split payouts (`Razorpay Route`) so held escrow funds transfer automatically to sellers' verified bank/UPI accounts on delivery confirmation.
4. **Campus Single Sign-On (Google Workspace OAuth)**: Allow one-click sign-in restricted strictly to `@jecrcu.edu.in` domain Google accounts alongside email OTP fallback.
5. **Multi-Campus / Multi-Tenant Support**: Parameterize university branding, meetup hubs, and admin scopes to onboard partner campuses cleanly.
6. **AI Image Quality & Duplicate Fraud Detection**: Detect stock images or duplicate listings via perceptual hashing (`pHash`) and flag suspiciously low/high prices automatically.
7. **Bundle Deals & Move-Out Hostel Packs**: Allow graduating seniors to bundle room kits (table + chair + lamp + mattress) at a combined depreciated valuation.
8. **QR Handover Verification Token**: Generate a single-use handover QR code on the buyer's order page scanned by the seller's device during meetup to confirm physical delivery on campus.
