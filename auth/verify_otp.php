<?php
/**
 * UniSwap - Email OTP Verification
 * 6-digit OTP verification with countdown timer, DEV_MODE auto-fill, and maximum attempt controls
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/mailer.php';

$userId = $_SESSION['pending_user_id'] ?? null;
$email  = $_SESSION['pending_email'] ?? '';
$name   = $_SESSION['pending_name'] ?? 'Student';
$purpose = $_SESSION['otp_purpose'] ?? 'signup';

if (!$userId || !$email) {
    header("Location: " . BASE_URL . "/auth/login.php");
    exit;
}

$error = '';
$success = '';

// Handle Resend OTP action with 60-second cooldown
if (isset($_GET['action']) && $_GET['action'] === 'resend') {
    $lastSent = $_SESSION['otp_last_sent'] ?? 0;
    $timeSinceLast = time() - $lastSent;
    if ($timeSinceLast < 60) {
        $waitSeconds = 60 - $timeSinceLast;
        $_SESSION['flash_error'] = "Please wait {$waitSeconds} seconds before requesting a new code.";
        header("Location: " . BASE_URL . "/auth/verify_otp.php");
        exit;
    }

    $db = get_db();

    // Generate new OTP (strictly PHP IST timestamps)
    $newOtp = issue_email_otp($db, (int)$userId, $purpose, OTP_EXPIRY_MINUTES * 60);

    send_otp_email($email, $name, $newOtp, $purpose);
    $_SESSION['flash_success'] = 'A fresh 6-digit verification code has been generated and sent.';
    header("Location: " . BASE_URL . "/auth/verify_otp.php");
    exit;
}

// Handle OTP submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $enteredOtp = trim($_POST['otp'] ?? '');

    if (empty($enteredOtp) || !preg_match('/^\d{6}$/', $enteredOtp)) {
        $error = 'Please enter a valid 6-digit numeric verification code.';
    } else {
        $db = get_db();

        // Retrieve latest active OTP record
        $stmt = $db->prepare("
            SELECT id, otp_hash, attempts, expires_at, used
            FROM email_otps
            WHERE user_id = ? AND purpose = ? AND used = 0
            ORDER BY id DESC LIMIT 1
        ");
        $stmt->execute([$userId, $purpose]);
        $otpRecord = $stmt->fetch();

        if (!$otpRecord) {
            $error = 'No active verification code found. Please request a new code.';
        } elseif (strtotime($otpRecord['expires_at']) < time()) {
            $error = 'This verification code has expired. Please click "Resend Code".';
        } elseif ((int)$otpRecord['attempts'] >= OTP_MAX_ATTEMPTS) {
            $error = 'Too many failed attempts. For security reasons, please request a new verification code.';
        } else {
            // Increment attempt counter
            $updAttempt = $db->prepare("UPDATE email_otps SET attempts = attempts + 1 WHERE id = ?");
            $updAttempt->execute([$otpRecord['id']]);

            if (password_verify($enteredOtp, $otpRecord['otp_hash'])) {
                // Mark OTP as used
                $markUsed = $db->prepare("UPDATE email_otps SET used = 1 WHERE id = ?");
                $markUsed->execute([$otpRecord['id']]);

                if ($purpose === 'signup') {
                    // Update user as email verified
                    $updUser = $db->prepare("UPDATE users SET email_verified = 1 WHERE id = ?");
                    $updUser->execute([$userId]);

                    // Fetch user info to initialize session
                    $uStmt = $db->prepare("SELECT id, full_name, email, role FROM users WHERE id = ? LIMIT 1");
                    $uStmt->execute([$userId]);
                    $user = $uStmt->fetch();

                    session_regenerate_id(true);
                    $_SESSION['user_id'] = (int)$user['id'];
                    $_SESSION['user_role'] = $user['role'];
                    $_SESSION['user_name'] = $user['full_name'];
                    $_SESSION['user_email'] = $user['email'];

                    unset($_SESSION['pending_user_id'], $_SESSION['pending_email'], $_SESSION['pending_name'], $_SESSION['otp_purpose'], $_SESSION['dev_last_otp']);

                    log_activity($userId, 'Email Verified & Logged In', $db);

                    $_SESSION['flash_success'] = 'Welcome to UniSwap! Your student email has been verified. Submit your student ID card to unlock listing and buying privileges.';
                    header("Location: " . BASE_URL . "/student/verification.php");
                    exit;
                } elseif ($purpose === 'reset') {
                    $_SESSION['reset_authorized_user_id'] = $userId;
                    unset($_SESSION['pending_user_id'], $_SESSION['pending_email'], $_SESSION['otp_purpose'], $_SESSION['dev_last_otp']);
                    header("Location: " . BASE_URL . "/auth/reset_password.php");
                    exit;
                }
            } else {
                $remaining = OTP_MAX_ATTEMPTS - ((int)$otpRecord['attempts'] + 1);
                $error = "Incorrect verification code. {$remaining} attempt(s) remaining.";
            }
        }
    }
}

$pageTitle = 'Verify Email OTP';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-6 col-lg-5">
            <div class="card card-uniswap border-0 shadow-lg p-4 p-md-5">
                <div class="text-center mb-4">
                    <div class="brand-icon-box mx-auto mb-3" style="width:52px; height:52px; font-size:1.6rem;">
                        <i class="bi bi-shield-lock-fill"></i>
                    </div>
                    <h3 class="fw-bold text-dark">Enter Verification Code</h3>
                    <p class="text-secondary small">
                        A 6-digit OTP has been sent to<br>
                        <strong><?= e($email) ?></strong>
                    </p>
                </div>

                <!-- DEV_MODE Helper Banner -->
                <?php if (defined('DEV_MODE') && DEV_MODE && !empty($_SESSION['dev_last_otp']['code'])): ?>
                    <div class="alert alert-info border-0 shadow-sm mb-4" style="background:#e0f2fe; border-left: 4px solid #0284c7 !important;">
                        <div class="d-flex align-items-center justify-content-between mb-1">
                            <span class="badge bg-primary text-white" style="font-size:0.7rem;">DEMO / DEV_MODE ACTIVE</span>
                            <small class="text-muted">Recorded in logs/otp.log</small>
                        </div>
                        <div class="small text-dark mt-1">
                            Current OTP: <strong class="fs-5 text-primary ms-1" id="devOtpCode"><?= e($_SESSION['dev_last_otp']['code']) ?></strong>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-primary mt-2 py-1 px-3 w-100" id="btnAutoFillOtp">
                            <i class="bi bi-magic me-1"></i> 1-Click Auto Fill Code
                        </button>
                    </div>
                <?php endif; ?>

                <?php if ($error): ?>
                    <div class="alert alert-danger d-flex align-items-center gap-2 border-0 shadow-sm mb-4">
                        <i class="bi bi-exclamation-triangle-fill fs-5"></i>
                        <div><?= e($error) ?></div>
                    </div>
                <?php endif; ?>

                <form method="POST" action="<?= url('auth/verify_otp.php') ?>">
                    <?= csrf_field() ?>

                    <div class="mb-4">
                        <label class="form-label fw-semibold small text-center w-100">6-Digit Verification Code</label>
                        <input type="text" name="otp" id="otpInputField" maxlength="6" class="form-control text-center fs-2 fw-bold tracking-widest letter-spacing-lg" placeholder="000000" style="letter-spacing: 8px; font-family: monospace;" required autofocus autocomplete="one-time-code">
                        <div class="form-text text-center mt-2 small text-muted">Valid for 10 minutes.</div>
                    </div>

                    <button type="submit" class="btn btn-primary w-100 py-2 fs-6 mb-3 shadow-sm">
                        Verify & Continue <i class="bi bi-arrow-right ms-1"></i>
                    </button>
                </form>

                <div class="text-center mt-3 pt-3 border-top">
                    <p class="small text-secondary mb-2">Didn't receive the email code?</p>
                    <?php
                    $timeSinceSent = time() - ($_SESSION['otp_last_sent'] ?? 0);
                    $remainingCooldown = max(0, 60 - $timeSinceSent);
                    ?>
                    <a href="<?= url('auth/verify_otp.php?action=resend') ?>" class="btn btn-outline-secondary btn-sm <?= $remainingCooldown > 0 ? 'disabled' : '' ?>" id="resendBtn">
                        <i class="bi bi-arrow-clockwise me-1"></i> <span id="resendBtnText"><?= $remainingCooldown > 0 ? "Resend in {$remainingCooldown}s" : "Resend Code" ?></span>
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const autoFillBtn = document.getElementById('btnAutoFillOtp');
    const otpInput = document.getElementById('otpInputField');
    const devCode = document.getElementById('devOtpCode');

    if (autoFillBtn && otpInput && devCode) {
        autoFillBtn.addEventListener('click', function () {
            otpInput.value = devCode.textContent.trim();
            otpInput.focus();
            if (window.UniSwap) {
                UniSwap.toast('Demo OTP automatically inserted!', 'success', 'Auto-Filled');
            }
        });
    }

    // Auto-focus and filter non-digit characters
    if (otpInput) {
        otpInput.addEventListener('input', function () {
            this.value = this.value.replace(/[^0-9]/g, '');
        });
    }

    // Cooldown timer
    let cooldown = <?= (int)$remainingCooldown ?>;
    const resendBtn = document.getElementById('resendBtn');
    const resendBtnText = document.getElementById('resendBtnText');

    if (cooldown > 0 && resendBtn && resendBtnText) {
        const timer = setInterval(function () {
            cooldown--;
            if (cooldown <= 0) {
                clearInterval(timer);
                resendBtn.classList.remove('disabled');
                resendBtnText.textContent = 'Resend Code';
            } else {
                resendBtnText.textContent = 'Resend in ' + cooldown + 's';
            }
        }, 1000);
    }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
