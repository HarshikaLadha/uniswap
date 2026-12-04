<?php
/**
 * UniSwap - About Platform & Academic Project
 * JECRC University, Jaipur - BCA Final-Semester Major Project
 */

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

$pageTitle = 'About UniSwap - Campus Marketplace';
require_once __DIR__ . '/includes/header.php';
?>

<!-- Hero Banner -->
<section class="py-5" style="background: linear-gradient(135deg, var(--primary-900) 0%, var(--primary-700) 100%); color: white;">
    <div class="container-xl py-4">
        <div class="row align-items-center g-4">
            <div class="col-lg-8">
                <span class="badge bg-warning text-dark px-3 py-2 fw-bold text-uppercase tracking-wider mb-3">
                    <i class="bi bi-mortarboard-fill me-1"></i> Academic Major Project · BCA Final Year
                </span>
                <h1 class="display-5 fw-extrabold mb-3">Pioneering a Circular, Trustworthy Campus Economy</h1>
                <p class="lead text-light opacity-90 mb-4" style="max-width: 680px;">
                    UniSwap is an end-to-end second-hand marketplace engineered specifically for the university ecosystem at JECRC University, Jaipur. We eliminate exploitative scalping, unverified sellers, and unsafe transactions through algorithmic pricing and university ID verification.
                </p>
                <div class="d-flex gap-3 flex-wrap">
                    <a href="<?= url('products/browse.php') ?>" class="btn btn-warning btn-lg fw-bold px-4">
                        <i class="bi bi-compass me-1"></i> Explore Marketplace
                    </a>
                    <a href="<?= url('auth/register.php') ?>" class="btn btn-outline-light btn-lg px-4">
                        <i class="bi bi-person-plus me-1"></i> Join as Student
                    </a>
                </div>
            </div>
            <div class="col-lg-4 text-center">
                <div class="card bg-white text-dark border-0 shadow-lg p-4 rounded-4">
                    <div class="brand-icon-box mx-auto mb-3" style="width:70px; height:70px; font-size:2.2rem; background: #e0e7ff; color: var(--primary-700);">
                        <i class="bi bi-arrow-repeat"></i>
                    </div>
                    <h5 class="fw-bold mb-1">UniSwap Jaipur</h5>
                    <p class="text-secondary small mb-3">JECRC University Campus Edition</p>
                    <div class="p-3 bg-light rounded text-start small">
                        <div class="d-flex justify-content-between py-1 border-bottom">
                            <span class="text-muted">Target Institution:</span>
                            <strong class="text-dark">JECRC University</strong>
                        </div>
                        <div class="d-flex justify-content-between py-1 border-bottom">
                            <span class="text-muted">Degree / Course:</span>
                            <strong class="text-dark">BCA Final Semester</strong>
                        </div>
                        <div class="d-flex justify-content-between py-1">
                            <span class="text-muted">Specialization:</span>
                            <strong class="text-dark">Full-Stack Web Dev</strong>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Core Pillars -->
<section class="py-5 bg-white">
    <div class="container-xl py-3">
        <div class="text-center mb-5">
            <span class="text-primary fw-bold text-uppercase small tracking-wider">Engineered for Trust</span>
            <h2 class="fw-extrabold text-dark mt-1">Four Fundamental Pillars of UniSwap</h2>
            <p class="text-secondary" style="max-width: 600px; margin: auto;">
                Unlike generic classified portals where anyone can post fake listings, UniSwap is tailored with academic safety controls.
            </p>
        </div>

        <div class="row g-4">
            <div class="col-md-6 col-lg-3">
                <div class="card card-uniswap border-0 shadow-sm p-4 h-100 hover-lift text-center">
                    <div class="brand-icon-box mx-auto mb-3" style="width: 56px; height: 56px; font-size: 1.5rem; background:#e0e7ff; color: var(--primary-700);">
                        <i class="bi bi-patch-check-fill"></i>
                    </div>
                    <h5 class="fw-bold text-dark mb-2">Student Verification</h5>
                    <p class="text-secondary small mb-0">
                        Every student must verify their email with an OTP and submit their institutional ID card for administrator vetting before listing.
                    </p>
                </div>
            </div>

            <div class="col-md-6 col-lg-3">
                <div class="card card-uniswap border-0 shadow-sm p-4 h-100 hover-lift text-center">
                    <div class="brand-icon-box mx-auto mb-3" style="width: 56px; height: 56px; font-size: 1.5rem; background:#fef3c7; color: #b45309;">
                        <i class="bi bi-calculator-fill"></i>
                    </div>
                    <h5 class="fw-bold text-dark mb-2">Algorithmic Valuation</h5>
                    <p class="text-secondary small mb-0">
                        Our proprietary Price Suggestion Engine applies compound depreciation, proof verification, and condition multipliers to prevent scalping.
                    </p>
                </div>
            </div>

            <div class="col-md-6 col-lg-3">
                <div class="card card-uniswap border-0 shadow-sm p-4 h-100 hover-lift text-center">
                    <div class="brand-icon-box mx-auto mb-3" style="width: 56px; height: 56px; font-size: 1.5rem; background:#dcfce7; color: #15803d;">
                        <i class="bi bi-shield-lock-fill"></i>
                    </div>
                    <h5 class="fw-bold text-dark mb-2">Secure Escrow & UPI</h5>
                    <p class="text-secondary small mb-0">
                        Funds can be held in escrow via Razorpay until physical inspection is confirmed on campus, or paid directly with student UPI QR codes.
                    </p>
                </div>
            </div>

            <div class="col-md-6 col-lg-3">
                <div class="card card-uniswap border-0 shadow-sm p-4 h-100 hover-lift text-center">
                    <div class="brand-icon-box mx-auto mb-3" style="width: 56px; height: 56px; font-size: 1.5rem; background:#ccfbf1; color: var(--accent-600);">
                        <i class="bi bi-geo-alt-fill"></i>
                    </div>
                    <h5 class="fw-bold text-dark mb-2">Safe Meetup Zones</h5>
                    <p class="text-secondary small mb-0">
                        Handover locations are standardized around high-visibility university zones such as Central Library, Student Cafeteria, and Admin Block.
                    </p>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Technical Architecture & Specifications -->
