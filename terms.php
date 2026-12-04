<?php
/**
 * UniSwap - Terms of Service & Campus Community Guidelines
 */

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

$pageTitle = 'Terms of Service & Honor Code - UniSwap';
require_once __DIR__ . '/includes/header.php';
?>

<div class="container-xl py-5">
    <div class="row justify-content-center">
        <div class="col-lg-9">
            <div class="card card-uniswap border-0 shadow-sm p-4 p-md-5">
                <span class="text-primary fw-bold text-uppercase small tracking-wider">Campus Policy</span>
                <h1 class="fw-extrabold text-dark mt-1 mb-2">Terms of Service & University Honor Code</h1>
                <p class="text-secondary small mb-4">Last Updated: October 2026 · Applicable to all JECRC University students and campus community members</p>
                <hr class="mb-4">

                <div class="terms-content text-secondary lh-lg">
                    <h5 class="fw-bold text-dark mb-2">1. University Honor Code & Eligibility</h5>
                    <p>
                        UniSwap is an academic peer-to-peer commerce platform restricted to actively enrolled students, faculty, and authorized staff of JECRC University, Jaipur. By registering an account, you affirm that all submitted personal details, university enrollment numbers, and student ID cards are authentic and belong solely to you.
                    </p>

                    <h5 class="fw-bold text-dark mt-4 mb-2">2. Prohibited Goods & Services</h5>
                    <p>
                        UniSwap is built exclusively for legal, academic, and campus living commodities. The listing of any of the following items is strictly prohibited and constitutes an immediate violation of campus discipline:
                    </p>
                    <ul class="mb-3">
                        <li><strong>Exam Papers & Academic Fraud:</strong> Live examination papers, question leaks, unauthorized test solutions, or assignment proxy services.</li>
                        <li><strong>Controlled Substances & Weapons:</strong> Alcohol, drugs, vaping devices, fireworks, knives, or firearms of any kind.</li>
                        <li><strong>Stolen or Unverified Property:</strong> Items acquired unlawfully, hostel property, or university equipment.</li>
                        <li><strong>Counterfeit or Pirated Media:</strong> Unauthorized photocopies of entire copyrighted books where prohibited by law, pirated keygens, or cracked software.</li>
                        <li><strong>Inappropriate or Offensive Material:</strong> Adult content, hate speech, or materials promoting harassment against fellow students.</li>
                    </ul>

                    <h5 class="fw-bold text-dark mt-4 mb-2">3. Accurate Listing & Algorithmic Transparency</h5>
                    <p>
                        Sellers must provide honest and accurate descriptions of item condition, defects, wear-and-tear, and purchase history. When uploading purchase proofs (bills, invoices, or receipts), submitting falsified or photoshopped documents will result in immediate permanent account termination and referral to the university disciplinary committee.
                    </p>

                    <h5 class="fw-bold text-dark mt-4 mb-2">4. Campus Meetups & Handover Safety</h5>
                    <p>
                        All in-person inspections and physical exchanges must take place in designated, well-lit campus zones during daylight hours (e.g. Central Library foyer, Cafeteria courtyard, Engineering Block). Users are strictly advised against meeting in non-public off-campus areas.
                    </p>

                    <h5 class="fw-bold text-dark mt-4 mb-2">5. Escrow Payments & Dispute Protocol</h5>
                    <p>
                        When using the Razorpay Escrow feature, funds are held by the platform until the buyer inspects the goods and confirms physical handover. In the event of a dispute (e.g. missing accessories, defective hardware not disclosed in listing), the buyer must halt delivery confirmation and raise a dispute ticket. Campus administrators reserve the right to review chat transcripts, inspect goods, and issue refunds or escrow releases.
                    </p>

                    <h5 class="fw-bold text-dark mt-4 mb-2">6. Disciplinary Enforcement</h5>
                    <p>
                        UniSwap administrators cooperate fully with the JECRC University Proctorial Board. Serious infractions involving student harassment, extortion, counterfeit items, or payment fraud will result in platform banning, forfeiture of held funds, and formal disciplinary proceedings in accordance with university statutes.
                    </p>
                </div>

                <div class="mt-4 pt-3 border-top d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <span class="small text-muted">Questions regarding our campus guidelines?</span>
                    <a href="<?= url('contact.php') ?>" class="btn btn-outline-primary btn-sm">Contact Support Desk</a>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
