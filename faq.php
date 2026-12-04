<?php
/**
 * UniSwap - Frequently Asked Questions (FAQ)
 */

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

$pageTitle = 'Frequently Asked Questions (FAQ) - UniSwap';
require_once __DIR__ . '/includes/header.php';
?>

<div class="container-xl py-5">
    <div class="text-center mb-5">
        <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-3 py-2 fw-bold text-uppercase tracking-wider mb-2">
            Campus Knowledge Base
        </span>
        <h1 class="display-6 fw-extrabold text-dark">Frequently Asked Questions</h1>
        <p class="text-secondary lead mx-auto" style="max-width: 600px;">
            Everything you need to know about buying, selling, algorithmic pricing, and safe campus handovers on UniSwap.
        </p>
    </div>

    <div class="row justify-content-center">
        <div class="col-lg-9">
            <!-- Section 1: Verification & Accounts -->
            <div class="mb-5">
                <h4 class="fw-bold text-dark mb-3 d-flex align-items-center gap-2">
                    <span class="brand-icon-box" style="width: 36px; height: 36px; font-size: 1rem; background: #e0e7ff; color: var(--primary-700);">
                        <i class="bi bi-person-badge"></i>
                    </span>
                    Student Registration & ID Verification
                </h4>

                <div class="accordion shadow-sm" id="accordionVerification">
                    <div class="accordion-item border-0 mb-2 rounded overflow-hidden shadow-xs">
                        <h2 class="accordion-header" id="headingV1">
                            <button class="accordion-button fw-semibold" type="button" data-bs-toggle="collapse" data-bs-target="#collapseV1">
                                Why is university student ID verification mandatory?
                            </button>
                        </h2>
                        <div id="collapseV1" class="accordion-collapse collapse show" data-bs-parent="#accordionVerification">
                            <div class="accordion-body text-secondary">
                                Unlike public classified platforms that suffer from anonymous scammers, UniSwap is exclusive to verified students of JECRC University. Verifying student ID cards guarantees that every buyer and seller is an accountable campus peer, ensuring complete transaction safety and eliminating external bad actors.
                            </div>
                        </div>
                    </div>

                    <div class="accordion-item border-0 mb-2 rounded overflow-hidden shadow-xs">
                        <h2 class="accordion-header" id="headingV2">
                            <button class="accordion-button collapsed fw-semibold" type="button" data-bs-toggle="collapse" data-bs-target="#collapseV2">
                                How long does administrator verification take?
                            </button>
                        </h2>
                        <div id="collapseV2" class="accordion-collapse collapse" data-bs-parent="#accordionVerification">
                            <div class="accordion-body text-secondary">
                                ID card approvals are typically processed within 2 to 6 hours during campus operating hours. In demo mode, our admin verification queue is monitored in real-time, allowing immediate review under the Admin Console.
                            </div>
                        </div>
                    </div>

                    <div class="accordion-item border-0 mb-2 rounded overflow-hidden shadow-xs">
                        <h2 class="accordion-header" id="headingV3">
                            <button class="accordion-button collapsed fw-semibold" type="button" data-bs-toggle="collapse" data-bs-target="#collapseV3">
                                Can day scholars and hostel students both use UniSwap?
                            </button>
                        </h2>
                        <div id="collapseV3" class="accordion-collapse collapse" data-bs-parent="#accordionVerification">
                            <div class="accordion-body text-secondary">
                                Yes! During registration, you specify your hostel block or city residential area (e.g. Sitapura, Mansarovar, Pratap Nagar). Handover points can be selected at the campus gates or within university departments to accommodate both day scholars and hostellers.
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Section 2: Pricing Engine -->
            <div class="mb-5">
                <h4 class="fw-bold text-dark mb-3 d-flex align-items-center gap-2">
                    <span class="brand-icon-box" style="width: 36px; height: 36px; font-size: 1rem; background: #fef3c7; color: #b45309;">
                        <i class="bi bi-calculator"></i>
                    </span>
                    Algorithmic Price Transparency
                </h4>

                <div class="accordion shadow-sm" id="accordionPricing">
                    <div class="accordion-item border-0 mb-2 rounded overflow-hidden shadow-xs">
                        <h2 class="accordion-header" id="headingP1">
                            <button class="accordion-button collapsed fw-semibold" type="button" data-bs-toggle="collapse" data-bs-target="#collapseP1">
                                How does the UniSwap Price Suggestion Engine calculate fair value?
                            </button>
                        </h2>
                        <div id="collapseP1" class="accordion-collapse collapse" data-bs-parent="#accordionPricing">
                            <div class="accordion-body text-secondary">
                                Our engine calculates fair market valuation using compound depreciation:
                                <code class="d-block p-2 bg-light rounded my-2 text-dark">
                                    Base Price = (Original Price &times; Trust Factor) &times; (1 - Category Depreciation Rate)^Age &times; Condition Multiplier
                                </code>
                                When 3 or more comparable items have been traded on campus, the model blends 60% algorithmic base price with 40% historical campus median price.
                            </div>
                        </div>
                    </div>

                    <div class="accordion-item border-0 mb-2 rounded overflow-hidden shadow-xs">
                        <h2 class="accordion-header" id="headingP2">
                            <button class="accordion-button collapsed fw-semibold" type="button" data-bs-toggle="collapse" data-bs-target="#collapseP2">
                                What does the "Verified Invoice" badge mean?
                            </button>
                        </h2>
                        <div id="collapseP2" class="accordion-collapse collapse" data-bs-parent="#accordionPricing">
                            <div class="accordion-body text-secondary">
                                When a seller uploads their original store invoice, bill, or warranty card (PDF/JPG), campus moderators review the authentic retail purchase price. This gives the listing a 100% trust factor and displays a prominent green "Verified Invoice" badge on the product page.
                            </div>
                        </div>
                    </div>

                    <div class="accordion-item border-0 mb-2 rounded overflow-hidden shadow-xs">
                        <h2 class="accordion-header" id="headingP3">
                            <button class="accordion-button collapsed fw-semibold" type="button" data-bs-toggle="collapse" data-bs-target="#collapseP3">
                                Can I list an item at any price I want?
                            </button>
                        </h2>
                        <div id="collapseP3" class="accordion-collapse collapse" data-bs-parent="#accordionPricing">
                            <div class="accordion-body text-secondary">
                                Yes, sellers retain autonomy over their asking price. However, UniSwap transparently displays deal badges ("Great Deal", "Fair Price", or "Slightly Overpriced") so fellow students know whether the asking price is reasonable compared to the algorithmic benchmark.
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Section 3: Payments & Escrow -->
            <div class="mb-5">
                <h4 class="fw-bold text-dark mb-3 d-flex align-items-center gap-2">
                    <span class="brand-icon-box" style="width: 36px; height: 36px; font-size: 1rem; background: #dcfce7; color: #15803d;">
                        <i class="bi bi-shield-lock"></i>
                    </span>
                    Payment Methods & Campus Escrow
                </h4>

                <div class="accordion shadow-sm" id="accordionPayment">
                    <div class="accordion-item border-0 mb-2 rounded overflow-hidden shadow-xs">
                        <h2 class="accordion-header" id="headingPay1">
                            <button class="accordion-button collapsed fw-semibold" type="button" data-bs-toggle="collapse" data-bs-target="#collapsePay1">
                                Which payment methods are supported?
                            </button>
                        </h2>
                        <div id="collapsePay1" class="accordion-collapse collapse" data-bs-parent="#accordionPayment">
                            <div class="accordion-body text-secondary">
                                UniSwap supports three tailored checkout options:
                                <ul class="mt-2 mb-0">
                                    <li><strong>Razorpay Digital Escrow:</strong> Card, Net Banking, or UPI paid into platform escrow; held safely until buyer confirms receipt.</li>
                                    <li><strong>Seller Direct UPI QR:</strong> Dynamically renders the seller's personal UPI QR code; buyer pays and inputs the 12-digit UTR reference number.</li>
                                    <li><strong>Cash on Meetup:</strong> Classic zero-fee cash settlement upon in-person handover.</li>
                                </ul>
                            </div>
                        </div>
                    </div>

                    <div class="accordion-item border-0 mb-2 rounded overflow-hidden shadow-xs">
                        <h2 class="accordion-header" id="headingPay2">
                            <button class="accordion-button collapsed fw-semibold" type="button" data-bs-toggle="collapse" data-bs-target="#collapsePay2">
                                How do I receive payment as a seller?
                            </button>
                        </h2>
                        <div id="collapsePay2" class="accordion-collapse collapse" data-bs-parent="#accordionPayment">
                            <div class="accordion-body text-secondary">
                                For UPI QR and Cash transactions, payment is settled immediately at meetup. For Razorpay Escrow orders, once the buyer inspects the goods and taps "Confirm Delivery Received", the escrow status flips to Paid and releases payout to the seller's registered UPI ID.
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Section 4: Safety & Handover -->
            <div class="mb-4">
                <h4 class="fw-bold text-dark mb-3 d-flex align-items-center gap-2">
                    <span class="brand-icon-box" style="width: 36px; height: 36px; font-size: 1rem; background: #ccfbf1; color: var(--accent-600);">
                        <i class="bi bi-geo-alt"></i>
                    </span>
                    Campus Meetup Safety Guidelines
                </h4>

                <div class="accordion shadow-sm" id="accordionSafety">
                    <div class="accordion-item border-0 mb-2 rounded overflow-hidden shadow-xs">
                        <h2 class="accordion-header" id="headingS1">
                            <button class="accordion-button collapsed fw-semibold" type="button" data-bs-toggle="collapse" data-bs-target="#collapseS1">
                                Where should we meet for item handover?
                            </button>
                        </h2>
                        <div id="collapseS1" class="accordion-collapse collapse" data-bs-parent="#accordionSafety">
                            <div class="accordion-body text-secondary">
                                Always select designated well-lit campus zones during daylight hours:
                                <ul class="mt-2 mb-0">
                                    <li>JECRC Central Library Lobby / Ground Floor</li>
                                    <li>Student Mess & Cafeteria Courtyard</li>
                                    <li>Engineering Block A Entrance Foyer</li>
                                    <li>Main University Security Reception Gate</li>
                                </ul>
                                Never conduct transactions in isolated locations or off-campus private rooms.
                            </div>
                        </div>
                    </div>

                    <div class="accordion-item border-0 mb-2 rounded overflow-hidden shadow-xs">
                        <h2 class="accordion-header" id="headingS2">
                            <button class="accordion-button collapsed fw-semibold" type="button" data-bs-toggle="collapse" data-bs-target="#collapseS2">
                                What if the item is broken or does not match description?
                            </button>
                        </h2>
                        <div id="collapseS2" class="accordion-collapse collapse" data-bs-parent="#accordionSafety">
                            <div class="accordion-body text-secondary">
                                If you inspect the item at meetup and find it unsatisfactory, do NOT confirm delivery. You can dispute the order directly from your Orders page or report the listing. If paid via Razorpay escrow, the admin team will inspect the case and refund your payment.
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Still have questions banner -->
            <div class="card card-uniswap border-0 shadow-sm p-4 text-center mt-5" style="background: linear-gradient(135deg, #e0e7ff 0%, #f0fdf4 100%);">
                <h5 class="fw-bold text-dark mb-2">Still Have Questions?</h5>
                <p class="text-secondary small mb-3">Our student support desk and campus moderators are ready to help you.</p>
                <div>
                    <a href="<?= url('contact.php') ?>" class="btn btn-primary px-4">
                        <i class="bi bi-envelope me-1"></i> Contact Support Desk
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