<section class="py-5" style="background:#f8fafc;">
    <div class="container-xl py-3">
        <div class="row align-items-center g-5">
            <div class="col-lg-6">
                <span class="text-primary fw-bold text-uppercase small tracking-wider">Full-Stack Implementation</span>
                <h2 class="fw-extrabold text-dark mt-1 mb-3">Enterprise Grade Standards for an Academic Benchmark</h2>
                <p class="text-secondary mb-4">
                    UniSwap has been developed adhering to rigorous software engineering standards, including relational database normalization (3NF), robust cryptographic CSRF defenses, prepared statements, and responsive UX design.
                </p>

                <div class="row g-3">
                    <div class="col-6">
                        <div class="p-3 bg-white rounded shadow-sm border">
                            <h6 class="fw-bold text-dark mb-1"><i class="bi bi-code-slash text-primary me-2"></i>Backend Engine</h6>
                            <small class="text-muted">PHP 8+ OOP & Procedural with PDO prepared statements and Bcrypt security.</small>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="p-3 bg-white rounded shadow-sm border">
                            <h6 class="fw-bold text-dark mb-1"><i class="bi bi-database text-teal me-2" style="color:var(--accent-600);"></i>Database Tier</h6>
                            <small class="text-muted">MariaDB / MySQL 8.0 InnoDB with foreign keys and FULLTEXT search indexing.</small>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="p-3 bg-white rounded shadow-sm border">
                            <h6 class="fw-bold text-dark mb-1"><i class="bi bi-shield-check text-success me-2"></i>Security Defenses</h6>
                            <small class="text-muted">Tokens on all POST requests, finfo MIME validation, GD thumbnail generation.</small>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="p-3 bg-white rounded shadow-sm border">
                            <h6 class="fw-bold text-dark mb-1"><i class="bi bi-credit-card text-warning me-2"></i>Payment Integration</h6>
                            <small class="text-muted">Razorpay Checkout SDK with server verification + direct UPI QR generation.</small>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="card card-uniswap border-0 shadow-sm p-4">
                    <h5 class="fw-bold text-dark mb-3"><i class="bi bi-diagram-3-fill text-primary me-2"></i> Project Architecture Summary</h5>
                    <div class="p-3 bg-light rounded font-monospace small mb-3">
                        <div class="text-primary fw-bold">// UniSwap System Modules</div>
                        <div class="text-secondary mt-1">├── /auth/ &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;[OTP Signup, Bcrypt Auth, Password Reset]</div>
                        <div class="text-secondary">├── /products/ &nbsp;&nbsp;[Listing Wizard, Price Engine, Proof Upload]</div>
                        <div class="text-secondary">├── /chat/ &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;[3s Polling Peer Chat, Product Attachments]</div>
                        <div class="text-secondary">├── /orders/ &nbsp;&nbsp;&nbsp;&nbsp;[Razorpay Escrow, UPI QR, Printable Invoices]</div>
                        <div class="text-secondary">├── /student/ &nbsp;&nbsp;&nbsp;[ID Verification, Order History, Wishlist]</div>
                        <div class="text-secondary">├── /admin/ &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;[Verification Queue, Moderation, CSV Exports]</div>
                        <div class="text-secondary">└── /docs/ &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;[Mermaid ERD, DFD 0 & 1, 40+ Test Cases]</div>
                    </div>
                    <p class="small text-muted mb-0">
                        UniSwap is entirely zero-placeholder: every button, calculation, email notification, and payment lifecycle transition functions end-to-end.
                    </p>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Academic Credits Banner -->
<section class="py-5 bg-white text-center">
    <div class="container-xl py-3">
        <h4 class="fw-extrabold text-dark mb-2">Faculty of IT & Computer Applications</h4>
        <p class="text-secondary mb-4" style="max-width: 600px; margin: auto;">
            Submitted in partial fulfillment of the requirements for the award of the degree of Bachelor of Computer Applications (BCA) at JECRC University, Jaipur.
        </p>
        <div class="d-inline-flex align-items-center gap-3 p-3 bg-light rounded-pill px-4 shadow-sm">
            <i class="bi bi-mortarboard fs-4 text-primary"></i>
            <span class="fw-bold text-dark">JECRC University, Jaipur · Session 2025-2026</span>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
