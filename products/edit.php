<?php
/**
 * UniSwap - Edit Product Listing
 * Modify listing details, status, images, and price with ownership authorization
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/price_engine.php';

require_login();
$currentUser = current_user();
$db = get_db();

$productId = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
if (!$productId) {
    header("Location: " . BASE_URL . "/student/my_listings.php");
    exit;
}

// Fetch product
$stmt = $db->prepare("SELECT * FROM products WHERE id = ? LIMIT 1");
$stmt->execute([$productId]);
$product = $stmt->fetch();

if (!$product || $product['status'] === 'removed') {
    $_SESSION['flash_warning'] = 'Listing not found or has been removed.';
    header("Location: " . BASE_URL . "/student/my_listings.php");
    exit;
}

// Check ownership or admin
if (!is_admin() && (int)$product['seller_id'] !== (int)$currentUser['id']) {
    http_response_code(403);
    die('Forbidden: You can only edit your own listings.');
}

// Fetch product images
$imgStmt = $db->prepare("SELECT * FROM product_images WHERE product_id = ? ORDER BY is_primary DESC, sort_order ASC");
$imgStmt->execute([$productId]);
$images = $imgStmt->fetchAll();

// Fetch categories
$catsStmt = $db->query("SELECT id, name, slug, depreciation_rate_per_year FROM categories ORDER BY name ASC");
$categories = $catsStmt->fetchAll();

// Fetch purchase proof if any
$proofStmt = $db->prepare("SELECT * FROM purchase_proofs WHERE product_id = ? ORDER BY id DESC LIMIT 1");
$proofStmt->execute([$productId]);
$existingProof = $proofStmt->fetch();

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $title                = trim($_POST['title'] ?? '');
    $categoryId           = (int)($_POST['category_id'] ?? 0);
    $description          = trim($_POST['description'] ?? '');
    $price                = (float)($_POST['price'] ?? 0);
    $claimedOriginalPrice = (float)($_POST['claimed_original_price'] ?? 0);
    $purchaseYear         = (int)($_POST['purchase_year'] ?? date('Y'));
    $condition            = trim($_POST['condition'] ?? 'good');
    $status               = in_array($_POST['status'] ?? '', ['available', 'reserved', 'sold']) ? $_POST['status'] : 'available';
    $campusLocation       = trim($_POST['campus_location'] ?? '');
    $primaryImageId       = (int)($_POST['primary_image_id'] ?? 0);

    if (empty($title) || strlen($title) < 5) {
        $errors['title'] = 'Please enter a title with at least 5 characters.';
    }

    if ($price <= 0) {
        $errors['price'] = 'Please enter a valid asking price.';
    }

    if (empty($campusLocation)) {
        $errors['campus_location'] = 'Campus meetup location is required.';
    }

    // Process image deletions if requested
    if (!empty($_POST['delete_images']) && is_array($_POST['delete_images'])) {
        foreach ($_POST['delete_images'] as $delImgId) {
            $delStmt = $db->prepare("DELETE FROM product_images WHERE id = ? AND product_id = ?");
            $delStmt->execute([(int)$delImgId, $productId]);
        }
    }

    // Handle new uploaded images
    if (!empty($_FILES['new_images']) && !empty($_FILES['new_images']['name'][0])) {
        $totalNew = count($_FILES['new_images']['name']);
        for ($i = 0; $i < min(4, $totalNew); $i++) {
            if ($_FILES['new_images']['error'][$i] === UPLOAD_ERR_OK) {
                $fileItem = [
                    'name'     => $_FILES['new_images']['name'][$i],
                    'type'     => $_FILES['new_images']['type'][$i],
                    'tmp_name' => $_FILES['new_images']['tmp_name'][$i],
                    'error'    => $_FILES['new_images']['error'][$i],
                    'size'     => $_FILES['new_images']['size'][$i]
                ];
                $uploadRes = handle_file_upload($fileItem, 'products', ALLOWED_IMAGE_TYPES);
                if ($uploadRes['success']) {
                    $fullSource = $uploadRes['full_path'];
                    $thumbFilename = 'thumb_' . $uploadRes['filename'];
                    $thumbPath = dirname($fullSource) . DIRECTORY_SEPARATOR . $thumbFilename;
                    $relativeThumb = create_thumbnail($fullSource, $thumbPath, 450, 350)
                        ? 'uploads/products/' . $thumbFilename
                        : $uploadRes['relative_path'];

                    $insImg = $db->prepare("INSERT INTO product_images (product_id, image_path, thumbnail_path, is_primary, sort_order) VALUES (?, ?, ?, 0, 10)");
                    $insImg->execute([$productId, $uploadRes['relative_path'], $relativeThumb]);
                }
            }
        }
    }

    // Update primary image
    if ($primaryImageId > 0) {
        $db->prepare("UPDATE product_images SET is_primary = 0 WHERE product_id = ?")->execute([$productId]);
        $db->prepare("UPDATE product_images SET is_primary = 1 WHERE id = ? AND product_id = ?")->execute([$primaryImageId, $productId]);
    } else {
        // Ensure at least one image is primary
        $db->prepare("UPDATE product_images SET is_primary = 1 WHERE product_id = ? LIMIT 1")->execute([$productId]);
    }

    // Handle optional purchase proof upload
    if (!empty($_FILES['proof_file']) && $_FILES['proof_file']['error'] === UPLOAD_ERR_OK) {
        $proofRes = handle_file_upload($_FILES['proof_file'], 'proofs', ALLOWED_PROOF_TYPES);
        if ($proofRes['success']) {
            $proofType = in_array($_POST['proof_type'] ?? '', ['bill', 'invoice', 'warranty', 'screenshot']) ? $_POST['proof_type'] : 'bill';
            $pStmt = $db->prepare("
                INSERT INTO purchase_proofs (product_id, file_path, proof_type, verified_by_admin, created_at)
                VALUES (?, ?, ?, 0, ?)
            ");
            $pStmt->execute([$productId, $proofRes['relative_path'], $proofType, date('Y-m-d H:i:s')]);
            $db->prepare("UPDATE products SET original_price_status = 'proof_submitted' WHERE id = ?")->execute([$productId]);
        }
    }

    if (empty($errors)) {
        $oldPrice = (float)$product['price'];
        $updStmt = $db->prepare("
            UPDATE products
            SET title = ?, category_id = ?, description = ?, price = ?, claimed_original_price = ?,
                purchase_year = ?, `condition` = ?, status = ?, campus_location = ?, updated_at = ?
            WHERE id = ?
        ");
        $updStmt->execute([
            $title, $categoryId, $description, $price, $claimedOriginalPrice,
            $purchaseYear, $condition, $status, $campusLocation, date('Y-m-d H:i:s'), $productId
        ]);

        // Notify wishlisted users if seller lowered the price
        if ($price < $oldPrice && $status === 'available') {
            $wishStmt = $db->prepare("SELECT user_id FROM wishlists WHERE product_id = ? AND user_id != ?");
            $wishStmt->execute([$productId, $product['seller_id']]);
            $wishUserIds = $wishStmt->fetchAll(PDO::FETCH_COLUMN);
            foreach ($wishUserIds as $wishUserId) {
                create_notification(
                    (int)$wishUserId,
                    'price_drop',
                    "Price drop alert! '{$title}' dropped from " . format_price($oldPrice) . " to " . format_price($price) . ".",
                    "products/view.php?id={$productId}",
                    $db
                );
            }
        }

        log_activity($currentUser['id'], "Updated listing #{$productId}: {$title}", $db);

        $_SESSION['flash_success'] = 'Listing updated successfully!';
        header("Location: " . BASE_URL . "/products/view.php?id=" . $productId);
        exit;
    }
}

$pageTitle = 'Edit Listing: ' . $product['title'];
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container py-5">
    <div class="row g-4">
        <div class="col-lg-8">
            <div class="card card-uniswap border-0 shadow-sm p-4 p-md-5">
                <div class="d-flex align-items-center justify-content-between mb-4 flex-wrap gap-2">
                    <div class="d-flex align-items-center gap-3">
                        <div class="brand-icon-box" style="width:46px; height:46px; font-size:1.3rem;">
                            <i class="bi bi-pencil-square"></i>
                        </div>
                        <div>
                            <h3 class="fw-bold text-dark mb-0">Edit Listing</h3>
                            <p class="text-secondary small mb-0">Product #<?= $product['id'] ?></p>
                        </div>
                    </div>
                    <a href="<?= url('products/view.php?id=' . $product['id']) ?>" class="btn btn-outline-secondary btn-sm">
                        <i class="bi bi-eye me-1"></i> View Live Listing
                    </a>
                </div>

                <form method="POST" action="<?= url('products/edit.php?id=' . $product['id']) ?>" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= $product['id'] ?>">

                    <div class="mb-4">
                        <label class="form-label fw-semibold small">Product Title *</label>
                        <input type="text" name="title" class="form-control" value="<?= e($product['title']) ?>" required>
                    </div>

                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Category *</label>
                            <select name="category_id" id="categorySelect" class="form-select" required>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?= $cat['id'] ?>" <?= (int)$product['category_id'] === (int)$cat['id'] ? 'selected' : '' ?>>
                                        <?= e($cat['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Listing Status *</label>
                            <select name="status" class="form-select" required>
                                <option value="available" <?= $product['status'] === 'available' ? 'selected' : '' ?>>Available (Active for Sale)</option>
                                <option value="reserved" <?= $product['status'] === 'reserved' ? 'selected' : '' ?>>Reserved (Deal in Progress)</option>
                                <option value="sold" <?= $product['status'] === 'sold' ? 'selected' : '' ?>>Sold</option>
                            </select>
                        </div>
                    </div>

                    <div class="row g-3 mb-4">
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small">Item Condition *</label>
                            <select name="condition" id="conditionSelect" class="form-select" required>
                                <option value="new" <?= $product['condition'] === 'new' ? 'selected' : '' ?>>Brand New</option>
                                <option value="like_new" <?= $product['condition'] === 'like_new' ? 'selected' : '' ?>>Like New</option>
                                <option value="good" <?= $product['condition'] === 'good' ? 'selected' : '' ?>>Good</option>
                                <option value="fair" <?= $product['condition'] === 'fair' ? 'selected' : '' ?>>Fair</option>
                                <option value="poor" <?= $product['condition'] === 'poor' ? 'selected' : '' ?>>Poor</option>
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label fw-semibold small">Purchase Year *</label>
                            <input type="number" name="purchase_year" id="purchaseYearSelect" class="form-control" value="<?= e($product['purchase_year']) ?>" required>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label fw-semibold small">Original Price (₹)</label>
                            <input type="number" name="claimed_original_price" id="claimedOriginalPrice" class="form-control" value="<?= e($product['claimed_original_price']) ?>" required>
                        </div>
                    </div>

                    <div class="mb-4">
                        <label class="form-label fw-semibold small">Asking Price (₹) *</label>
                        <div class="input-group input-group-lg">
                            <span class="input-group-text bg-primary text-white fw-bold">₹</span>
                            <input type="number" name="price" id="askingPrice" class="form-control fs-4 fw-bold" value="<?= e($product['price']) ?>" required>
                        </div>
                    </div>

                    <div class="mb-4">
                        <label class="form-label fw-semibold small">Description *</label>
                        <textarea name="description" rows="5" class="form-control" required><?= e($product['description']) ?></textarea>
                    </div>

                    <div class="mb-4">
                        <label class="form-label fw-semibold small">Campus Handover Location *</label>
                        <input type="text" name="campus_location" class="form-control" value="<?= e($product['campus_location']) ?>" required>
                    </div>

                    <!-- Manage Existing Photos -->
                    <div class="mb-4">
                        <label class="form-label fw-semibold small">Existing Photos</label>
                        <div class="row g-3">
                            <?php foreach ($images as $img): ?>
                                <div class="col-6 col-md-3">
                                    <div class="card p-2 border position-relative text-center">
                                        <img src="<?= asset($img['image_path']) ?>" class="img-fluid rounded mb-2" style="height: 100px; object-fit: cover;" alt="Product photo">
                                        <div class="form-check text-start small">
                                            <input class="form-check-input" type="radio" name="primary_image_id" value="<?= $img['id'] ?>" id="prim_<?= $img['id'] ?>" <?= $img['is_primary'] ? 'checked' : '' ?>>
                                            <label class="form-check-label" for="prim_<?= $img['id'] ?>">Primary</label>
                                        </div>
                                        <div class="form-check text-start small text-danger mt-1">
                                            <input class="form-check-input" type="checkbox" name="delete_images[]" value="<?= $img['id'] ?>" id="del_<?= $img['id'] ?>">
                                            <label class="form-check-label" for="del_<?= $img['id'] ?>">Delete</label>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Add More Photos -->
                    <div class="mb-4">
                        <label class="form-label fw-semibold small">Add Additional Photos</label>
                        <input type="file" name="new_images[]" multiple class="form-control" accept=".jpg,.jpeg,.png,.webp">
                    </div>

                    <!-- Purchase Proof Attachment -->
                    <div class="p-3 rounded-3 mb-4" style="background:#f0fdfa; border: 1.5px solid #99f6e4;">
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <div class="fw-bold text-dark d-flex align-items-center gap-2">
                                <i class="bi bi-patch-check-fill text-teal" style="color:var(--accent-600); font-size:1.2rem;"></i>
                                Purchase Proof / Bill
                            </div>
                            <?php if ($existingProof && $existingProof['verified_by_admin']): ?>
                                <span class="badge bg-success-subtle text-success border border-success-subtle">
                                    <i class="bi bi-check-circle-fill me-1"></i> Verified by Admin
                                </span>
                            <?php elseif ($existingProof): ?>
                                <span class="badge bg-primary-subtle text-primary border border-primary-subtle">
                                    <i class="bi bi-clock-history me-1"></i> Under Admin Review
                                </span>
                            <?php else: ?>
                                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">
                                    Unverified Original Price
                                </span>
                            <?php endif; ?>
                        </div>
                        <p class="small text-secondary mb-3">
                            Upload a photo or PDF of your store receipt, Amazon/Flipkart invoice, or warranty card (Max 5MB).
                            <?php if ($existingProof): ?>
                                <br><span class="text-dark fw-semibold">Current file:</span>
                                <a href="<?= url('serve_file.php?type=proof&id=' . (int)$existingProof['id']) ?>" target="_blank" class="text-primary text-decoration-none">
                                    <i class="bi bi-paperclip me-1"></i>View Uploaded Proof (<?= strtoupper($existingProof['proof_type']) ?>)
                                </a>
                                <?php if (!empty($existingProof['admin_note'])): ?>
                                    <span class="d-block text-muted small mt-1">Admin note: <?= e($existingProof['admin_note']) ?></span>
                                <?php endif; ?>
                            <?php endif; ?>
                        </p>

                        <div class="row g-2 align-items-center">
                            <div class="col-md-4">
                                <select name="proof_type" class="form-select form-select-sm">
                                    <option value="invoice" <?= ($existingProof && $existingProof['proof_type'] === 'invoice') ? 'selected' : '' ?>>Online Tax Invoice (PDF/JPG)</option>
                                    <option value="bill" <?= ($existingProof && $existingProof['proof_type'] === 'bill') ? 'selected' : '' ?>>Retail Store Bill / Receipt</option>
                                    <option value="warranty" <?= ($existingProof && $existingProof['proof_type'] === 'warranty') ? 'selected' : '' ?>>Warranty Card with Stamp</option>
                                    <option value="screenshot" <?= ($existingProof && $existingProof['proof_type'] === 'screenshot') ? 'selected' : '' ?>>Order History Screenshot</option>
                                </select>
                            </div>
                            <div class="col-md-8">
                                <input type="file" name="proof_file" id="proofFileInput" class="form-control form-control-sm" accept=".jpg,.jpeg,.png,.pdf">
                            </div>
                        </div>
                    </div>

                    <div class="d-flex gap-3">
                        <button type="submit" class="btn btn-primary px-4 py-2">
                            <i class="bi bi-save me-1"></i> Save Changes
                        </button>
                        <a href="<?= url('student/my_listings.php') ?>" class="btn btn-light px-4 py-2 border">
                            Cancel
                        </a>
                    </div>
                </form>
            </div>
        </div>

        <!-- Sidebar: Price Reference -->
        <div class="col-lg-4">
            <div class="sticky-top" style="top: 90px;">
                <div class="price-engine-box">
                    <h5 class="fw-bold mb-2">Price Calculator</h5>
                    <p class="small text-muted mb-3">Adjust variables to see updated fair market guidance.</p>
                    <div id="editPriceOutput" class="p-3 rounded bg-white border text-center">
                        <div class="small text-muted mb-1">Recommended Campus Price</div>
                        <div class="fs-2 fw-bold text-primary" id="calcPriceVal">--</div>
                        <div class="small text-muted mt-1" id="calcRangeVal">--</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const catSelect = document.getElementById('categorySelect');
    const condSelect = document.getElementById('conditionSelect');
    const yrInput = document.getElementById('purchaseYearSelect');
    const origInput = document.getElementById('claimedOriginalPrice');
    const calcVal = document.getElementById('calcPriceVal');
    const calcRange = document.getElementById('calcRangeVal');

    async function recalculate() {
        const orig = parseFloat(origInput.value) || 0;
        if (orig <= 0) return;

        const params = new URLSearchParams({
            category_id: catSelect.value,
            purchase_year: yrInput.value,
            condition: condSelect.value,
            claimed_original_price: orig,
            product_id: <?= $product['id'] ?>
        });

        const res = await UniSwap.fetch(`${window.UNISWAP_BASE_URL}/api/price_suggest.php?${params.toString()}`);
        if (res.success && res.data) {
            calcVal.textContent = UniSwap.formatPrice(res.data.recommended_price);
            calcRange.textContent = `Range: ${UniSwap.formatPrice(res.data.min_price)} – ${UniSwap.formatPrice(res.data.max_price)}`;
        }
    }

    [catSelect, condSelect, yrInput, origInput].forEach(el => {
        el.addEventListener('change', recalculate);
        el.addEventListener('input', recalculate);
    });

    recalculate();
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
