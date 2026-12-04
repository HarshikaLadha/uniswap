# UniSwap – Data Flow Diagrams (DFD)
**Project:** UniSwap – A Student-to-Student Second-Hand Marketplace  
**Institution:** JECRC University, Jaipur  
**Academic Degree:** Bachelor of Computer Applications (BCA) Final Semester Major Project  

---

## 1. DFD Level 0 – Context Diagram

The Context Diagram portrays the boundaries of the UniSwap system, its primary external entities, and high-level information exchanges.

```mermaid
flowchart TD
    subgraph External Entities
        Student["Verified Student (Buyer / Seller)"]
        Admin["Campus Administrator"]
        Razorpay["Payment Gateway (Razorpay SDK)"]
        SMTP["Email Subsystem (PHPMailer / OTP Logger)"]
    end

    System(("UniSwap System<br/>(Student-to-Student Marketplace)"))

    %% Student flows
    Student -->|"Registration Data, ID Card, Proofs"| System
    Student -->|"Product Listings, Condition, Asking Price"| System
    Student -->|"Negotiation Messages, Order Placement, UTR Number"| System
    Student -->|"Delivery Confirmation, Peer Reviews"| System

    System -->|"OTP Codes, Verification Badges, Status Alerts"| Student
    System -->|"Suggested Price Range, Market Valuation Tags"| Student
    System -->|"Search Results, Real-Time Chat, Printable Invoice"| Student

    %% Admin flows
    Admin -->|"ID Approvals, Proof Validations, Category Depreciation Rates"| System
    Admin -->|"Dispute Overrides, User Bans, Escrow Releases"| System

    System -->|"Verification Queue, Dispute Flags, Analytics, CSV Reports"| Admin

    %% Third-party integrations
    System -->|"Order Creation, Capture Tokens"| Razorpay
    Razorpay -->|"Payment Signature Verification, Webhook Status"| System

    System -->|"Verification OTPs, Status Notifications"| SMTP
```

---

## 2. DFD Level 1 – Detailed Functional Decomposition

Level 1 breaks down the core processes into modular subsystems and data repositories.

```mermaid
flowchart TD
    subgraph Data Stores
        D1[("D1: Users & Verification Store")]
        D2[("D2: Products & Proofs Store")]
        D3[("D3: Chat & Messaging Store")]
        D4[("D4: Orders & Payments Store")]
        D5[("D5: History & Reviews Store")]
        D6[("D6: Moderation & Audit Store")]
    end

    %% Process 1: Auth & Verification
    subgraph P1 ["1.0 Authentication & Verification"]
        p1_1["1.1 Register & Send OTP"]
        p1_2["1.2 Verify OTP & Login"]
        p1_3["1.3 Student ID Upload & Admin Review"]
    end

    %% Process 2: Product & Price Engine
    subgraph P2 ["2.0 Product Listing & Valuation"]
        p2_1["2.1 Form Validation & Image Upload"]
        p2_2["2.2 GD Thumbnail Generation"]
        p2_3["2.3 Algorithmic Price Engine"]
        p2_4["2.4 Purchase Proof Verification"]
    end

    %% Process 3: Search & Discovery
    subgraph P3 ["3.0 Search & Marketplace"]
        p3_1["3.1 Fulltext Search & Filters"]
        p3_2["3.2 Wishlist Management"]
    end

    %% Process 4: Peer Chat
    subgraph P4 ["4.0 Direct Peer Messaging"]
        p4_1["4.1 Conversation Initiation"]
        p4_2["4.2 3-Second Message Polling"]
    end

    %% Process 5: Order & Escrow
    subgraph P5 ["5.0 Orders & Payment Settlement"]
        p5_1["5.1 Checkout (Razorpay / UPI / Cash)"]
        p5_2["5.2 Campus Meetup Handover"]
        p5_3["5.3 Delivery Confirm & Escrow Release"]
    end

    %% Process 6: Provenance & Governance
    subgraph P6 ["6.0 Provenance, Reviews & Moderation"]
        p6_1["6.1 Provenance Ownership Ledger"]
        p6_2["6.2 Mutual Peer Reviews"]
        p6_3["6.3 Dispute Reports & Audit Log"]
    end

    %% Connections
    p1_1 --> D1
    p1_2 <--> D1
    p1_3 <--> D1

    p2_1 --> D2
    p2_2 --> D2
    p2_3 <--> D2
    p2_3 <--> D5
    p2_4 <--> D2

    p3_1 <--> D2
    p3_2 <--> D2

    p4_1 <--> D3
    p4_2 <--> D3

    p5_1 --> D4
    p5_2 <--> D4
    p5_3 <--> D4
    p5_3 --> D5

    p6_1 --> D5
    p6_2 --> D5
    p6_3 --> D6
```

---

## 3. Data Dictionary for Process Flows

1. **Registration & Verification Flow:**  
   $Student \rightarrow Registration \rightarrow OTP \rightarrow DB \rightarrow AdminReview \rightarrow VerifiedBadge$.
2. **Algorithmic Valuation Flow:**  
   $OriginalPrice + PurchaseYear + Category(r) + Condition + ProofTrust \rightarrow BasePrice \xrightarrow{Blend} ComparableMedian \rightarrow FairPriceRange$.
3. **Escrow Checkout Flow:**  
   $BuyerOrder \rightarrow PaymentGateway \rightarrow HeldInEscrow \rightarrow CampusMeetup \rightarrow ConfirmReceipt \rightarrow ReleaseToSeller$.
4. **Ownership Provenance Flow:**  
   $CompletedTransaction \rightarrow ProductHistory \rightarrow CycleIncremented \rightarrow ProvenanceTimelineUpdated$.
