<?php
/**
 * UniSwap - Forgot Password Portal
 * Sends OTP to user's registered email for password reset
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/mailer.php';

require_guest();

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $email = strtolower(trim($_POST['email'] ?? ''));

    if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid registered email address.';
    } else {
        $db = get_db();
        $stmt = $db->prepare("SELECT id, full_name, email, is_blocked FROM users WHERE email = ? LIMIT 1");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user) {
            if ((int)$user['is_blocked'] === 1) {
                $error = 'This account has been suspended. Please contact campus administration.';
            } else {
                // Generate new reset OTP (strictly PHP IST timestamps)
                $otp = issue_email_otp($db, (int)$user['id'], 'reset', OTP_EXPIRY_MINUTES * 60);

                send_otp_email($user['email'], $user['full_name'], $otp, 'reset');

                $_SESSION['pending_user_id'] = (int)$user['id'];
                $_SESSION['pending_email']   = $user['email'];
                $_SESSION['pending_name']    = $user['full_name'];
                $_SESSION['otp_purpose']     = 'reset';

                header("Location: " . BASE_URL . "/auth/verify_otp.php");
                exit;
            }
        } else {
            // For security, don't reveal whether user exists or not, but provide helpful demo experience
            $error = 'If that email address is registered, a 6-digit password reset code has been dispatched.';
        }
    }
}

$pageTitle = 'Forgot Password';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-6 col-lg-5">
            <div class="card card-uniswap border-0 shadow-lg p-4 p-md-5">
                <div class="text-center mb-4">
                    <div class="brand-icon-box mx-auto mb-3" style="width:52px; height:52px; font-size:1.6rem;">
                        <i class="bi bi-key-fill"></i>
                    </div>
                    <h3 class="fw-bold text-dark">Reset Password</h3>
                    <p class="text-secondary small">Enter your registered email to receive a 6-digit OTP code</p>
                </div>

                <?php if ($error): ?>
                    <div class="alert alert-warning d-flex align-items-center gap-2 border-0 shadow-sm mb-4">
                        <i class="bi bi-info-circle-fill fs-5"></i>
                        <div><?= e($error) ?></div>
                    </div>
                <?php endif; ?>

                <form method="POST" action="<?= url('auth/forgot_password.php') ?>">
                    <?= csrf_field() ?>

                    <div class="mb-4">
                        <label class="form-label fw-semibold small">Registered Campus Email *</label>
                        <div class="input-group">
                            <span class="input-group-text bg-light text-muted"><i class="bi bi-envelope"></i></span>
                            <input type="email" name="email" class="form-control" placeholder="student@jecrcu.edu.in" required autofocus>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary w-100 py-2 fs-6 mb-3 shadow-sm">
                        Send Verification Code <i class="bi bi-arrow-right ms-1"></i>
                    </button>
                </form>

                <div class="text-center mt-3 pt-3 border-top">
                    <a href="<?= url('auth/login.php') ?>" class="small text-secondary text-decoration-none">
                        <i class="bi bi-arrow-left me-1"></i> Back to Log In
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
