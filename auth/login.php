<?php
/**
 * UniSwap - Student & Admin Login Portal
 * Rate-limiting protection and session regeneration
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/functions.php';

// If already logged in, redirect to respective dashboard
require_guest();

$error = '';
$redirect = $_GET['redirect'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $email    = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';
    $redirect = $_POST['redirect'] ?? '';

    // Check rate limit lockout
    $rateCheck = check_login_rate_limit($email);
    if (!$rateCheck['allowed']) {
        $error = $rateCheck['message'];
    } elseif (empty($email) || empty($password)) {
        $error = 'Please provide both your registered email and password.';
    } else {
        $db = get_db();
        $stmt = $db->prepare("
            SELECT id, full_name, email, password_hash, role, email_verified, verification_status, is_blocked
            FROM users
            WHERE email = ? LIMIT 1
        ");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            record_failed_login($email);
            $attempts = ($_SESSION['login_attempts_' . md5($email)]['count'] ?? 1);
            $remaining = max(0, MAX_LOGIN_ATTEMPTS - $attempts);

            if ($remaining === 0) {
                $error = 'Too many failed login attempts. Your account is temporarily locked for 15 minutes.';
            } else {
                $error = "Invalid email or password. ({$remaining} attempt" . ($remaining > 1 ? 's' : '') . " remaining)";
            }
        } elseif ((int)$user['is_blocked'] === 1) {
            $error = 'Your UniSwap account has been suspended by campus administration. Please contact helpdesk.';
        } elseif ((int)$user['email_verified'] === 0) {
            // Unverified email: generate OTP and redirect to verification
            require_once __DIR__ . '/../includes/mailer.php';

            $otp = issue_email_otp($db, (int)$user['id'], 'signup', OTP_EXPIRY_MINUTES * 60);

            send_otp_email($user['email'], $user['full_name'], $otp, 'signup');

            $_SESSION['pending_user_id'] = (int)$user['id'];
            $_SESSION['pending_email']   = $user['email'];
            $_SESSION['pending_name']    = $user['full_name'];
            $_SESSION['otp_purpose']     = 'signup';

            header("Location: " . BASE_URL . "/auth/verify_otp.php");
            exit;
        } else {
            // Successful Authentication
            clear_login_attempts($email);
            session_regenerate_id(true);

            $_SESSION['user_id']    = (int)$user['id'];
            $_SESSION['user_role']  = $user['role'];
            $_SESSION['user_name']  = $user['full_name'];
            $_SESSION['user_email'] = $user['email'];

            log_activity($user['id'], 'User Logged In', $db);

            // Safe Redirection
            $defaultTarget = ($user['role'] === 'admin')
                ? BASE_URL . '/admin/dashboard.php'
                : BASE_URL . '/student/dashboard.php';
            $targetUrl = safe_redirect_url($redirect, $defaultTarget);
            header("Location: " . $targetUrl);
            exit;
        }
    }
}

$pageTitle = 'Login';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-6 col-lg-5">
            <div class="card card-uniswap border-0 shadow-lg p-4 p-md-5">
                <div class="text-center mb-4">
                    <div class="brand-icon-box mx-auto mb-3" style="width:52px; height:52px; font-size:1.6rem;">
                        <i class="bi bi-box-arrow-in-right"></i>
                    </div>
                    <h3 class="fw-bold text-dark">Welcome Back</h3>
                    <p class="text-secondary small">Log in to your UniSwap campus account</p>
                </div>

                <?php if ($error): ?>
                    <div class="alert alert-danger d-flex align-items-center gap-2 border-0 shadow-sm mb-4">
                        <i class="bi bi-exclamation-octagon-fill fs-5"></i>
                        <div><?= e($error) ?></div>
                    </div>
                <?php endif; ?>

                <form method="POST" action="<?= url('auth/login.php') ?>" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="redirect" value="<?= e($redirect) ?>">

                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Registered Email *</label>
                        <div class="input-group">
                            <span class="input-group-text bg-light text-muted"><i class="bi bi-envelope"></i></span>
                            <input type="email" name="email" id="loginEmail" class="form-control" placeholder="name@jecrcu.edu.in" value="<?= e($_POST['email'] ?? '') ?>" required autofocus>
                        </div>
                    </div>

                    <div class="mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="form-label fw-semibold small mb-0">Password *</label>
                            <a href="<?= url('auth/forgot_password.php') ?>" class="small text-primary text-decoration-none">Forgot password?</a>
                        </div>
                        <div class="input-group">
                            <span class="input-group-text bg-light text-muted"><i class="bi bi-shield-lock"></i></span>
                            <input type="password" name="password" id="loginPassword" class="form-control" placeholder="••••••••" required>
                            <button class="btn btn-outline-secondary" type="button" id="toggleLoginPwd"><i class="bi bi-eye"></i></button>
                        </div>
                    </div>

                    <div class="form-check mb-4">
                        <input class="form-check-input" type="checkbox" name="remember" id="rememberMe">
                        <label class="form-check-label small text-secondary" for="rememberMe">
                            Remember this device
                        </label>
                    </div>

                    <button type="submit" class="btn btn-primary w-100 py-2 fs-6 mb-3 shadow-sm">
                        Log In <i class="bi bi-arrow-right ms-1"></i>
                    </button>
                </form>

                <div class="text-center mt-4 pt-3 border-top">
                    <p class="small text-secondary mb-0">
                        New student at JECRC? <a href="<?= url('auth/register.php') ?>" class="fw-bold text-primary">Register Free Here</a>
                    </p>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const emailInput = document.getElementById('loginEmail');
    const pwdInput = document.getElementById('loginPassword');
    const toggleBtn = document.getElementById('toggleLoginPwd');

    toggleBtn.addEventListener('click', function () {
        const isPassword = pwdInput.type === 'password';
        pwdInput.type = isPassword ? 'text' : 'password';
        toggleBtn.innerHTML = isPassword ? '<i class="bi bi-eye-slash"></i>' : '<i class="bi bi-eye"></i>';
    });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
