# UniSwap – Comprehensive User & Operational Manual
**Project:** UniSwap – A Student-to-Student Second-Hand Marketplace  
**Institution:** JECRC University, Jaipur  
**Academic Degree:** Bachelor of Computer Applications (BCA) Final Semester Major Project  

---

## 1. Introduction & Overview

UniSwap is a specialized campus marketplace engineered to facilitate the affordable, secure, and circular reuse of academic and living essentials among students at JECRC University, Jaipur. This manual provides step-by-step guidance for students, faculty moderators, and system evaluators.

---

## 2. Student Onboarding & Account Verification

### 2.1 Registration & Email Verification
1. Navigate to the UniSwap homepage and click **"Register"** or **"Join as Student"**.
2. Enter your Full Name, University Email (or personal email), Contact Phone Number, University Enrollment ID, Course (e.g. BCA, B.Tech, MBA), Year, and Hostel or Jaipur Residential Area.
3. Choose a strong password (minimum 8 characters).
4. Click **"Create Student Account"**.
5. A 6-digit cryptographic OTP will be generated. In development/demo mode, the code is logged in `logs/otp.log` and displayed in the session helper alert.
6. Enter the 6-digit code on the verification screen to activate your account.

### 2.2 Submitting Student ID Card for Verification
1. To prevent fraud, only students with verified university credentials can list products or conduct transactions.
2. After logging in, navigate to **Student Portal &rarr; Verification** (`/student/verification.php`).
3. Upload a legible photograph or scan of your official JECRC University Student ID card (JPG, PNG, or WEBP).
4. Submit the verification request. Your account status will transition to `Pending Review`.
5. Once approved by campus administration, a green **"Verified Student"** badge will appear on your profile.

---

## 3. Seller's Guide: Listing & Algorithmic Pricing

### 3.1 Creating a New Product Listing
1. Click **"Sell Item"** in the top navigation bar.
2. Select the appropriate Category (e.g. *Textbooks & Reference*, *Scientific & Engineering Tools*, *Hostel & Dorm Living*).
3. Enter a clear, descriptive Title and detailed item condition notes.
4. Specify the **Purchase Year** and select the physical condition (*Brand New*, *Like New*, *Good*, *Fair*, *Heavily Used*).

### 3.2 Leveraging the Algorithmic Price Engine
1. Enter the original retail price you paid for the item under **Claimed Original Price (₹)**.
2. UniSwap immediately calculates the compound depreciation based on the item's age, category depreciation rate ($r$), and wear multiplier:
   $$P_{\text{base}} = (P_{\text{orig}} \times T_{\text{trust}}) \times (1 - r)^{\text{age}} \times C_{\text{condition}}$$
3. Review the **Recommended Price** and **Fair Price Range** dynamically rendered in the valuation card.
4. Input your desired asking price. The system will display a real-time deal preview (*Great Deal*, *Fair Price*, or *Slightly Overpriced*).

### 3.3 Uploading Product Photos & Original Invoices
1. Select 1 to 6 clear photos of the product. When GD is enabled, the server automatically generates 450x350 thumbnails (falling back gracefully to the original image if GD is disabled). When relisting a previously bought item, existing product photos carry over automatically if left blank.
2. **Optional but Recommended:** Attach your original purchase invoice or store receipt (PDF, JPG, or PNG). Once verified by an administrator, your listing is awarded a green **"Verified price"** badge and a 100% trust score.
3. Select your preferred campus handover point (e.g. *Central Library*, *Student Cafeteria*, *Engineering Block Entrance*).
4. Click **"Publish Listing"**.

---

## 4. Buyer's Guide: Discovery, Negotiation & Checkout

### 4.1 Browsing & Searching Items
1. Use the global search bar on the homepage or browse page to search by keywords (e.g. *"Casio fx-991EX"*, *"Engineering Mechanics"*).
2. Filter by Category, Price Range, Condition, or verified proof status.
3. Click any product card to view multi-photo galleries, seller profiles, price valuation breakdowns, and complete multi-cycle ownership history.

### 4.2 Communicating via Peer Chat
1. On the product page, click **"Chat with Seller"**.
2. Exchange direct messages regarding availability, condition, and meeting times.
3. The chat updates automatically every 3 seconds via background AJAX polling—no page refresh required.

### 4.3 Checkout & Payment Options
When ready to purchase, click **"Buy Now"** to open the secure checkout portal:
- **Option 1: Razorpay Escrow:** Pay securely via Debit/Credit Card, Net Banking, or UPI. The funds are held in platform escrow until you meet the seller and verify the item in person.
- **Option 2: Seller UPI QR:** The system renders the seller's verified UPI QR code. Scan using Google Pay, PhonePe, or Paytm, make payment, and enter the 12-digit bank UTR reference number.
- **Option 3: Cash on Meetup:** Reserve the item on the platform and pay cash directly during physical handover.

---

## 5. Campus Meetup Protocol & Order Completion

### 5.1 Safe Meetup Protocol
To ensure student safety, all handovers must be conducted at designated campus zones:
1. **Central Library Lobby (Ground Floor)**
2. **Student Mess & Cafeteria Courtyard**
3. **Engineering Block A Main Foyer**
4. **Campus Security Reception Gate**

### 5.2 Inspecting Goods & Confirming Delivery
1. Meet the seller at the agreed campus location and time.
2. Inspect the item thoroughly to confirm it matches the listing photos and condition notes.
3. Open **Student Portal &rarr; My Orders**.
4. Click **"Confirm Delivery Received"**.
5. The order status updates to `Completed`, releasing escrow funds to the seller.
6. The product is added to the campus provenance ledger (`product_history`).
7. Click **"Print Invoice"** to download or print your official UniSwap transaction receipt.
8. Leave a 1-to-5 star rating and comment to build campus community trust.

---

## 6. Administrator Operations Guide

University proctors and system evaluators access the restricted Admin Console via `/admin/dashboard.php`:

### 6.1 Reviewing Student ID Cards
1. Open **ID Review Queue** (`/admin/verifications.php`).
2. Click **"Inspect ID"** to view the student's submitted identity card through the secure `serve_file.php` gateway.
3. Verify student enrollment details and click **"Approve Verification"** or **"Reject with Note"**.

### 6.2 Moderating Products & Purchase Proofs
1. Open **Product Moderation** (`/admin/products.php`).
2. Filter listings by *Pending Proof Review*.
3. Click **"View Invoice"** to audit the attached purchase bill.
4. Click **"Approve Proof"** to grant the listing the verified green badge.

### 6.3 Managing Category Depreciation Parameters
1. Open **Category Management** (`/admin/categories.php`) or **Price Parameters** (`/admin/price_reference.php`).
2. Adjust annual depreciation rates ($r$) or add new campus product categories.
3. Utilize the **Live Valuation Simulator** to test algorithmic pricing outputs under various scenarios.

### 6.4 Handling Disputes, Audits & Activity Logs
1. Open **Dispute Reports** (`/admin/reports.php`) to resolve student complaints and take enforcement actions (e.g. removing listings or suspending accounts).
2. Open **Orders & Escrow** (`/admin/orders.php`) to manage transaction disputes or trigger escrow refunds (`Cancel & Refund Escrow`).
3. Click **"Export CSV"** on the Users (`/admin/users.php?export=csv`) or Orders (`/admin/orders.php?export=csv`) pages to download spreadsheets for university record-keeping.
4. Open **Activity Log** (`/admin/activity_log.php`) to review the searchable audit trail of logins, verifications, listing removals, category edits, and CSV exports.
