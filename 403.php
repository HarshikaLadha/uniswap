<?php
/**
 * UniSwap - Custom 403 Forbidden Page
 */

http_response_code(403);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

$currentUser = current_user();
$pageTitle = '403 - Access Forbidden · UniSwap';
require_once __DIR__ . '/includes/header.php';
?>

<div class="container-xl py-5 text-center my-md-5">
    <div class="row justify-content-center">
        <div class="col-lg-6 col-md-8">
            <div class="brand-icon-box mx-auto mb-4" style="width: 100px; height: 100px; font-size: 3rem; background: #fef3c7; color: #b45309;">
                <i class="bi bi-shield-lock-fill"></i>
            </div>
            
            <h1 class="display-3 fw-extrabold text-dark mb-2">403</h1>
            <h3 class="fw-bold text-dark mb-3">Access Restricted</h3>
            <p class="text-secondary mb-4 lead">
                You do not have the required role privileges or verified student status to access this protected area.
            </p>

            <div class="p-3 bg-light rounded border text-start small mb-4">
                <strong>Why am I seeing this?</strong>
                <ul class="mb-0 mt-1 text-muted">
                    <?php if (!$currentUser): ?>
                        <li>You are currently browsing as a guest. Please sign in to access student-only features.</li>
                    <?php elseif ($currentUser['verification_status'] !== 'verified'): ?>
                        <li>Your student ID card has not yet been verified by campus administrators.</li>
                    <?php else: ?>
                        <li>This section is restricted strictly to campus administrators.</li>
                    <?php endif; ?>
                </ul>
            </div>

            <div class="d-flex justify-content-center gap-3 flex-wrap">
                <?php if (!$currentUser): ?>
                    <a href="<?= url('auth/login.php') ?>" class="btn btn-primary px-4 py-2">
                        <i class="bi bi-box-arrow-in-right me-1"></i> Sign In
                    </a>
                <?php elseif ($currentUser['verification_status'] !== 'verified'): ?>
                    <a href="<?= url('student/verification.php') ?>" class="btn btn-warning px-4 py-2 fw-semibold">
                        <i class="bi bi-person-badge me-1"></i> Complete ID Verification
                    </a>
                <?php endif; ?>
                <a href="<?= url('') ?>" class="btn btn-outline-secondary px-4 py-2">
                    <i class="bi bi-house-door me-1"></i> Return Home
                </a>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
