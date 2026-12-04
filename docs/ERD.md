# UniSwap – Entity Relationship Diagram (ERD)
**Project:** UniSwap – A Student-to-Student Second-Hand Marketplace  
**Institution:** JECRC University, Jaipur  
**Academic Degree:** Bachelor of Computer Applications (BCA) Final Semester Major Project  
**Database Engine:** MariaDB 10.4+ / MySQL 8.0+ (InnoDB, UTF8mb4)

---

## 1. Complete Mermaid Entity-Relationship Diagram

```mermaid
erDiagram
    USERS ||--o{ EMAIL_OTPS : "requests"
    USERS ||--o{ STUDENT_VERIFICATIONS : "submits"
    USERS ||--o{ PRODUCTS : "sells"
    USERS ||--o{ CONVERSATIONS : "participates_as_buyer"
    USERS ||--o{ CONVERSATIONS : "participates_as_seller"
    USERS ||--o{ MESSAGES : "sends"
    USERS ||--o{ ORDERS : "places_as_buyer"
    USERS ||--o{ ORDERS : "fulfills_as_seller"
    USERS ||--o{ REVIEWS : "writes_as_reviewer"
    USERS ||--o{ REVIEWS : "receives_as_reviewee"
    USERS ||--o{ WISHLISTS : "saves"
    USERS ||--o{ REPORTS : "files_as_reporter"
    USERS ||--o{ NOTIFICATIONS : "receives"
    USERS ||--o{ ACTIVITY_LOG : "triggers"
    USERS ||--o{ CONTACT_MESSAGES : "submits"

    CATEGORIES ||--o{ PRODUCTS : "classifies"

    PRODUCTS ||--o{ PRODUCT_IMAGES : "has"
    PRODUCTS ||--o{ PURCHASE_PROOFS : "backed_by"
    PRODUCTS ||--o{ PRODUCT_HISTORY : "transfers_ownership"
    PRODUCTS ||--o{ CONVERSATIONS : "inquired_about"
    PRODUCTS ||--o{ ORDERS : "transacted_in"
    PRODUCTS ||--o{ WISHLISTS : "saved_in"
    PRODUCTS ||--o{ REPORTS : "reported_in"

    ORDERS ||--|| PAYMENTS : "paid_through"
    ORDERS ||--o{ REVIEWS : "reviewed_under"

    PURCHASE_PROOFS ||--o{ PRODUCT_HISTORY : "validates"
    CONVERSATIONS ||--o{ MESSAGES : "contains"

    USERS {
        int id PK
        varchar full_name
        varchar email UK
        varchar phone
        varchar password_hash
        enum role
        varchar university_id_no
        varchar course
        varchar year
        varchar hostel_or_area
        varchar city
        varchar avatar
        tinyint email_verified
        enum verification_status
        tinyint is_blocked
        varchar upi_id
        timestamp created_at
        timestamp updated_at
    }

    EMAIL_OTPS {
        int id PK
        int user_id FK
        varchar otp_hash
        enum purpose
        datetime expires_at
        int attempts
        tinyint used
        timestamp created_at
    }

    STUDENT_VERIFICATIONS {
        int id PK
        int user_id FK
        varchar id_card_image
        varchar university_email
        enum status
        text admin_note
        int reviewed_by FK
        datetime reviewed_at
        timestamp created_at
    }

    CATEGORIES {
        int id PK
        varchar name
        varchar slug UK
        varchar icon
        decimal depreciation_rate_per_year
        text description
        timestamp created_at
    }

    PRODUCTS {
        int id PK
        int seller_id FK
        int category_id FK
        varchar title
        text description
        decimal price
        decimal claimed_original_price
        enum original_price_status
        int purchase_year
        enum condition
        varchar campus_location
        varchar city
        enum status
        int views
        timestamp created_at
        timestamp updated_at
    }

    PRODUCT_IMAGES {
        int id PK
        int product_id FK
        varchar image_path
        varchar thumbnail_path
        tinyint is_primary
        int sort_order
        timestamp created_at
    }

    PURCHASE_PROOFS {
        int id PK
        int product_id FK
        varchar file_path
        enum proof_type
        tinyint verified_by_admin
        text admin_note
        int reviewed_by FK
        datetime reviewed_at
        timestamp created_at
    }

    PRODUCT_HISTORY {
        int id PK
        int product_id FK
        int from_user_id FK
        int to_user_id FK
        decimal sale_price
        enum source
        int proof_id FK
        timestamp recorded_at
    }

    CONVERSATIONS {
        int id PK
        int product_id FK
        int buyer_id FK
        int seller_id FK
        timestamp created_at
    }

    MESSAGES {
        int id PK
        int conversation_id FK
        int sender_id FK
        text body
        tinyint is_read
        timestamp created_at
    }

    ORDERS {
        int id PK
        varchar order_number UK
        int product_id FK
        int buyer_id FK
        int seller_id FK
        decimal amount
        enum payment_method
        enum payment_status
        enum order_status
        varchar meetup_location
        varchar meetup_time
        varchar utr_number
        datetime buyer_confirmed_at
        datetime seller_confirmed_at
        timestamp created_at
        datetime completed_at
    }

    PAYMENTS {
        int id PK
        int order_id FK
        enum gateway
        varchar gateway_order_id
        varchar gateway_payment_id
        varchar gateway_signature
        decimal amount
        varchar status
        longtext raw_response
        timestamp created_at
    }

    REVIEWS {
        int id PK
        int order_id FK
        int reviewer_id FK
        int reviewee_id FK
        tinyint rating
        text comment
        timestamp created_at
    }

    WISHLISTS {
        int user_id PK,FK
        int product_id PK,FK
        timestamp created_at
    }

    REPORTS {
        int id PK
        int reporter_id FK
        int product_id FK
        int user_id FK
        varchar reason
        text details
        enum status
        text admin_notes
        timestamp created_at
    }

    NOTIFICATIONS {
        int id PK
        int user_id FK
        varchar type
        varchar message
        varchar link
        tinyint is_read
        timestamp created_at
    }

    ACTIVITY_LOG {
        int id PK
        int user_id FK
        varchar action
        varchar ip
        varchar user_agent
        timestamp created_at
    }

    CONTACT_MESSAGES {
        int id PK
        int user_id FK
        varchar name
        varchar email
        varchar subject
        text message
        timestamp created_at
    }
```

