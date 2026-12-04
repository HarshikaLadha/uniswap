<?php
/**
 * UniSwap - Contact & Campus Support
 */

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/mailer.php';

$currentUser = current_user();
$db = get_db();

$success = false;
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $name    = trim($_POST['name'] ?? '');
    $email   = trim($_POST['email'] ?? '');
    $subject = trim($_POST['subject'] ?? 'Support Inquiry');
    $message = trim($_POST['message'] ?? '');

    if (empty($name) || empty($email) || empty($message)) {
        $error = 'Please fill out all required fields.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please provide a valid email address.';
    } else {
        $userId = $currentUser ? (int)$currentUser['id'] : null;

        // Ensure contact_messages table exists and store submission
        $db->exec("
            CREATE TABLE IF NOT EXISTS contact_messages (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT DEFAULT NULL,
                name VARCHAR(120) NOT NULL,
                email VARCHAR(150) NOT NULL,
                subject VARCHAR(150) NOT NULL,
                message TEXT NOT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $cmStmt = $db->prepare("INSERT INTO contact_messages (user_id, name, email, subject, message, created_at) VALUES (?, ?, ?, ?, ?, ?)");
        $cmStmt->execute([$userId, $name, $email, $subject, $message, date('Y-m-d H:i:s')]);

        // Email admin in non-DEV mode
        if (!defined('DEV_MODE') || !DEV_MODE) {
            $htmlBody = '<p><strong>From:</strong> ' . e($name) . ' (' . e($email) . ')</p>'
                      . '<p><strong>Subject:</strong> ' . e($subject) . '</p>'
                      . '<p>' . nl2br(e($message)) . '</p>';
            send_admin_email('[UniSwap Contact] ' . $subject, $htmlBody, $email, $name);
        }

        log_activity($userId, "Contact support message sent by {$email}: {$subject}", $db);
        $success = true;
    }
}

$pageTitle = 'Contact Campus Support - UniSwap';
require_once __DIR__ . '/includes/header.php';
?>

<div class="container-xl py-5">
    <div class="row g-5">
        <!-- Contact Information Side -->
        <div class="col-lg-5">
            <span class="text-primary fw-bold text-uppercase small tracking-wider">Help & Assistance</span>
            <h2 class="fw-extrabold text-dark mt-1 mb-3">Get in Touch with the UniSwap Campus Desk</h2>
            <p class="text-secondary mb-4">
                Have questions regarding your student verification, an escrow hold, or reporting a suspicious listing? Our campus moderation team is here to assist.
            </p>

            <div class="d-flex flex-column gap-3 mb-4">
                <div class="d-flex align-items-start gap-3 p-3 bg-white rounded-3 shadow-sm border">
                    <div class="brand-icon-box" style="width: 44px; height: 44px; background: #e0e7ff; color: var(--primary-700); font-size: 1.2rem;">
                        <i class="bi bi-geo-alt-fill"></i>
                    </div>
                    <div>
                        <strong class="text-dark d-block">Campus Desk</strong>
                        <span class="text-secondary small">JECRC University, Ramchandrapura Industrial Area, Sitapura Ext., Jaipur, Rajasthan 303905</span>
                    </div>
                </div>

                <div class="d-flex align-items-start gap-3 p-3 bg-white rounded-3 shadow-sm border">
                    <div class="brand-icon-box" style="width: 44px; height: 44px; background: #dcfce7; color: #15803d; font-size: 1.2rem;">
                        <i class="bi bi-envelope-fill"></i>
                    </div>
                    <div>
                        <strong class="text-dark d-block">Email Support</strong>
                        <span class="text-secondary small">support@uniswap.local · admin@uniswap.local</span>
                    </div>
                </div>

                <div class="d-flex align-items-start gap-3 p-3 bg-white rounded-3 shadow-sm border">
                    <div class="brand-icon-box" style="width: 44px; height: 44px; background: #fef3c7; color: #b45309; font-size: 1.2rem;">
                        <i class="bi bi-clock-fill"></i>
                    </div>
                    <div>
                        <strong class="text-dark d-block">Operating Hours</strong>
                        <span class="text-secondary small">Monday – Friday: 9:00 AM – 5:00 PM IST (Campus Hours)</span>
                    </div>
                </div>
            </div>

            <div class="p-3 bg-light rounded border small text-muted">
                <i class="bi bi-info-circle-fill text-primary me-1"></i>
                For immediate campus handover safety questions, refer to our <a href="<?= url('faq.php') ?>" class="text-primary fw-semibold">Frequently Asked Questions</a>.
            </div>
        </div>

        <!-- Form Side -->
        <div class="col-lg-7">
            <div class="card card-uniswap border-0 shadow-sm p-4 p-md-5">
                <h4 class="fw-bold text-dark mb-1">Send a Message</h4>
                <p class="text-secondary small mb-4">We usually respond to campus queries within 24 hours.</p>

                <?php if ($success): ?>
                    <div class="alert alert-success d-flex align-items-center gap-3 p-4 mb-0" role="alert">
                        <i class="bi bi-check-circle-fill fs-2 text-success"></i>
                        <div>
                            <h5 class="fw-bold mb-1">Inquiry Submitted Successfully!</h5>
                            <p class="mb-0 small text-success-emphasis">
                                Thank you for contacting the UniSwap desk. A copy has been dispatched to campus administration and our moderators will follow up via your email.
                            </p>
                        </div>
                    </div>
                <?php else: ?>
                    <?php if (!empty($error)): ?>
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            <i class="bi bi-exclamation-circle me-2"></i> <?= e($error) ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="<?= url('contact.php') ?>">
                        <?= csrf_field() ?>

                        <div class="row g-3 mb-3">
                            <div class="col-sm-6">
                                <label class="form-label fw-semibold">Your Full Name <span class="text-danger">*</span></label>
                                <input type="text" name="name" class="form-control" value="<?= e($currentUser['full_name'] ?? '') ?>" required placeholder="e.g. Rahul Sharma">
                            </div>
                            <div class="col-sm-6">
                                <label class="form-label fw-semibold">Email Address <span class="text-danger">*</span></label>
                                <input type="email" name="email" class="form-control" value="<?= e($currentUser['email'] ?? '') ?>" required placeholder="rahul@jecrc.edu.in">
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold">Inquiry Topic</label>
                            <select name="subject" class="form-select">
                                <option value="Student Verification Assistance">Student Verification Assistance</option>
                                <option value="Escrow or Payment Query">Escrow or Payment Query</option>
                                <option value="Report Listing or Scam Complaint">Report Listing or Scam Complaint</option>
                                <option value="Account Access / Login Issue">Account Access / Login Issue</option>
                                <option value="General Campus Question">General Campus Question</option>
                            </select>
                        </div>

                        <div class="mb-4">
                            <label class="form-label fw-semibold">Message Description <span class="text-danger">*</span></label>
                            <textarea name="message" rows="5" class="form-control" required placeholder="Please describe your question or issue in detail..."></textarea>
                        </div>

                        <button type="submit" class="btn btn-primary px-4 py-2 fw-semibold">
                            <i class="bi bi-send-fill me-1"></i> Send Support Request
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
