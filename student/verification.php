<?php
/**
 * UniSwap - Student ID Verification Portal
 * Student ID card upload with live preview, university email check, and status badge tracking
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/functions.php';

require_login();
$currentUser = current_user();
$db = get_db();

// Fetch latest verification record
$vStmt = $db->prepare("SELECT * FROM student_verifications WHERE user_id = ? ORDER BY id DESC LIMIT 1");
$vStmt->execute([$currentUser['id']]);
$verification = $vStmt->fetch();

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $uniEmail = strtolower(trim($_POST['university_email'] ?? ''));

    if (!empty($uniEmail) && !filter_var($uniEmail, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid university email address.';
    } elseif (!isset($_FILES['id_card_image']) || $_FILES['id_card_image']['error'] === UPLOAD_ERR_NO_FILE) {
        $error = 'Please select and upload a clear photo of your student ID card.';
    } else {
        $uploadResult = handle_file_upload($_FILES['id_card_image'], 'id_cards', ALLOWED_IMAGE_TYPES);

        if (!$uploadResult['success']) {
            $error = $uploadResult['error'];
        } else {
            $idCardPath = $uploadResult['relative_path'];

            // Insert into student_verifications
            $insStmt = $db->prepare("
                INSERT INTO student_verifications (user_id, id_card_image, university_email, status, created_at)
                VALUES (?, ?, ?, 'pending', ?)
            ");
            $insStmt->execute([
                $currentUser['id'],
                $idCardPath,
                $uniEmail ?: $currentUser['email'],
                date('Y-m-d H:i:s')
            ]);

            // Update user status to pending
            $updUser = $db->prepare("UPDATE users SET verification_status = 'pending' WHERE id = ?");
            $updUser->execute([$currentUser['id']]);

            log_activity($currentUser['id'], 'Uploaded Student ID for Verification', $db);

            // Re-fetch updated verification
            $vStmt->execute([$currentUser['id']]);
            $verification = $vStmt->fetch();
            $currentUser['verification_status'] = 'pending';

            $success = 'Your student ID card has been submitted successfully! Campus administrators will review and verify your identity shortly.';
        }
    }
}

$pageTitle = 'Student ID Verification';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-lg-8">
            <!-- Header Banner -->
            <div class="card card-uniswap border-0 shadow-sm p-4 mb-4">
                <div class="d-flex align-items-center justify-content-between flex-wrap gap-3">
                    <div class="d-flex align-items-center gap-3">
                        <div class="brand-icon-box" style="width:50px; height:50px; font-size:1.5rem;">
                            <i class="bi bi-person-badge"></i>
                        </div>
                        <div>
                            <h4 class="fw-bold mb-1">JECRC Student Verification</h4>
                            <p class="text-secondary small mb-0">Build trust and unlock complete marketplace buying & listing features</p>
                        </div>
                    </div>
                    <div>
                        <?php if ($currentUser['verification_status'] === 'verified'): ?>
                            <span class="badge bg-success fs-6 px-3 py-2 rounded-pill"><i class="bi bi-patch-check-fill me-1"></i> Verified Student</span>
                        <?php elseif ($currentUser['verification_status'] === 'pending'): ?>
                            <span class="badge bg-warning text-dark fs-6 px-3 py-2 rounded-pill"><i class="bi bi-clock-history me-1"></i> Pending Admin Review</span>
                        <?php elseif ($currentUser['verification_status'] === 'rejected'): ?>
                            <span class="badge bg-danger fs-6 px-3 py-2 rounded-pill"><i class="bi bi-x-circle-fill me-1"></i> Submission Rejected</span>
                        <?php else: ?>
                            <span class="badge bg-secondary fs-6 px-3 py-2 rounded-pill"><i class="bi bi-exclamation-circle me-1"></i> Unverified</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <?php if ($success): ?>
                <div class="alert alert-success d-flex align-items-center gap-2 border-0 shadow-sm mb-4">
                    <i class="bi bi-check-circle-fill fs-5"></i>
                    <div><?= e($success) ?></div>
                </div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="alert alert-danger d-flex align-items-center gap-2 border-0 shadow-sm mb-4">
                    <i class="bi bi-exclamation-octagon-fill fs-5"></i>
                    <div><?= e($error) ?></div>
                </div>
            <?php endif; ?>

            <!-- Status Details Card -->
            <?php if ($currentUser['verification_status'] === 'verified'): ?>
                <div class="card card-uniswap border-0 shadow-sm p-4 p-md-5 mb-4 text-center">
                    <div class="text-success mb-3">
                        <i class="bi bi-check-circle-fill" style="font-size: 4rem;"></i>
                    </div>
                    <h3 class="fw-bold text-dark">Identity Fully Verified</h3>
                    <p class="text-secondary mb-4 mx-auto" style="max-width: 500px;">
                        Your JECRC University Student ID card has been verified by the administrative team. Your listings will display the trusted <strong>Verified Student</strong> badge.
                    </p>

                    <div class="row justify-content-center text-start">
                        <div class="col-md-8">
                            <div class="p-3 rounded-3 bg-light border">
                                <div class="row g-2 small">
                                    <div class="col-sm-4 text-muted">Student Name:</div>
                                    <div class="col-sm-8 fw-semibold"><?= e($currentUser['full_name']) ?></div>
                                    <div class="col-sm-4 text-muted">University ID:</div>
                                    <div class="col-sm-8 fw-semibold"><?= e($currentUser['university_id_no']) ?></div>
                                    <div class="col-sm-4 text-muted">Course & Year:</div>
                                    <div class="col-sm-8 fw-semibold"><?= e($currentUser['course']) ?> (<?= e($currentUser['year']) ?>)</div>
                                    <div class="col-sm-4 text-muted">Review Note:</div>
                                    <div class="col-sm-8 text-success fst-italic"><?= e($verification['admin_note'] ?? 'Identity validated against university records.') ?></div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="mt-4">
                        <a href="<?= url('products/create.php') ?>" class="btn btn-primary px-4 py-2 me-2">
                            <i class="bi bi-plus-circle me-1"></i> List an Item for Sale
                        </a>
                        <a href="<?= url('products/browse.php') ?>" class="btn btn-outline-primary px-4 py-2">
                            Browse Marketplace
                        </a>
                    </div>
                </div>

            <?php elseif ($currentUser['verification_status'] === 'pending'): ?>
                <div class="card card-uniswap border-0 shadow-sm p-4 p-md-5 mb-4 text-center">
                    <div class="text-warning mb-3">
                        <i class="bi bi-hourglass-split" style="font-size: 4rem;"></i>
                    </div>
                    <h3 class="fw-bold text-dark">Verification in Review</h3>
                    <p class="text-secondary mb-4 mx-auto" style="max-width: 520px;">
                        Your student ID card scan was submitted on <strong><?= date('M j, Y \a\t g:i A', strtotime($verification['created_at'])) ?></strong>. Our campus administrators review uploads to ensure a safe community for all students.
                    </p>

                    <div class="alert alert-info border-0 shadow-sm mx-auto text-start mb-4" style="max-width: 550px;">
                        <div class="d-flex gap-2">
                            <i class="bi bi-info-circle-fill fs-5 text-primary"></i>
                            <div class="small">
                                While verification is pending, you can freely browse, search items, and save products to your wishlist. Once verified, listing and purchasing will activate automatically.
                            </div>
                        </div>
                    </div>

                    <?php if ($verification && !empty($verification['id_card_image'])): ?>
                        <div class="mb-4">
                            <label class="form-label small text-muted fw-semibold">Submitted ID Document:</label>
                            <div>
                                <img src="<?= url('serve_file.php?type=id_card&id=' . $verification['id']) ?>" alt="Submitted Student ID" class="img-thumbnail rounded-3 shadow-sm" style="max-height: 220px; object-fit: contain;">
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

            <?php else: ?>
                <!-- Unverified or Rejected: Upload Form -->
                <?php if ($currentUser['verification_status'] === 'rejected' && !empty($verification['admin_note'])): ?>
                    <div class="alert alert-danger border-0 shadow-sm mb-4">
                        <div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle-fill me-1"></i> Previous Submission Rejected</div>
                        <div class="small">Admin Note: <?= e($verification['admin_note']) ?></div>
                        <div class="small mt-1 text-muted">Please ensure your full name, student ID number, and photo are clearly visible.</div>
                    </div>
                <?php endif; ?>

                <div class="card card-uniswap border-0 shadow-sm p-4 p-md-5">
                    <h5 class="fw-bold mb-3">Upload JECRC University Student ID Card</h5>
                    <p class="text-secondary small mb-4">
                        Please upload a clear photograph or scanned copy of your official college identity card (front side showing name, roll number, and academic year).
                    </p>

                    <form method="POST" action="<?= url('student/verification.php') ?>" enctype="multipart/form-data">
                        <?= csrf_field() ?>

                        <!-- Dropzone Area -->
                        <div class="mb-4">
                            <div class="dropzone-box" id="idCardDropzone">
                                <i class="bi bi-cloud-arrow-up fs-1 text-primary mb-2"></i>
                                <h6 class="fw-bold mb-1">Click to browse or drag & drop ID card photo</h6>
                                <p class="text-muted small mb-0">Supported formats: JPG, PNG, WebP (Max 5 MB)</p>
                                <input type="file" name="id_card_image" id="idCardFileInput" class="d-none" accept=".jpg,.jpeg,.png,.webp" required>
                            </div>

                            <!-- Live Preview Area -->
                            <div id="idCardPreviewContainer" class="mt-3 text-center d-none">
                                <div class="position-relative d-inline-block">
                                    <img id="idCardPreviewImg" src="#" alt="ID Card Preview" class="img-thumbnail rounded-3 shadow-sm" style="max-height: 260px;">
                                    <button type="button" class="btn btn-sm btn-danger position-absolute top-0 end-0 m-1 rounded-circle" id="removeIdCardBtn" title="Remove image">
                                        <i class="bi bi-x"></i>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- University Official Email (Optional) -->
                        <div class="mb-4">
                            <label class="form-label fw-semibold small">University Official Email (Optional)</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light text-muted"><i class="bi bi-envelope-at"></i></span>
                                <input type="email" name="university_email" class="form-control" placeholder="your_name@jecrcu.edu.in" value="<?= e($currentUser['email']) ?>">
                            </div>
                            <div class="form-text" style="font-size:0.75rem;">If you registered with a personal Gmail/email, provide your institutional email here for faster approval.</div>
                        </div>

                        <div class="p-3 bg-light rounded-3 mb-4 small text-secondary">
                            <div class="fw-semibold text-dark mb-1"><i class="bi bi-shield-check text-primary me-1"></i> Privacy & Protection Guarantee:</div>
                            Your uploaded ID card is stored in a private, encrypted storage vault inaccessible to the public. It is only accessible to authorized university moderators via secure authentication.
                        </div>

                        <button type="submit" class="btn btn-primary w-100 py-2 fs-6 shadow-sm">
                            Submit ID Card for Verification <i class="bi bi-arrow-right ms-1"></i>
                        </button>
                    </form>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const dropzone = document.getElementById('idCardDropzone');
    const fileInput = document.getElementById('idCardFileInput');
    const previewContainer = document.getElementById('idCardPreviewContainer');
    const previewImg = document.getElementById('idCardPreviewImg');
    const removeBtn = document.getElementById('removeIdCardBtn');

    if (!dropzone || !fileInput) return;

    dropzone.addEventListener('click', () => fileInput.click());

    ['dragenter', 'dragover'].forEach(name => {
        dropzone.addEventListener(name, (e) => {
            e.preventDefault();
            dropzone.classList.add('dragover');
        });
    });

    ['dragleave', 'drop'].forEach(name => {
        dropzone.addEventListener(name, (e) => {
            e.preventDefault();
            dropzone.classList.remove('dragover');
        });
    });

    dropzone.addEventListener('drop', (e) => {
        if (e.dataTransfer.files && e.dataTransfer.files[0]) {
            fileInput.files = e.dataTransfer.files;
            handleFileSelect(fileInput.files[0]);
        }
    });

    fileInput.addEventListener('change', () => {
        if (fileInput.files && fileInput.files[0]) {
            handleFileSelect(fileInput.files[0]);
        }
    });

    function handleFileSelect(file) {
        if (!file.type.match('image.*')) {
            if (window.UniSwap) UniSwap.toast('Please select an image file (JPG, PNG, or WebP).', 'warning', 'Invalid Format');
            return;
        }
        if (file.size > 5 * 1024 * 1024) {
            if (window.UniSwap) UniSwap.toast('File exceeds 5MB size limit.', 'warning', 'File Too Large');
            return;
        }

        const reader = new FileReader();
        reader.onload = function (e) {
            previewImg.src = e.target.result;
            previewContainer.classList.remove('d-none');
            dropzone.classList.add('d-none');
        };
        reader.readAsDataURL(file);
    }

    if (removeBtn) {
        removeBtn.addEventListener('click', () => {
            fileInput.value = '';
            previewImg.src = '#';
            previewContainer.classList.add('d-none');
            dropzone.classList.remove('d-none');
        });
    }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
