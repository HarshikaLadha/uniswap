<?php
/**
 * UniSwap - Password Reset Submission
 * Sets new password after OTP verification has been satisfied
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/functions.php';

$userId = $_SESSION['reset_authorized_user_id'] ?? null;
if (!$userId) {
    header("Location: " . BASE_URL . "/auth/login.php");
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $newPassword     = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if (strlen($newPassword) < 8) {
        $error = 'New password must be at least 8 characters long.';
    } elseif ($newPassword !== $confirmPassword) {
        $error = 'Passwords do not match.';
    } else {
        $db = get_db();
        $hash = password_hash($newPassword, PASSWORD_DEFAULT);

        $stmt = $db->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
        $stmt->execute([$hash, $userId]);

        log_activity($userId, 'Password Reset Completed', $db);
        unset($_SESSION['reset_authorized_user_id']);

        $_SESSION['flash_success'] = 'Your password has been reset successfully! You can now log in.';
        header("Location: " . BASE_URL . "/auth/login.php");
        exit;
    }
}

$pageTitle = 'Set New Password';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-6 col-lg-5">
            <div class="card card-uniswap border-0 shadow-lg p-4 p-md-5">
                <div class="text-center mb-4">
                    <div class="brand-icon-box mx-auto mb-3" style="width:52px; height:52px; font-size:1.6rem;">
                        <i class="bi bi-shield-check"></i>
                    </div>
                    <h3 class="fw-bold text-dark">Create New Password</h3>
                    <p class="text-secondary small">Choose a strong password with at least 8 characters</p>
                </div>

                <?php if ($error): ?>
                    <div class="alert alert-danger d-flex align-items-center gap-2 border-0 shadow-sm mb-4">
                        <i class="bi bi-exclamation-triangle-fill fs-5"></i>
                        <div><?= e($error) ?></div>
                    </div>
                <?php endif; ?>

                <form method="POST" action="<?= url('auth/reset_password.php') ?>">
                    <?= csrf_field() ?>

                    <div class="mb-3">
                        <label class="form-label fw-semibold small">New Password *</label>
                        <div class="input-group">
                            <span class="input-group-text bg-light text-muted"><i class="bi bi-shield-lock"></i></span>
                            <input type="password" name="password" id="resetPwd" class="form-control" placeholder="Min 8 characters" required autofocus>
                            <button class="btn btn-outline-secondary" type="button" id="toggleResetPwd"><i class="bi bi-eye"></i></button>
                        </div>
                    </div>

                    <div class="mb-4">
                        <label class="form-label fw-semibold small">Confirm New Password *</label>
                        <div class="input-group">
                            <span class="input-group-text bg-light text-muted"><i class="bi bi-shield-check"></i></span>
                            <input type="password" name="confirm_password" id="resetConfirmPwd" class="form-control" placeholder="Repeat new password" required>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary w-100 py-2 fs-6 mb-3 shadow-sm">
                        Update Password & Log In <i class="bi bi-arrow-right ms-1"></i>
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const pwdInput = document.getElementById('resetPwd');
    const toggleBtn = document.getElementById('toggleResetPwd');
    toggleBtn.addEventListener('click', function () {
        const isPassword = pwdInput.type === 'password';
        pwdInput.type = isPassword ? 'text' : 'password';
        toggleBtn.innerHTML = isPassword ? '<i class="bi bi-eye-slash"></i>' : '<i class="bi bi-eye"></i>';
    });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
