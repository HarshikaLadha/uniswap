<?php
/**
 * UniSwap - Create Product Listing
 * Multi-image drag & drop upload, GD thumbnailing, purchase proof attachment, and live price suggestion
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/price_engine.php';

// Only verified students (or admin) can create listings
require_verified_student();
$currentUser = current_user();
$db = get_db();

// Fetch categories
$catsStmt = $db->query("SELECT id, name, slug, depreciation_rate_per_year FROM categories ORDER BY name ASC");
$categories = $catsStmt->fetchAll();

// Handle Relisting carry-over strictly from a completed purchase owned by current user
$relistFromId = (int)($_GET['relist_from'] ?? $_POST['relist_from'] ?? 0);
$relistSourceProduct = null;
if ($relistFromId > 0) {
    $rsStmt = $db->prepare("
        SELECT p.*
        FROM products p
        JOIN orders o ON o.product_id = p.id
        WHERE p.id = ? AND o.buyer_id = ? AND o.order_status = 'completed'
        LIMIT 1
    ");
    $rsStmt->execute([$relistFromId, $currentUser['id']]);
    $relistSourceProduct = $rsStmt->fetch();
    if (!$relistSourceProduct && !is_admin()) {
        $relistFromId = 0;
    } elseif (!$relistSourceProduct && is_admin()) {
        $admRs = $db->prepare("SELECT * FROM products WHERE id = ? LIMIT 1");
        $admRs->execute([$relistFromId]);
        $relistSourceProduct = $admRs->fetch();
        if (!$relistSourceProduct) {
            $relistFromId = 0;
        }
    }
}

$errors = [];
$formData = [
    'title'                  => $relistSourceProduct ? $relistSourceProduct['title'] : '',
    'category_id'            => $relistSourceProduct ? $relistSourceProduct['category_id'] : ($categories[0]['id'] ?? 1),
    'description'            => $relistSourceProduct ? $relistSourceProduct['description'] : '',
    'price'                  => '',
    'claimed_original_price' => $relistSourceProduct ? $relistSourceProduct['claimed_original_price'] : '',
    'purchase_year'          => $relistSourceProduct ? $relistSourceProduct['purchase_year'] : date('Y') - 1,
    'condition'              => $relistSourceProduct ? $relistSourceProduct['condition'] : 'good',
    'campus_location'        => $currentUser['hostel_or_area'] ?? 'JECRC Campus',
    'city'                   => 'Jaipur'
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $formData['title']                  = trim($_POST['title'] ?? '');
    $formData['category_id']            = (int)($_POST['category_id'] ?? 0);
    $formData['description']            = trim($_POST['description'] ?? '');
    $formData['price']                  = (float)($_POST['price'] ?? 0);
    $formData['claimed_original_price'] = (float)($_POST['claimed_original_price'] ?? 0);
    $formData['purchase_year']          = (int)($_POST['purchase_year'] ?? date('Y'));
    $formData['condition']              = trim($_POST['condition'] ?? 'good');
    $formData['campus_location']        = trim($_POST['campus_location'] ?? '');
    $formData['city']                   = trim($_POST['city'] ?? 'Jaipur');
    $primaryIndex                       = (int)($_POST['primary_image_index'] ?? 0);

    // Validation
    if (empty($formData['title']) || strlen($formData['title']) < 5) {
        $errors['title'] = 'Please enter a descriptive product title (at least 5 characters).';
    }

    if ($formData['category_id'] <= 0) {
        $errors['category_id'] = 'Please select a valid category.';
    }

    if (empty($formData['description']) || strlen($formData['description']) < 15) {
        $errors['description'] = 'Please provide detailed item information (at least 15 characters).';
    }

    if ($formData['price'] <= 0) {
        $errors['price'] = 'Please enter a valid asking price greater than 0.';
    }

    if ($formData['claimed_original_price'] <= 0) {
        $errors['claimed_original_price'] = 'Please enter the estimated original purchase price.';
    }

    if ($formData['purchase_year'] < 2015 || $formData['purchase_year'] > (int)date('Y')) {
        $errors['purchase_year'] = 'Please enter a realistic purchase year.';
    }

    if (empty($formData['campus_location'])) {
        $errors['campus_location'] = 'Campus meetup location is required.';
    }

    // Validate images: at least 1 image required unless relisting from a product with existing images
    $hasUploadedImages = !empty($_FILES['images']) && !empty($_FILES['images']['name'][0]);
    $relistImages = [];
    if ($relistFromId > 0 && !$hasUploadedImages) {
        $riStmt = $db->prepare("SELECT image_path, thumbnail_path, is_primary, sort_order FROM product_images WHERE product_id = ? ORDER BY is_primary DESC, sort_order ASC");
        $riStmt->execute([$relistFromId]);
        $relistImages = $riStmt->fetchAll();
    }
    if (!$hasUploadedImages && empty($relistImages)) {
        $errors['images'] = 'Please upload at least one clear photograph of your item.';
    }

    if (empty($errors)) {
        try {
            $db->beginTransaction();

            $hasProof = !empty($_FILES['proof_file']) && $_FILES['proof_file']['error'] === UPLOAD_ERR_OK;
            $originalPriceStatus = 'unverified';

            $now = date('Y-m-d H:i:s');

            // Insert Product record
            $stmt = $db->prepare("
                INSERT INTO products (
                    seller_id, category_id, title, description, price,
                    claimed_original_price, original_price_status, purchase_year,
                    `condition`, campus_location, city, status, views, created_at, updated_at
                ) VALUES (
                    ?, ?, ?, ?, ?,
                    ?, ?, ?,
                    ?, ?, ?, 'available', 0, ?, ?
                )
            ");
            $stmt->execute([
                $currentUser['id'],
                $formData['category_id'],
                $formData['title'],
                $formData['description'],
                $formData['price'],
                $formData['claimed_original_price'],
                $originalPriceStatus,
                $formData['purchase_year'],
                $formData['condition'],
                $formData['campus_location'],
                $formData['city'],
                $now,
                $now
            ]);

            $productId = (int)$db->lastInsertId();

            // Handle multi-image upload (up to 6 images), or carry over relist source images
            $totalImages = !empty($_FILES['images']['name'][0]) ? count($_FILES['images']['name']) : 0;
            $uploadedCount = 0;

            for ($i = 0; $i < min(6, $totalImages); $i++) {
                if ($_FILES['images']['error'][$i] === UPLOAD_ERR_OK) {
                    $fileItem = [
                        'name'     => $_FILES['images']['name'][$i],
                        'type'     => $_FILES['images']['type'][$i],
                        'tmp_name' => $_FILES['images']['tmp_name'][$i],
                        'error'    => $_FILES['images']['error'][$i],
                        'size'     => $_FILES['images']['size'][$i]
                    ];

                    $uploadRes = handle_file_upload($fileItem, 'products', ALLOWED_IMAGE_TYPES);
                    if ($uploadRes['success']) {
                        $isPrimary = ($i === $primaryIndex || ($uploadedCount === 0 && $primaryIndex >= $totalImages)) ? 1 : 0;

                        // Create thumbnail via GD; fallback to original image if GD is unavailable
                        $fullSource = $uploadRes['full_path'];
                        $thumbFilename = 'thumb_' . $uploadRes['filename'];
                        $thumbPath = dirname($fullSource) . DIRECTORY_SEPARATOR . $thumbFilename;
                        $relativeThumb = create_thumbnail($fullSource, $thumbPath, 450, 350)
                            ? 'uploads/products/' . $thumbFilename
                            : $uploadRes['relative_path'];

                        $imgStmt = $db->prepare("
                            INSERT INTO product_images (product_id, image_path, thumbnail_path, is_primary, sort_order)
                            VALUES (?, ?, ?, ?, ?)
                        ");
                        $imgStmt->execute([$productId, $uploadRes['relative_path'], $relativeThumb, $isPrimary, $uploadedCount + 1]);
                        $uploadedCount++;
                    }
                }
            }

            if ($uploadedCount === 0 && !empty($relistImages)) {
                $carryStmt = $db->prepare("
                    INSERT INTO product_images (product_id, image_path, thumbnail_path, is_primary, sort_order)
                    VALUES (?, ?, ?, ?, ?)
                ");
                foreach ($relistImages as $ri) {
                    $carryStmt->execute([$productId, $ri['image_path'], $ri['thumbnail_path'], $ri['is_primary'], $ri['sort_order']]);
                }
            }

            // Ensure at least one primary image is set
            $db->exec("UPDATE product_images SET is_primary = 1 WHERE product_id = {$productId} LIMIT 1");

            // Handle optional purchase proof upload
            $proofId = null;
            if ($hasProof) {
                $proofRes = handle_file_upload($_FILES['proof_file'], 'proofs', ALLOWED_PROOF_TYPES);
                if ($proofRes['success']) {
                    $proofType = in_array($_POST['proof_type'] ?? '', ['bill', 'invoice', 'warranty', 'screenshot']) ? $_POST['proof_type'] : 'bill';
                    $pStmt = $db->prepare("
                        INSERT INTO purchase_proofs (product_id, file_path, proof_type, verified_by_admin, created_at)
                        VALUES (?, ?, ?, 0, ?)
                    ");
                    $pStmt->execute([$productId, $proofRes['relative_path'], $proofType, $now]);
                    $proofId = (int)$db->lastInsertId();
                    $db->prepare("UPDATE products SET original_price_status = 'proof_submitted' WHERE id = ?")->execute([$productId]);
                }
            }

            if ($relistFromId > 0) {
                // Carry over previous ownership history
                $prevHistStmt = $db->prepare("SELECT from_user_id, to_user_id, sale_price, source, proof_id, recorded_at FROM product_history WHERE product_id = ? ORDER BY id ASC");
                $prevHistStmt->execute([$relistFromId]);
                $oldHistory = $prevHistStmt->fetchAll();

                foreach ($oldHistory as $oh) {
                    $db->prepare("INSERT INTO product_history (product_id, from_user_id, to_user_id, sale_price, source, proof_id, recorded_at) VALUES (?, ?, ?, ?, ?, ?, ?)")
                       ->execute([$productId, $oh['from_user_id'], $oh['to_user_id'], $oh['sale_price'], $oh['source'], $oh['proof_id'], $oh['recorded_at']]);
                }

                // Carry over verified proof if old product had one and user didn't upload a new one
                if (!$hasProof) {
                    $oldProofStmt = $db->prepare("SELECT file_path, proof_type, verified_by_admin, admin_note FROM purchase_proofs WHERE product_id = ? AND verified_by_admin = 1 LIMIT 1");
                    $oldProofStmt->execute([$relistFromId]);
                    $oldProof = $oldProofStmt->fetch();
                    if ($oldProof) {
                        $db->prepare("INSERT INTO purchase_proofs (product_id, file_path, proof_type, verified_by_admin, admin_note, created_at) VALUES (?, ?, ?, 1, ?, ?)")
                           ->execute([$productId, $oldProof['file_path'], $oldProof['proof_type'], $oldProof['admin_note'], $now]);
                        $db->prepare("UPDATE products SET original_price_status = 'verified' WHERE id = ?")->execute([$productId]);
                    }
                }
            } else {
                // Record initial product history entry
                $histStmt = $db->prepare("
                    INSERT INTO product_history (product_id, from_user_id, to_user_id, sale_price, source, proof_id, recorded_at)
                    VALUES (?, NULL, ?, ?, 'external_declared', ?, ?)
                ");
                $histStmt->execute([
                    $productId,
                    $currentUser['id'],
                    $formData['claimed_original_price'],
                    $proofId,
                    $now
                ]);
            }

            $db->commit();
            log_activity($currentUser['id'], "Listed new product #{$productId}: {$formData['title']}" . ($relistFromId ? " (relisted from #{$relistFromId})" : ""), $db);

            $_SESSION['flash_success'] = 'Your product has been listed successfully on UniSwap marketplace!';
            header("Location: " . BASE_URL . "/products/view.php?id=" . $productId);
            exit;

        } catch (Exception $e) {
            $db->rollBack();
            $errors['general'] = safe_error_message($e, 'Failed to create listing');
        }
    }
}

$pageTitle = 'List an Item for Sale';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container py-5">
    <div class="row g-4">
        <!-- Main Form Column -->
        <div class="col-lg-8">
            <div class="card card-uniswap border-0 shadow-sm p-4 p-md-5">
                <div class="d-flex align-items-center gap-3 mb-4">
                    <div class="brand-icon-box" style="width:48px; height:48px; font-size:1.4rem;">
                        <i class="bi bi-tag-fill"></i>
                    </div>
                    <div>
                        <h3 class="fw-bold text-dark mb-1">List an Item for Sale</h3>
                        <p class="text-secondary small mb-0">Fill in the details to reach fellow JECRC University students</p>
                    </div>
                </div>

                <?php if (!empty($errors['general'])): ?>
                    <div class="alert alert-danger d-flex align-items-center gap-2 border-0 shadow-sm mb-4">
                        <i class="bi bi-exclamation-octagon-fill fs-5"></i>
                        <div><?= e($errors['general']) ?></div>
                    </div>
                <?php endif; ?>

                <?php if ($relistSourceProduct): ?>
                    <div class="alert alert-info d-flex align-items-center gap-3 border-0 shadow-sm mb-4" style="background:#e0f2fe;">
                        <i class="bi bi-arrow-repeat fs-3 text-primary"></i>
                        <div>
                            <strong>Relisting from Previous Campus Order:</strong> <?= e($relistSourceProduct['title']) ?><br>
                            <small class="text-secondary">Complete ownership provenance and verified transaction history will carry over to this listing.</small>
                        </div>
                    </div>
                <?php endif; ?>

                <form method="POST" action="<?= url('products/create.php') ?>" enctype="multipart/form-data" id="createProductForm">
                    <?= csrf_field() ?>
                    <input type="hidden" name="relist_from" value="<?= (int)$relistFromId ?>">

                    <!-- Title -->
                    <div class="mb-4">
                        <label class="form-label fw-semibold small">Product Title *</label>
                        <input type="text" name="title" id="productTitle" class="form-control <?= isset($errors['title']) ? 'is-invalid' : '' ?>" value="<?= e($formData['title']) ?>" placeholder="e.g. Hero Sprint 26T Mountain Bicycle with Lock" required>
                        <?php if (isset($errors['title'])): ?>
                            <div class="invalid-feedback"><?= e($errors['title']) ?></div>
                        <?php endif; ?>
                        <div class="form-text small text-muted">Include brand, model, and key accessories.</div>
                    </div>

                    <!-- Category & Condition -->
                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Category *</label>
                            <select name="category_id" id="categorySelect" class="form-select <?= isset($errors['category_id']) ? 'is-invalid' : '' ?>" required>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?= $cat['id'] ?>" data-rate="<?= $cat['depreciation_rate_per_year'] ?>" <?= (int)$formData['category_id'] === (int)$cat['id'] ? 'selected' : '' ?>>
                                        <?= e($cat['name']) ?> (<?= round($cat['depreciation_rate_per_year'] * 100) ?>% dep/yr)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Item Condition *</label>
                            <select name="condition" id="conditionSelect" class="form-select" required>
                                <option value="new" <?= $formData['condition'] === 'new' ? 'selected' : '' ?>>Brand New (Unopened / Never Used)</option>
                                <option value="like_new" <?= $formData['condition'] === 'like_new' ? 'selected' : '' ?>>Like New (Minimal Use, No Wear)</option>
                                <option value="good" <?= $formData['condition'] === 'good' ? 'selected' : '' ?>>Good (Minor Cosmetic Marks, Fully Functional)</option>
                                <option value="fair" <?= $formData['condition'] === 'fair' ? 'selected' : '' ?>>Fair (Noticeable Wear, Works Normally)</option>
                                <option value="poor" <?= $formData['condition'] === 'poor' ? 'selected' : '' ?>>Heavily Used / Needs Fix</option>
                            </select>
                        </div>
                    </div>

                    <!-- Purchase Year & Original Price (Inputs for Price Engine) -->
                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Original Purchase Year *</label>
                            <select name="purchase_year" id="purchaseYearSelect" class="form-select" required>
                                <?php for ($y = (int)date('Y'); $y >= (int)date('Y') - 8; $y--): ?>
                                    <option value="<?= $y ?>" <?= (int)$formData['purchase_year'] === $y ? 'selected' : '' ?>><?= $y ?></option>
                                <?php endfor; ?>
                            </select>
                            <div class="form-text small text-muted">Used by our algorithm to evaluate fair depreciation.</div>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Original Retail Price (₹) *</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light">₹</span>
                                <input type="number" step="10" min="50" name="claimed_original_price" id="claimedOriginalPrice" class="form-control <?= isset($errors['claimed_original_price']) ? 'is-invalid' : '' ?>" value="<?= e($formData['claimed_original_price']) ?>" placeholder="e.g. 7500" required>
                            </div>
                            <?php if (isset($errors['claimed_original_price'])): ?>
                                <div class="invalid-feedback d-block"><?= e($errors['claimed_original_price']) ?></div>
                            <?php endif; ?>
                            <div class="form-text small text-muted">What this item cost when purchased new.</div>
                        </div>
                    </div>

                    <!-- Asking Price -->
                    <div class="mb-4">
                        <label class="form-label fw-semibold small">Your Asking Price (₹) *</label>
                        <div class="input-group input-group-lg">
                            <span class="input-group-text bg-primary text-white fw-bold">₹</span>
                            <input type="number" step="10" min="10" name="price" id="askingPrice" class="form-control fs-4 fw-bold <?= isset($errors['price']) ? 'is-invalid' : '' ?>" value="<?= e($formData['price']) ?>" placeholder="e.g. 3800" required>
                        </div>
                        <?php if (isset($errors['price'])): ?>
                            <div class="invalid-feedback d-block"><?= e($errors['price']) ?></div>
                        <?php endif; ?>
                        <!-- Real-time Deal Evaluation Tag -->
                        <div id="askingPriceDealTag" class="mt-2"></div>
                    </div>

                    <!-- Description -->
                    <div class="mb-4">
                        <label class="form-label fw-semibold small">Detailed Description *</label>
                        <textarea name="description" rows="5" class="form-control <?= isset($errors['description']) ? 'is-invalid' : '' ?>" placeholder="Describe condition, specifications, duration of use, reason for selling, and any included accessories..." required><?= e($formData['description']) ?></textarea>
                        <?php if (isset($errors['description'])): ?>
                            <div class="invalid-feedback"><?= e($errors['description']) ?></div>
                        <?php endif; ?>
                    </div>

                    <!-- Campus Meetup Location -->
                    <div class="row g-3 mb-4">
                        <div class="col-md-8">
                            <label class="form-label fw-semibold small">Preferred Campus Handover Spot *</label>
                            <input type="text" name="campus_location" class="form-control <?= isset($errors['campus_location']) ? 'is-invalid' : '' ?>" value="<?= e($formData['campus_location']) ?>" placeholder="e.g. Boys Hostel Block B Lawn / Central Cafeteria" required>
                            <?php if (isset($errors['campus_location'])): ?>
                                <div class="invalid-feedback"><?= e($errors['campus_location']) ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small">City</label>
                            <input type="text" name="city" class="form-control" value="Jaipur" readonly>
                        </div>
                    </div>

                    <!-- Multi-Image Upload (1 to 6 images) -->
                    <div class="mb-4">
                        <label class="form-label fw-semibold small d-flex justify-content-between align-items-center">
                            <span>Item Photographs (1 to 6 Photos) <?= $relistSourceProduct ? '(Optional on relist)' : '*' ?></span>
                            <span class="text-muted fw-normal" style="font-size:0.75rem;"><?= $relistSourceProduct ? 'Existing photos carry over if left blank' : 'First image or selected badge will be primary' ?></span>
                        </label>
                        <div class="dropzone-box" id="productImagesDropzone">
                            <i class="bi bi-images fs-1 text-primary mb-2"></i>
                            <h6 class="fw-bold mb-1">Click or Drag & Drop Product Photos</h6>
                            <p class="text-muted small mb-0">Upload up to 6 high-resolution JPG, PNG or WebP images (Max 5MB each)</p>
                            <input type="file" name="images[]" id="productImagesInput" multiple accept=".jpg,.jpeg,.png,.webp" class="d-none">
                        </div>

                        <!-- Image Preview Grid -->
                        <div class="upload-preview-grid" id="previewGrid"></div>
                        <input type="hidden" name="primary_image_index" id="primaryImageIndex" value="0">
                        <?php if (isset($errors['images'])): ?>
                            <div class="text-danger small mt-2"><?= e($errors['images']) ?></div>
                        <?php endif; ?>
                    </div>

                    <!-- Purchase Proof Attachment (Optional) -->
                    <div class="p-3 rounded-3 mb-4" style="background:#f0fdfa; border: 1.5px solid #99f6e4;">
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <div class="fw-bold text-dark d-flex align-items-center gap-2">
                                <i class="bi bi-patch-check-fill text-teal" style="color:var(--accent-600); font-size:1.2rem;"></i>
                                Attach Purchase Proof / Bill (Optional)
                            </div>
                            <span class="badge bg-success-subtle text-success border border-success-subtle">Unlocks "Verified Price" Badge</span>
                        </div>
                        <p class="small text-secondary mb-3">
                            Upload a photo or PDF of your store receipt, Amazon/Flipkart invoice, or warranty card. Once reviewed by campus admin, your listing gets a green <strong>Verified Price</strong> badge!
                        </p>

                        <div class="row g-2 align-items-center">
                            <div class="col-md-4">
                                <select name="proof_type" class="form-select form-select-sm">
                                    <option value="invoice">Online Tax Invoice (PDF/JPG)</option>
                                    <option value="bill">Retail Store Bill / Receipt</option>
                                    <option value="warranty">Warranty Card with Stamp</option>
                                    <option value="screenshot">Order History Screenshot</option>
                                </select>
                            </div>
                            <div class="col-md-8">
                                <input type="file" name="proof_file" id="proofFileInput" class="form-control form-control-sm" accept=".jpg,.jpeg,.png,.pdf">
                            </div>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary w-100 py-3 fs-5 shadow">
                        <i class="bi bi-cloud-arrow-up-fill me-1"></i> Publish Listing on Campus
                    </button>
                </form>
            </div>
        </div>

        <!-- Sidebar: Live Price Transparency Engine -->
        <div class="col-lg-4">
            <div class="sticky-top" style="top: 90px;">
                <div class="price-engine-box">
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <div class="d-flex align-items-center gap-2">
                            <i class="bi bi-calculator-fill text-primary fs-4"></i>
                            <h5 class="fw-bold mb-0 text-dark">Price Suggestion</h5>
                        </div>
                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle" style="font-size:0.7rem;">ALGORITHMIC</span>
                    </div>

                    <p class="small text-secondary mb-3">
                        UniSwap calculates fair market value using category depreciation curves and recent campus transactions.
                    </p>

                    <div id="priceEngineLoading" class="text-center py-4 d-none">
                        <div class="spinner-border text-primary spinner-border-sm" role="status"></div>
                        <div class="small text-muted mt-2">Computing fair valuation...</div>
                    </div>

                    <div id="priceEngineOutput">
                        <div class="text-center p-3 rounded-3 mb-3" style="background:#eef2ff;">
                            <div class="small text-muted fw-semibold mb-1">Recommended Campus Price</div>
                            <div class="fs-1 fw-extrabold text-primary" id="suggestedPriceVal">₹0</div>
                            <div class="small text-muted" id="suggestedRangeVal">Range: ₹0 – ₹0</div>
                        </div>

                        <!-- Range Progress Bar -->
                        <div class="suggested-range-bar">
                            <div class="suggested-range-fill" style="width: 100%;"></div>
                        </div>

                        <div class="p-3 bg-white rounded-3 border mb-3 small text-secondary" id="suggestedExplanation">
                            Enter original price and purchase year on the left to generate real-time price guidance.
                        </div>

                        <button type="button" class="btn btn-outline-primary btn-sm w-100 py-2 fw-semibold" id="applySuggestedPriceBtn">
                            <i class="bi bi-check2-circle me-1"></i> Use Suggested Price
                        </button>
                    </div>
                </div>

                <!-- Campus Safety Card -->
                <div class="card card-uniswap border-0 shadow-sm p-3 mt-3">
                    <div class="fw-semibold text-dark small mb-2 d-flex align-items-center gap-2">
                        <i class="bi bi-shield-check text-success fs-5"></i> Campus Seller Tips
                    </div>
                    <ul class="small text-muted mb-0 ps-3">
                        <li>Only verified JECRC students can transact.</li>
                        <li>Always meet during daylight hours at public campus spots.</li>
                        <li>Honest descriptions build higher seller ratings.</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    // 1. Live Price Engine Integration
    const categorySelect = document.getElementById('categorySelect');
    const conditionSelect = document.getElementById('conditionSelect');
    const yearSelect = document.getElementById('purchaseYearSelect');
    const originalPriceInput = document.getElementById('claimedOriginalPrice');
    const askingPriceInput = document.getElementById('askingPrice');
    const proofInput = document.getElementById('proofFileInput');

    const suggestedPriceVal = document.getElementById('suggestedPriceVal');
    const suggestedRangeVal = document.getElementById('suggestedRangeVal');
    const suggestedExplanation = document.getElementById('suggestedExplanation');
    const applyBtn = document.getElementById('applySuggestedPriceBtn');
    const askingPriceDealTag = document.getElementById('askingPriceDealTag');

    let currentRecommendedPrice = 0;
    let debounceTimer;

    async function updatePriceSuggestion() {
        const catId = categorySelect.value;
        const year = yearSelect.value;
        const cond = conditionSelect.value;
        const origPrice = parseFloat(originalPriceInput.value) || 0;
        const asking = parseFloat(askingPriceInput.value) || 0;
        const hasProof = proofInput.files && proofInput.files.length > 0;

        if (origPrice <= 0) {
            suggestedPriceVal.textContent = '₹0';
            suggestedRangeVal.textContent = 'Range: ₹0 – ₹0';
            suggestedExplanation.textContent = 'Enter original price and purchase year on the left to generate real-time price guidance.';
            askingPriceDealTag.innerHTML = '';
            return;
        }

        const params = new URLSearchParams({
            category_id: catId,
            purchase_year: year,
            condition: cond,
            claimed_original_price: origPrice,
            is_verified_proof: hasProof ? 'true' : 'false',
            price: asking
        });

        const res = await UniSwap.fetch(`${window.UNISWAP_BASE_URL}/api/price_suggest.php?${params.toString()}`);
        if (res.success && res.data) {
            currentRecommendedPrice = res.data.recommended_price;
            suggestedPriceVal.textContent = UniSwap.formatPrice(res.data.recommended_price);
            suggestedRangeVal.textContent = `Suggested Range: ${UniSwap.formatPrice(res.data.min_price)} – ${UniSwap.formatPrice(res.data.max_price)}`;
            suggestedExplanation.textContent = res.data.explanation;

            if (res.data.deal_evaluation) {
                const deal = res.data.deal_evaluation;
                const esc = window.UniSwap ? UniSwap.escapeHtml : (s => String(s ?? ''));
                askingPriceDealTag.innerHTML = `
                    <div class="d-inline-flex align-items-center gap-1 ${esc(deal.bs_badge)} text-white px-3 py-1 rounded-pill small fw-bold shadow-sm">
                        <i class="bi ${esc(deal.icon)}"></i> ${esc(deal.label)}
                    </div>
                `;
            } else {
                askingPriceDealTag.innerHTML = '';
            }
        }
    }

    if (parseFloat(originalPriceInput.value) > 0) {
        updatePriceSuggestion();
    }

    [categorySelect, conditionSelect, yearSelect, originalPriceInput, askingPriceInput, proofInput].forEach(el => {
        el.addEventListener('input', () => {
            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(updatePriceSuggestion, 250);
        });
        el.addEventListener('change', () => {
            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(updatePriceSuggestion, 250);
        });
    });

    applyBtn.addEventListener('click', function () {
        if (currentRecommendedPrice > 0) {
            askingPriceInput.value = currentRecommendedPrice;
            updatePriceSuggestion();
            UniSwap.toast('Applied recommended price of ' + UniSwap.formatPrice(currentRecommendedPrice), 'success', 'Price Engine');
        } else {
            UniSwap.toast('Please enter original price first to generate recommendation.', 'warning');
        }
    });

    // 2. Drag & Drop Multi-Image Uploader
    const dropzone = document.getElementById('productImagesDropzone');
    const imagesInput = document.getElementById('productImagesInput');
    const previewGrid = document.getElementById('previewGrid');
    const primaryIndexInput = document.getElementById('primaryImageIndex');

    dropzone.addEventListener('click', () => imagesInput.click());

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
        if (e.dataTransfer.files && e.dataTransfer.files.length > 0) {
            imagesInput.files = e.dataTransfer.files;
            renderImagePreviews(imagesInput.files);
        }
    });

    imagesInput.addEventListener('change', () => {
        if (imagesInput.files && imagesInput.files.length > 0) {
            renderImagePreviews(imagesInput.files);
        }
    });

    function renderImagePreviews(files) {
        previewGrid.innerHTML = '';
        const maxFiles = Math.min(6, files.length);

        for (let i = 0; i < maxFiles; i++) {
            const file = files[i];
            const reader = new FileReader();

            reader.onload = function (e) {
                const isPrimary = i === parseInt(primaryIndexInput.value);
                const thumbHtml = `
                    <div class="preview-thumb-card ${isPrimary ? 'is-primary' : ''}" data-index="${i}">
                        <img src="${e.target.result}" class="preview-thumb-img" alt="Product photo ${i+1}">
                        ${isPrimary ? '<span class="preview-badge-primary">PRIMARY</span>' : ''}
                        <button type="button" class="btn btn-sm btn-light border position-absolute top-0 start-0 m-1 p-0 px-1 rounded small set-primary-btn" title="Set as main cover" style="font-size:0.65rem;">
                            ★ Cover
                        </button>
                    </div>
                `;
                previewGrid.insertAdjacentHTML('beforeend', thumbHtml);
            };

            reader.readAsDataURL(file);
        }
    }

    previewGrid.addEventListener('click', (e) => {
        const setPrimaryBtn = e.target.closest('.set-primary-btn');
        if (setPrimaryBtn) {
            const card = setPrimaryBtn.closest('.preview-thumb-card');
            const idx = card.dataset.index;
            primaryIndexInput.value = idx;
            document.querySelectorAll('.preview-thumb-card').forEach(c => {
                c.classList.remove('is-primary');
                const badge = c.querySelector('.preview-badge-primary');
                if (badge) badge.remove();
            });
            card.classList.add('is-primary');
            card.insertAdjacentHTML('beforeend', '<span class="preview-badge-primary">PRIMARY</span>');
            UniSwap.toast(`Image #${parseInt(idx)+1} selected as main listing cover`, 'info');
        }
    });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
