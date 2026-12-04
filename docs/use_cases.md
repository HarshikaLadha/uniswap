# UniSwap – Use Case Specifications
**Project:** UniSwap – A Student-to-Student Second-Hand Marketplace  
**Institution:** JECRC University, Jaipur  
**Academic Degree:** Bachelor of Computer Applications (BCA) Final Semester Major Project  

---

## 1. Actors in the System

| Actor | Description | Privileges |
|---|---|---|
| **Guest / Visitor** | Any prospective student browsing the site from campus or home. | Browse listings, view prices and depreciation breakdowns, search items. |
| **Unverified Student** | Student registered via email OTP but awaiting ID card review. | Browse, manage profile, submit university ID card for vetting. Cannot list items. |
| **Verified Student** | Student whose institutional ID card has been approved by admin. | List products, upload purchase proofs, chat with peers, checkout, confirm delivery, post reviews. |
| **Campus Administrator** | Designated university proctors or system administrators. | Review ID cards, verify purchase proofs, moderate listings, resolve disputes, configure depreciation rates, export CSV audits. |

---

## 2. Mermaid Use Case Diagram

```mermaid
flowchart LR
    Guest((Guest))
    Student((Verified Student))
    Admin((Administrator))

    subgraph Authentication & Profile
        UC1[UC-01: Register with OTP]
        UC2[UC-02: Sign In / Out]
        UC3[UC-03: Upload Student ID Card]
    end

    subgraph Marketplace & Valuation
        UC4[UC-04: Browse & Live Search]
        UC5[UC-05: Create & Manage Listing]
        UC6[UC-06: Run Price Engine Suggestion]
        UC7[UC-07: Upload Purchase Proof / Bill]
        UC8[UC-08: Add / Remove from Wishlist]
    end

    subgraph Communication & Orders
        UC9[UC-09: Direct Peer Chat 3s Polling]
        UC10[UC-10: Place Order & Select Payment]
        UC11[UC-11: Confirm Handover & Release Escrow]
        UC12[UC-12: Download Printable Invoice]
        UC13[UC-13: Submit Peer Review & Rating]
    end

    subgraph Admin Console
        UC14[UC-14: Review Student ID Queue]
        UC15[UC-15: Moderate Purchase Proofs]
        UC16[UC-16: Configure Category Rates]
        UC17[UC-17: Resolve Disputes & Force Refunds]
        UC18[UC-18: Export Student & Order CSV]
    end

    Guest --> UC1
    Guest --> UC2
    Guest --> UC4

    Student --> UC2
    Student --> UC3
    Student --> UC4
    Student --> UC5
    Student --> UC6
    Student --> UC7
    Student --> UC8
    Student --> UC9
    Student --> UC10
    Student --> UC11
    Student --> UC12
    Student --> UC13

    Admin --> UC2
    Admin --> UC14
    Admin --> UC15
    Admin --> UC16
    Admin --> UC17
    Admin --> UC18
```

---

## 3. Detailed Use Case Specifications

### UC-05: Create & Publish Product Listing
- **Primary Actor:** Verified Student
- **Preconditions:** Student is authenticated and possesses `verification_status = 'verified'`.
- **Trigger:** Student clicks "Sell Item" from navbar or dashboard.
- **Main Success Scenario:**
  1. Student fills in Title, Category, Description, Purchase Year, and Physical Condition.
  2. Student enters Claimed Original Price; system triggers asynchronous AJAX call to `/api/price_suggest.php`.
  3. Price Suggestion Engine calculates compound depreciation and renders the suggested fair value range.
  4. Student enters Asking Price and chooses standard campus meetup location.
  5. Student uploads 1 to 5 product photos (PNG/JPG/WEBP); server creates thumbnails via GD library.
  6. (Optional) Student attaches PDF/Image purchase invoice to claim "Verified Invoice" trust status.
  7. Form submitted with valid CSRF token; record saved to `products` with status `'available'`.
  8. System records activity in `activity_log` and redirects student to the live product page.

### UC-10: Campus Checkout & Escrow Settlement
- **Primary Actor:** Verified Student (Buyer)
- **Preconditions:** Product is active (`status = 'available'`) and seller is not the buyer.
- **Main Success Scenario:**
  1. Buyer clicks "Buy Now" on product view page.
  2. System verifies product availability and displays checkout summary.
  3. Buyer chooses campus meetup zone (e.g. Central Library) and preferred time slot.
  4. Buyer selects payment method:
     - **Razorpay Escrow:** Opens Razorpay modal. Upon signature verification, payment status set to `'held'` in escrow.
     - **Seller UPI QR:** Displays dynamically rendered UPI QR with seller's VPA. Buyer inputs 12-digit UTR number.
     - **Cash on Meetup:** Order status set to `'placed'`.
  5. Order number generated (e.g. `ORD-20261025-XXXX`).
  6. Product status updated to `'reserved'` and seller is notified.
  7. Buyer is redirected to printable invoice.

### UC-11: Handover Confirmation & Ownership Transfer
- **Primary Actor:** Buyer and Seller
- **Preconditions:** Order is in progress and physical inspection occurred at campus meetup point.
- **Main Success Scenario:**
  1. Buyer inspects goods at campus meetup zone.
  2. Buyer clicks "Confirm Delivery Received" in their orders dashboard.
  3. System updates order status to `'completed'`.
  4. If payment was in escrow (`payment_status = 'held'`), status changes to `'paid'`, releasing funds to seller.
  5. Product status updated to `'sold'`.
  6. System writes a record into `product_history` to log multi-cycle campus provenance.
  7. Both parties prompted to submit mutual 1-to-5 star peer reviews.
