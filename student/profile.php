<?php
/**
 * UniSwap - Student Profile Settings & Public Seller Profile View
 * Profile editing, avatar upload, UPI ID config, password changing, and public reputation display
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/functions.php';

$db = get_db();
$currentUser = current_user();

// Check if viewing someone else's public profile
$viewUserId = (int)($_GET['id'] ?? 0);
$isPublicView = ($viewUserId > 0 && (!$currentUser || (int)$currentUser['id'] !== $viewUserId));

if ($isPublicView) {
    $uStmt = $db->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
    $uStmt->execute([$viewUserId]);
    $targetUser = $uStmt->fetch();

    if (!$targetUser || $targetUser['is_blocked']) {
        http_response_code(404);
        die('Student profile not found.');
    }
} else {
    require_login();
    $targetUser = $currentUser;
}

$errors = [];
$success = '';

// Handle Profile Updates
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$isPublicView) {
    require_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'update_profile') {
        $fullName     = trim($_POST['full_name'] ?? '');
        $phone        = trim($_POST['phone'] ?? '');
        $course       = trim($_POST['course'] ?? '');
        $year         = trim($_POST['year'] ?? '');
        $hostelOrArea = trim($_POST['hostel_or_area'] ?? '');
        $upiId        = trim($_POST['upi_id'] ?? '');

        if (empty($fullName) || strlen($fullName) < 3) {
            $errors['profile'] = 'Full name must have at least 3 characters.';
        } elseif (empty($phone) || !preg_match('/^[6-9]\d{9}$/', $phone)) {
            $errors['profile'] = 'Please enter a valid 10-digit mobile number.';
        } else {
            // Handle avatar upload if present
            $avatarPath = $currentUser['avatar'];
            if (!empty($_FILES['avatar']) && $_FILES['avatar']['error'] !== UPLOAD_ERR_NO_FILE) {
                $upRes = handle_file_upload($_FILES['avatar'], 'avatars', ALLOWED_IMAGE_TYPES);
                if ($upRes['success']) {
                    $avatarPath = $upRes['relative_path'];
                } else {
                    $errors['profile'] = $upRes['error'] ?? 'Failed to upload avatar image.';
                }
            }

            if (empty($errors)) {
                $upd = $db->prepare("
                    UPDATE users
                    SET full_name = ?, phone = ?, course = ?, year = ?, hostel_or_area = ?, upi_id = ?, avatar = ?
                    WHERE id = ?
                ");
                $upd->execute([$fullName, $phone, $course, $year, $hostelOrArea, $upiId ?: null, $avatarPath, $currentUser['id']]);

                log_activity($currentUser['id'], 'Updated Profile Settings', $db);
                $_SESSION['flash_success'] = 'Profile updated successfully!';
                header("Location: " . BASE_URL . "/student/profile.php");
                exit;
            }
        }
    } elseif ($action === 'change_password') {
        $currentPwd = $_POST['current_password'] ?? '';
        $newPwd     = $_POST['new_password'] ?? '';
        $confirmPwd = $_POST['confirm_password'] ?? '';

        // Fetch current password hash
        $pStmt = $db->prepare("SELECT password_hash FROM users WHERE id = ?");
        $pStmt->execute([$currentUser['id']]);
        $hash = $pStmt->fetchColumn();

        if (!password_verify($currentPwd, $hash)) {
            $errors['password'] = 'Current password is incorrect.';
        } elseif (strlen($newPwd) < 8) {
            $errors['password'] = 'New password must be at least 8 characters long.';
        } elseif ($newPwd !== $confirmPwd) {
            $errors['password'] = 'New passwords do not match.';
        } else {
            $newHash = password_hash($newPwd, PASSWORD_DEFAULT);
            $db->prepare("UPDATE users SET password_hash = ? WHERE id = ?")->execute([$newHash, $currentUser['id']]);
            log_activity($currentUser['id'], 'Changed Password', $db);
            $_SESSION['flash_success'] = 'Password changed successfully!';
            header("Location: " . BASE_URL . "/student/profile.php");
            exit;
        }
    }
}

// Fetch Reviews for target user
$revStmt = $db->prepare("
    SELECT r.*, reviewer.full_name AS reviewer_name, reviewer.avatar AS reviewer_avatar, p.title AS product_title
    FROM reviews r
    JOIN orders o ON r.order_id = o.id
    JOIN products p ON o.product_id = p.id
    JOIN users reviewer ON r.reviewer_id = reviewer.id
    WHERE r.reviewee_id = ?
    ORDER BY r.id DESC
");
$revStmt->execute([$targetUser['id']]);
$reviews = $revStmt->fetchAll();

$avgRating = 0.0;
if (!empty($reviews)) {
    $sum = array_sum(array_column($reviews, 'rating'));
    $avgRating = round($sum / count($reviews), 1);
}

// Fetch active listings for target user
$prodStmt = $db->prepare("
    SELECT p.*, c.name AS category_name,
           (SELECT image_path FROM product_images WHERE product_id = p.id ORDER BY is_primary DESC, id ASC LIMIT 1) AS image_path
    FROM products p
    JOIN categories c ON p.category_id = c.id
    WHERE p.seller_id = ? AND p.status = 'available'
    ORDER BY p.id DESC
");
$prodStmt->execute([$targetUser['id']]);
$activeListings = $prodStmt->fetchAll();

// Fetch items sold count
$soldStmt = $db->prepare("SELECT COUNT(*) FROM orders WHERE seller_id = ? AND order_status = 'completed'");
$soldStmt->execute([$targetUser['id']]);
$itemsSoldCount = (int)$soldStmt->fetchColumn();
if ($itemsSoldCount === 0) {
    $soldProdStmt = $db->prepare("SELECT COUNT(*) FROM products WHERE seller_id = ? AND status = 'sold'");
    $soldProdStmt->execute([$targetUser['id']]);
    $itemsSoldCount = (int)$soldProdStmt->fetchColumn();
}

$pageTitle = $isPublicView ? $targetUser['full_name'] . ' • Student Profile' : 'Profile Settings';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container py-4">
    <!-- Profile Banner Card -->
    <div class="card card-uniswap border-0 shadow-sm p-4 mb-4">
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-3">
            <div class="d-flex align-items-center gap-3">
                <img src="<?= $targetUser['avatar'] ? asset($targetUser['avatar']) : asset('assets/img/avatars/user1.png') ?>" alt="<?= e($targetUser['full_name']) ?>" class="rounded-circle border border-3 border-primary" width="76" height="76" style="object-fit:cover;">
                <div>
                    <div class="d-flex align-items-center gap-2">
                        <h4 class="fw-bold text-dark mb-0"><?= e($targetUser['full_name']) ?></h4>
                        <?php if ($targetUser['verification_status'] === 'verified'): ?>
                            <span class="badge-verified-student"><i class="bi bi-patch-check-fill"></i> Verified Student</span>
                        <?php else: ?>
                            <span class="badge-unverified"><i class="bi bi-clock-history"></i> Unverified</span>
                        <?php endif; ?>
                    </div>
                    <div class="text-secondary small mt-1">
                        <?= e($targetUser['course']) ?> (<?= e($targetUser['year']) ?>) • <?= e($targetUser['university_id_no']) ?>
                    </div>
                    <div class="small text-muted mt-1">
                        <i class="bi bi-geo-alt"></i> <?= e($targetUser['hostel_or_area']) ?>, <?= e($targetUser['city']) ?>
                        • Member since <?= date('M Y', strtotime($targetUser['created_at'])) ?>
                    </div>
                </div>
            </div>

            <!-- Stats & Reputation Pills -->
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <div class="p-3 bg-light rounded-3 border text-center" style="min-width: 95px;">
                    <div class="fs-5 fw-bold text-primary"><?= count($activeListings) ?></div>
                    <div class="small text-muted" style="font-size:0.75rem;">Active Listings</div>
                </div>
                <div class="p-3 bg-light rounded-3 border text-center" style="min-width: 95px;">
                    <div class="fs-5 fw-bold text-success"><?= $itemsSoldCount ?></div>
                    <div class="small text-muted" style="font-size:0.75rem;">Items Sold</div>
                </div>
                <div class="p-3 bg-light rounded-3 border text-center" style="min-width: 95px;">
                    <div class="text-warning fs-5 fw-bold d-flex align-items-center justify-content-center gap-1">
                        <i class="bi bi-star-fill"></i>
                        <span><?= $avgRating > 0 ? $avgRating : 'New' ?></span>
                    </div>
                    <div class="small text-muted" style="font-size:0.75rem;">
                        <?= count($reviews) ?> Review<?= count($reviews) !== 1 ? 's' : '' ?>
                    </div>
                </div>
                <?php if ($isPublicView && $currentUser): ?>
                    <button type="button" class="btn btn-outline-danger btn-sm ms-1" data-bs-toggle="modal" data-bs-target="#reportUserModal">
                        <i class="bi bi-flag me-1"></i> Report User
                    </button>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <?php if (!$isPublicView): ?>
        <!-- Editable Settings Tabs -->
        <div class="row g-4">
            <div class="col-lg-7">
                <div class="card card-uniswap border-0 shadow-sm p-4 mb-4">
                    <h5 class="fw-bold text-dark mb-3">Edit Profile Details</h5>

                    <?php if (!empty($errors['profile'])): ?>
                        <div class="alert alert-danger small mb-3"><?= e($errors['profile']) ?></div>
                    <?php endif; ?>

                    <form method="POST" action="<?= url('student/profile.php') ?>" enctype="multipart/form-data">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="update_profile">

                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Full Name *</label>
                                <input type="text" name="full_name" class="form-control form-control-sm" value="<?= e($targetUser['full_name']) ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Mobile Number *</label>
                                <input type="tel" name="phone" maxlength="10" class="form-control form-control-sm" value="<?= e($targetUser['phone']) ?>" required>
                            </div>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Course</label>
                                <input type="text" name="course" class="form-control form-control-sm" value="<?= e($targetUser['course']) ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Year / Semester</label>
                                <input type="text" name="year" class="form-control form-control-sm" value="<?= e($targetUser['year']) ?>" required>
                            </div>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Hostel / Campus Area</label>
                                <input type="text" name="hostel_or_area" class="form-control form-control-sm" value="<?= e($targetUser['hostel_or_area']) ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">UPI ID (For Checkout QR)</label>
                                <input type="text" name="upi_id" class="form-control form-control-sm" value="<?= e($targetUser['upi_id'] ?? '') ?>" placeholder="e.g. yourname@okhdfcbank">
                                <div class="form-text" style="font-size:0.7rem;">Enables buyers to scan & pay directly to your account.</div>
                            </div>
                        </div>

                        <div class="mb-4">
                            <label class="form-label small fw-semibold">Profile Avatar Photo</label>
                            <input type="file" name="avatar" class="form-control form-control-sm" accept=".jpg,.jpeg,.png,.webp">
                        </div>

                        <button type="submit" class="btn btn-primary btn-sm px-4 py-2">
                            <i class="bi bi-save me-1"></i> Save Profile Details
                        </button>
                    </form>
                </div>
            </div>

            <!-- Password Change Column -->
            <div class="col-lg-5">
                <div class="card card-uniswap border-0 shadow-sm p-4 mb-4">
                    <h5 class="fw-bold text-dark mb-3">Change Password</h5>

                    <?php if (!empty($errors['password'])): ?>
                        <div class="alert alert-danger small mb-3"><?= e($errors['password']) ?></div>
                    <?php endif; ?>

                    <form method="POST" action="<?= url('student/profile.php') ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="change_password">

                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Current Password *</label>
                            <input type="password" name="current_password" class="form-control form-control-sm" required>
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-semibold">New Password (Min 8 chars) *</label>
                            <input type="password" name="new_password" class="form-control form-control-sm" required>
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Confirm New Password *</label>
                            <input type="password" name="confirm_password" class="form-control form-control-sm" required>
                        </div>

                        <button type="submit" class="btn btn-outline-primary btn-sm px-4 py-2">
                            Update Password
                        </button>
                    </form>
                </div>

                <div class="card card-uniswap border-0 shadow-sm p-3">
                    <div class="fw-bold small text-dark mb-1">Public Profile Link</div>
                    <div class="small text-muted mb-2">Share your verified student profile with buyers:</div>
                    <a href="<?= url('student/profile.php?id=' . $currentUser['id']) ?>" class="small text-primary text-decoration-none">
                        <?= url('student/profile.php?id=' . $currentUser['id']) ?> <i class="bi bi-box-arrow-up-right ms-1"></i>
                    </a>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Peer Reviews & Active Listings Tabs -->
    <div class="row g-4 mt-2">
        <!-- Active Listings by this Student -->
        <div class="col-lg-6">
            <div class="card card-uniswap border-0 shadow-sm p-4 h-100">
                <h5 class="fw-bold text-dark mb-3">Active Listings by <?= e($targetUser['full_name']) ?> (<?= count($activeListings) ?>)</h5>
                <?php if (!empty($activeListings)): ?>
                    <div class="list-group list-group-flush">
                        <?php foreach ($activeListings as $al): ?>
                            <a href="<?= url('products/view.php?id=' . $al['id']) ?>" class="list-group-item list-group-item-action p-2 d-flex align-items-center gap-3">
                                <img src="<?= asset($al['image_path'] ?: 'assets/img/demo/cycle_1.jpg') ?>" class="rounded-2 border" width="48" height="48" style="object-fit:cover;" alt="Photo">
                                <div class="flex-grow-1 overflow-hidden">
                                    <div class="fw-semibold text-dark text-truncate small"><?= e($al['title']) ?></div>
                                    <div class="small text-muted"><?= e($al['category_name']) ?></div>
                                </div>
                                <div class="fw-bold text-primary small"><?= format_price($al['price']) ?></div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="small text-muted mb-0">No items currently available for sale.</p>
                <?php endif; ?>
            </div>
        </div>

        <!-- Student Reviews -->
        <div class="col-lg-6">
            <div class="card card-uniswap border-0 shadow-sm p-4 h-100">
                <h5 class="fw-bold text-dark mb-3">Student Peer Reviews (<?= count($reviews) ?>)</h5>
                <?php if (!empty($reviews)): ?>
                    <div class="d-flex flex-column gap-3">
                        <?php foreach ($reviews as $r): ?>
                            <div class="p-3 bg-light rounded-3 border">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <div class="fw-semibold text-dark small"><?= e($r['reviewer_name']) ?></div>
                                    <div class="star-rating" style="font-size:0.8rem;">
                                        <?php for ($s = 1; $s <= 5; $s++): ?>
                                            <i class="bi bi-star-fill <?= $s <= $r['rating'] ? 'text-warning' : 'text-muted' ?>"></i>
                                        <?php endfor; ?>
                                    </div>
                                </div>
                                <div class="text-muted small mb-1" style="font-size:0.75rem;">Item: <?= e($r['product_title']) ?> • <?= date('M j, Y', strtotime($r['created_at'])) ?></div>
                                <?php if (!empty($r['comment'])): ?>
                                    <p class="small text-secondary mb-0 fst-italic">"<?= e($r['comment']) ?>"</p>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="small text-muted mb-0">No peer reviews received yet. Reviews unlock after completed orders.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php if ($isPublicView && $currentUser): ?>
<!-- Report User Modal -->
<div class="modal fade" id="reportUserModal" tabindex="-1" aria-labelledby="reportUserModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius:16px;">
            <div class="modal-header border-bottom-0 pt-4 px-4">
                <h5 class="modal-title fw-bold" id="reportUserModalLabel">Report User: <?= e($targetUser['full_name']) ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body px-4">
                <form id="profileReportUserForm">
                    <input type="hidden" name="user_id" value="<?= (int)$targetUser['id'] ?>">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Reason for reporting *</label>
                        <select name="reason" class="form-select" required>
                            <option value="Harassment or abusive behavior">Harassment or abusive behavior</option>
                            <option value="Suspected scam or fraud attempt">Suspected scam or fraud attempt</option>
                            <option value="Fake student identity or impersonation">Fake student identity or impersonation</option>
                            <option value="Repeated no-show at campus meetup">Repeated no-show at campus meetup</option>
                            <option value="Other university policy violation">Other university policy violation</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Additional Details (Optional)</label>
                        <textarea name="details" class="form-control" rows="3" placeholder="Provide any context for campus moderators..."></textarea>
                    </div>
                    <button type="submit" class="btn btn-danger w-100 py-2">Submit User Report</button>
                </form>
            </div>
        </div>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('profileReportUserForm');
    if (form) {
        form.addEventListener('submit', async function (e) {
            e.preventDefault();
            const res = await UniSwap.fetch(`${window.UNISWAP_BASE_URL}/api/report.php`, {
                method: 'POST',
                body: new URLSearchParams(new FormData(form))
            });
            const modal = bootstrap.Modal.getInstance(document.getElementById('reportUserModal'));
            if (modal) modal.hide();
            if (res.success) {
                UniSwap.toast(res.message || 'Report submitted.', 'success', 'Report Submitted');
                form.reset();
            } else {
                UniSwap.toast(res.message || 'Could not submit report.', 'danger');
            }
        });
    }
});
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
