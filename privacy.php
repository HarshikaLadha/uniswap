<?php
/**
 * UniSwap - Privacy Policy & Student Data Protection
 */

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

$pageTitle = 'Privacy Policy & Student Data Protection - UniSwap';
require_once __DIR__ . '/includes/header.php';
?>

<div class="container-xl py-5">
    <div class="row justify-content-center">
        <div class="col-lg-9">
            <div class="card card-uniswap border-0 shadow-sm p-4 p-md-5">
                <span class="text-primary fw-bold text-uppercase small tracking-wider">Student Data Security</span>
                <h1 class="fw-extrabold text-dark mt-1 mb-2">Privacy Policy & Document Protection</h1>
                <p class="text-secondary small mb-4">Last Updated: October 2026 · Committed to student privacy across JECRC University</p>
                <hr class="mb-4">

                <div class="privacy-content text-secondary lh-lg">
                    <h5 class="fw-bold text-dark mb-2">1. Commitment to Student Privacy</h5>
                    <p>
                        UniSwap is built by students, for students. We recognize that student ID cards, university enrollment numbers, and phone numbers are sensitive personal records. We adhere to strict data minimization principles and zero commercial monetization.
                    </p>

                    <h5 class="fw-bold text-dark mt-4 mb-2">2. Information We Collect</h5>
                    <p>
                        To operate a safe, non-anonymous campus marketplace, UniSwap collects the following information during account creation and verification:
                    </p>
                    <ul class="mb-3">
                        <li><strong>Identity Records:</strong> Full name, university email address, contact phone number, and student registration ID number.</li>
                        <li><strong>Academic Profile:</strong> Enrolled degree program (e.g. BCA, B.Tech, MBA), academic year, and hostel block or city residential area.</li>
                        <li><strong>Verification Documents:</strong> Digital photographs or scans of your official university identity card, used exclusively by administrators to confirm student enrollment.</li>
                        <li><strong>Transaction Records:</strong> Orders, payment method references (e.g. Razorpay payment ID or UPI UTR reference), and peer reviews.</li>
                    </ul>

                    <h5 class="fw-bold text-dark mt-4 mb-2">3. Isolated Storage of Identity Documents</h5>
                    <p>
                        Unlike publicly accessible product photos, all sensitive student ID cards and purchase proofs are stored in server-protected directories blocked from direct web access via <code>.htaccess</code> rules. Documents can only be viewed by authenticated platform administrators through our secure access-controlled streaming gateway (<code>serve_file.php</code>).
                    </p>

                    <h5 class="fw-bold text-dark mt-4 mb-2">4. Zero Commercial Sharing or Advertising</h5>
                    <p>
                        We do not sell, rent, monetize, or disclose student contact details or browsing behaviors to third-party advertisers, data brokers, or marketing networks. Your phone number is only visible to trading peers when explicitly shared inside end-to-end order meetup communications.
                    </p>

                    <h5 class="fw-bold text-dark mt-4 mb-2">5. Cryptographic Password Security</h5>
                    <p>
                        All user account passwords are cryptographically hashed using standard PHP <code>password_hash()</code> with strong Bcrypt work factors. Plaintext passwords are never stored or logged in any server files or database tables.
                    </p>

                    <h5 class="fw-bold text-dark mt-4 mb-2">6. Account Deletion & Right to Forget</h5>
                    <p>
                        Upon graduation, course completion, or withdrawal from the university, students may request the complete deletion of their account profile and verification documents by contacting <a href="mailto:support@uniswap.local" class="text-primary fw-semibold">support@uniswap.local</a>.
                    </p>
                </div>

                <div class="mt-4 pt-3 border-top d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <span class="small text-muted">Concerns regarding document privacy?</span>
                    <a href="<?= url('contact.php') ?>" class="btn btn-outline-primary btn-sm">Contact Campus Desk</a>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