---

## 2. Relational Schema Data Dictionary

| # | Table Name | Purpose | Primary Key | Key Foreign Relationships | Normal Form |
|---|---|---|---|---|---|
| 1 | `users` | Stores accounts, academic profiles, student verification statuses, and role access. | `id` | None | 3NF |
| 2 | `email_otps` | Manages 6-digit cryptographic verification codes with TTL expiry. | `id` | `user_id` &rarr; `users(id)` | 3NF |
| 3 | `student_verifications` | Stores physical student ID card uploads and admin review queues. | `id` | `user_id` &rarr; `users(id)`, `reviewed_by` &rarr; `users(id)` | 3NF |
| 4 | `categories` | Product classification and baseline annual depreciation rates ($r$). | `id` | None (referenced by `products`) | 3NF |
| 5 | `products` | Core marketplace listings with condition, campus location, and asking price. | `id` | `seller_id` &rarr; `users(id)`, `category_id` &rarr; `categories(id)` | 3NF |
| 6 | `product_images` | Multi-image storage with GD-generated thumbnail references. | `id` | `product_id` &rarr; `products(id)` | 3NF |
| 7 | `purchase_proofs` | Original bills/invoices verifying authentic retail purchase values. | `id` | `product_id` &rarr; `products(id)`, `reviewed_by` &rarr; `users(id)` | 3NF |
| 8 | `product_history` | Campus provenance tracking multi-cycle student ownership transitions. | `id` | `product_id`, `from_user_id`, `to_user_id`, `proof_id` | 3NF |
| 9 | `conversations` | Unique peer messaging channels tied to specific listings. | `id` | `product_id`, `buyer_id`, `seller_id` | 3NF |
| 10 | `messages` | Polled campus chat messages with read status. | `id` | `conversation_id`, `sender_id` | 3NF |
| 11 | `orders` | Transaction ledger recording meetup points, payment states, and completion. | `id` | `product_id`, `buyer_id`, `seller_id` | 3NF |
| 12 | `payments` | Audit trail for Razorpay escrow and UPI UTR references. | `id` | `order_id` &rarr; `orders(id)` | 3NF |
| 13 | `reviews` | Bidirectional 1-to-5 star peer feedback for campus transactions. | `id` | `order_id`, `reviewer_id`, `reviewee_id` | 3NF |
| 14 | `wishlists` | Composite key junction table bookmarking favorite listings. | `(user_id, product_id)` | `user_id`, `product_id` | 3NF |
| 15 | `reports` | Dispute and content moderation review records. | `id` | `reporter_id`, `product_id`, `user_id` | 3NF |
| 16 | `notifications` | Internal real-time activity and state transition alerts. | `id` | `user_id` &rarr; `users(id)` | 3NF |
| 17 | `activity_log` | Security audit trail recording IP address, User-Agent, and action timestamps. | `id` | `user_id` &rarr; `users(id)` | 3NF |
| 18 | `contact_messages` | Stores campus support desk inquiries submitted via `contact.php`. | `id` | `user_id` &rarr; `users(id)` | 3NF |
