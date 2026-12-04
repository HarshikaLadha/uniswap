<?php
/**
 * UniSwap - Product Details Page
 * Image gallery, price transparency engine, verified price history timeline, seller card, and checkout triggers
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/price_engine.php';

$productId = (int)($_GET['id'] ?? 0);
if (!$productId) {
    header("Location: " . BASE_URL . "/products/browse.php");
    exit;
}

$db = get_db();
$currentUser = current_user();

// Fetch product with seller and category details
$stmt = $db->prepare("
    SELECT p.*,
           c.name AS category_name, c.slug AS category_slug, c.depreciation_rate_per_year,
           u.full_name AS seller_name, u.email AS seller_email, u.phone AS seller_phone,
           u.avatar AS seller_avatar, u.course AS seller_course, u.year AS seller_year,
           u.verification_status AS seller_verification_status, u.created_at AS seller_joined_at,
           u.upi_id AS seller_upi_id
    FROM products p
    JOIN categories c ON p.category_id = c.id
    JOIN users u ON p.seller_id = u.id
    WHERE p.id = ? AND p.status != 'removed'
    LIMIT 1
");
$stmt->execute([$productId]);
$product = $stmt->fetch();

if (!$product) {
    http_response_code(404);
    die('<div style="font-family:sans-serif;padding:50px;text-align:center;"><h2>404 - Product Not Found</h2><p>This listing may have been sold or removed by the seller.</p><a href="' . BASE_URL . '/products/browse.php">Browse Marketplace</a></div>');
}

// Increment view count
$db->prepare("UPDATE products SET views = views + 1 WHERE id = ?")->execute([$productId]);

// Fetch product images
$imgStmt = $db->prepare("SELECT * FROM product_images WHERE product_id = ? ORDER BY is_primary DESC, sort_order ASC");
$imgStmt->execute([$productId]);
$images = $imgStmt->fetchAll();

$primaryImage = !empty($images) ? $images[0]['image_path'] : 'assets/img/demo/cycle_1.jpg';

// Fetch verified purchase proofs if any
$proofStmt = $db->prepare("SELECT * FROM purchase_proofs WHERE product_id = ? ORDER BY id DESC LIMIT 1");
$proofStmt->execute([$productId]);
$purchaseProof = $proofStmt->fetch();
$hasVerifiedProof = ($purchaseProof && (int)$purchaseProof['verified_by_admin'] === 1);

// Run Price Engine Calculation
$priceSuggestion = PriceEngine::suggest(
    (int)$product['category_id'],
    (int)$product['purchase_year'],
    $product['condition'],
    (float)$product['claimed_original_price'],
    $hasVerifiedProof,
    $product['title'],
    $productId,
    $db
);

// Deal Evaluation
$dealBadge = PriceEngine::evaluateDeal(
    (float)$product['price'],
    $priceSuggestion['min_price'],
    $priceSuggestion['max_price']
);

// Price Mismatch Warning check
$priceMismatch = PriceEngine::checkPriceMismatch(
    (float)$product['claimed_original_price'],
    $productId,
    $db
);

// Fetch Product History Timeline
$histStmt = $db->prepare("
    SELECT h.*,
           buyer.full_name AS buyer_name, buyer.avatar AS buyer_avatar,
           seller.full_name AS seller_name,
           proof.proof_type, proof.verified_by_admin
    FROM product_history h
    LEFT JOIN users buyer ON h.to_user_id = buyer.id
    LEFT JOIN users seller ON h.from_user_id = seller.id
    LEFT JOIN purchase_proofs proof ON h.proof_id = proof.id
    WHERE h.product_id = ?
    ORDER BY h.recorded_at DESC
");
$histStmt->execute([$productId]);
$historyTimeline = $histStmt->fetchAll();

// Fetch Seller Stats (ratings & completed sales)
$sellerReviewStmt = $db->prepare("
    SELECT COUNT(r.id) AS total_reviews, AVG(r.rating) AS avg_rating
    FROM reviews r
    WHERE r.reviewee_id = ?
");
$sellerReviewStmt->execute([$product['seller_id']]);
$sellerReviews = $sellerReviewStmt->fetch();

$salesStmt = $db->prepare("SELECT COUNT(*) FROM orders WHERE seller_id = ? AND order_status = 'completed'");
$salesStmt->execute([$product['seller_id']]);
$totalItemsSold = (int)$salesStmt->fetchColumn();

// Check if in current user's wishlist
$isWishlisted = false;
if ($currentUser) {
    $wStmt = $db->prepare("SELECT 1 FROM wishlists WHERE user_id = ? AND product_id = ? LIMIT 1");
    $wStmt->execute([$currentUser['id'], $productId]);
    $isWishlisted = (bool)$wStmt->fetchColumn();
}

// Fetch Similar Products from same category
$simStmt = $db->prepare("
    SELECT p.id, p.title, p.price, p.condition, p.campus_location,
           (SELECT image_path FROM product_images WHERE product_id = p.id ORDER BY is_primary DESC, id ASC LIMIT 1) AS image_path
    FROM products p
    WHERE p.category_id = ? AND p.id != ? AND p.status = 'available'
    ORDER BY p.id DESC LIMIT 4
");
$simStmt->execute([$product['category_id'], $productId]);
$similarProducts = $simStmt->fetchAll();

$isOwner = $currentUser && ((int)$currentUser['id'] === (int)$product['seller_id']);
$pageTitle = $product['title'];
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container py-4">
    <!-- Breadcrumb -->
    <nav aria-label="breadcrumb" class="mb-3">
        <ol class="breadcrumb small">
            <li class="breadcrumb-item"><a href="<?= url('index.php') ?>" class="text-decoration-none">Home</a></li>
            <li class="breadcrumb-item"><a href="<?= url('products/browse.php') ?>" class="text-decoration-none">Marketplace</a></li>
            <li class="breadcrumb-item"><a href="<?= url('products/browse.php?category=' . urlencode($product['category_slug'])) ?>" class="text-decoration-none"><?= e($product['category_name']) ?></a></li>
            <li class="breadcrumb-item active text-truncate" style="max-width:250px;" aria-current="page"><?= e($product['title']) ?></li>
        </ol>
    </nav>

    <!-- Price Mismatch Warning (If flagged by algorithm) -->
    <?php if ($priceMismatch['mismatch']): ?>
        <div class="price-mismatch-banner shadow-sm animate-fade-in">
            <i class="bi bi-exclamation-triangle-fill fs-4 flex-shrink-0"></i>
            <div>
                <strong><?= e($priceMismatch['message']) ?></strong>
                <div class="small mt-1 text-danger-emphasis">
                    Buyers are advised to inspect previous transaction receipts in the Price History timeline below before negotiating.
                </div>
            </div>
        </div>
    <?php endif; ?>

    <div class="row g-4">
        <!-- Left: Image Gallery -->
        <div class="col-lg-7">
            <div class="card card-uniswap border-0 shadow-sm p-3 mb-4">
                <!-- Main Image Display -->
                <div class="position-relative text-center rounded-3 overflow-hidden bg-light" style="min-height: 400px; max-height: 520px; display:flex; align-items:center; justify-content:center;">
                    <img id="mainGalleryImg" src="<?= asset($primaryImage) ?>" alt="<?= e($product['title']) ?>" class="img-fluid" style="max-height: 500px; width: 100%; object-fit: contain;">

                    <!-- Wishlist Button -->
                    <button type="button" class="wishlist-btn wishlist-toggle-btn <?= $isWishlisted ? 'active' : '' ?>" data-product-id="<?= $product['id'] ?>" title="Save to Wishlist">
                        <i class="bi <?= $isWishlisted ? 'bi-heart-fill text-danger' : 'bi-heart' ?> fs-5"></i>
                    </button>

                    <!-- Status Badge if not available -->
                    <?php if ($product['status'] === 'reserved'): ?>
                        <div class="position-absolute top-0 start-0 m-3 badge bg-warning text-dark fs-6 px-3 py-2 shadow">
                            <i class="bi bi-clock-fill me-1"></i> RESERVED
                        </div>
                    <?php elseif ($product['status'] === 'sold'): ?>
                        <div class="position-absolute top-0 start-0 m-3 badge bg-secondary fs-6 px-3 py-2 shadow">
                            <i class="bi bi-check2-all me-1"></i> SOLD
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Thumbnails Carousel/Row -->
                <?php if (count($images) > 1): ?>
                    <div class="d-flex gap-2 mt-3 overflow-auto pb-1" id="thumbGalleryRow">
                        <?php foreach ($images as $idx => $img): ?>
                            <div class="border rounded-2 p-1 gallery-thumb-item <?= $idx === 0 ? 'border-primary shadow-sm' : '' ?>" style="width: 80px; height: 80px; flex-shrink: 0; cursor: pointer;" data-full-src="<?= asset($img['image_path']) ?>">
                                <img src="<?= asset($img['thumbnail_path'] ?: $img['image_path']) ?>" class="w-100 h-100 object-fit-cover rounded-1" alt="Thumbnail <?= $idx + 1 ?>">
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Product Description Card -->
            <div class="card card-uniswap border-0 shadow-sm p-4 mb-4">
                <h5 class="fw-bold text-dark mb-3">Item Description</h5>
                <div class="text-secondary" style="white-space: pre-line; line-height: 1.7;">
                    <?= nl2br(e($product['description'])) ?>
                </div>

                <hr class="my-4">

                <!-- Specification Attributes -->
                <div class="row g-3">
                    <div class="col-sm-6">
                        <div class="d-flex align-items-center gap-2 small text-muted">
                            <i class="bi bi-box-seam text-primary"></i> Condition:
                            <span class="text-dark fw-semibold text-capitalize"><?= str_replace('_', ' ', $product['condition']) ?></span>
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="d-flex align-items-center gap-2 small text-muted">
                            <i class="bi bi-calendar3 text-primary"></i> Purchase Year:
                            <span class="text-dark fw-semibold"><?= e($product['purchase_year']) ?> (<?= max(0, (int)date('Y') - (int)$product['purchase_year']) ?> yr old)</span>
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="d-flex align-items-center gap-2 small text-muted">
                            <i class="bi bi-geo-alt text-primary"></i> Campus Handover:
                            <span class="text-dark fw-semibold"><?= e($product['campus_location']) ?>, Jaipur</span>
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="d-flex align-items-center gap-2 small text-muted">
                            <i class="bi bi-eye text-primary"></i> Total Views:
                            <span class="text-dark fw-semibold"><?= (int)$product['views'] ?> views</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- UNIQUE FEATURE: Price History Timeline -->
            <div class="card card-uniswap border-0 shadow-sm p-4 mb-4">
                <div class="d-flex align-items-center justify-content-between mb-3">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-clock-history fs-4 text-teal" style="color:var(--accent-600);"></i>
                        <h5 class="fw-bold text-dark mb-0">Ownership & Price History</h5>
                    </div>
                    <span class="badge bg-light text-muted border" style="font-size:0.75rem;">AUDIT TRAIL</span>
                </div>
                <p class="small text-secondary mb-3">
                    Complete verifiable ledger of transactions and declared purchase records for this item on the JECRC campus network.
                </p>

                <div class="history-timeline">
                    <?php if (!empty($historyTimeline)): ?>
                        <?php foreach ($historyTimeline as $h): ?>
                            <?php
                            $isVerifiedRecord = ($h['source'] === 'uniswap' || !empty($h['verified_by_admin']));
                            ?>
                            <div class="timeline-item">
                                <div class="timeline-node <?= $isVerifiedRecord ? 'verified' : 'unverified' ?>"></div>
                                <div class="timeline-card">
                                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                                        <div class="fw-bold fs-5 text-dark">
                                            <?= format_price($h['sale_price']) ?>
                                            <?php if ($isVerifiedRecord): ?>
                                                <span class="badge-verified-price ms-1"><i class="bi bi-patch-check-fill"></i> Verified</span>
                                            <?php else: ?>
                                                <span class="badge-unverified-price ms-1"><i class="bi bi-shield-exclamation"></i> Declared Claim</span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="small text-muted"><?= date('M j, Y', strtotime($h['recorded_at'])) ?></div>
                                    </div>
                                    <div class="small text-secondary mt-1">
                                        <?php if ($h['source'] === 'uniswap'): ?>
                                            Transacted via UniSwap between <strong><?= e($h['seller_name'] ?? 'Student') ?></strong> and <strong><?= e($h['buyer_name'] ?? 'Student') ?></strong>.
                                        <?php else: ?>
                                            Declared original acquisition by current seller (<strong><?= e($product['seller_name']) ?></strong>).
                                            <?php if (!empty($h['proof_type'])): ?>
                                                <span class="badge bg-light text-dark border ms-1"><i class="bi bi-paperclip"></i> <?= ucfirst($h['proof_type']) ?> Attached</span>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="text-muted small">Initial campus registration. No previous UniSwap handovers recorded.</div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Right: Pricing, Actions & Seller Profile -->
        <div class="col-lg-5">
            <div class="sticky-top" style="top: 85px;">
                <!-- Main Pricing Card -->
                <div class="card card-uniswap border-0 shadow-sm p-4 mb-3">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="badge bg-light text-secondary border px-2 py-1 text-uppercase fw-semibold" style="font-size:0.7rem;">
                            <?= e($product['category_name']) ?>
                        </span>
                        <!-- Deal Quality Tag -->
                        <span class="<?= $dealBadge['bs_badge'] ?> text-white fw-bold px-3 py-1 rounded-pill small shadow-sm">
                            <i class="bi <?= $dealBadge['icon'] ?> me-1"></i> <?= $dealBadge['label'] ?>
                        </span>
                    </div>

                    <h2 class="fw-bold text-dark mb-2"><?= e($product['title']) ?></h2>

                    <div class="d-flex align-items-baseline gap-2 my-2">
                        <div class="product-price fs-1 text-primary"><?= format_price($product['price']) ?></div>
                        <div class="product-orig-price fs-6">Retail: <?= format_price($product['claimed_original_price']) ?></div>
                    </div>

                    <!-- Original Price Verification Badge -->
                    <div class="mb-4">
                        <?php if ($hasVerifiedProof): ?>
                            <span class="badge bg-success-subtle text-success border border-success-subtle fs-6 py-2 px-3 fw-bold">
                                <i class="bi bi-patch-check-fill text-success me-1"></i> Verified price
                            </span>
                        <?php elseif ($purchaseProof): ?>
                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle fs-6 py-2 px-3 fw-bold">
                                <i class="bi bi-clock-history text-primary me-1"></i> Proof submitted – pending review
                            </span>
                        <?php else: ?>
                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle fs-6 py-2 px-3 fw-bold">
                                <i class="bi bi-shield-exclamation text-warning me-1"></i> Unverified claim
                            </span>
                        <?php endif; ?>
                    </div>

                    <!-- Action Buttons -->
                    <?php
                    // Check if current user was the buyer of this product in a completed order
                    $canRelist = false;
                    if ($currentUser && $product['status'] === 'sold') {
                        $bcStmt = $db->prepare("SELECT id FROM orders WHERE product_id = ? AND buyer_id = ? AND order_status = 'completed' LIMIT 1");
                        $bcStmt->execute([$productId, $currentUser['id']]);
                        $canRelist = (bool)$bcStmt->fetch();
                    }
                    ?>

                    <?php if ($canRelist): ?>
                        <div class="mb-3">
                            <a href="<?= url('products/create.php?relist_from=' . $product['id']) ?>" class="btn btn-warning w-100 py-3 fs-5 fw-bold shadow-sm">
                                <i class="bi bi-arrow-repeat me-1"></i> Relist this item
                            </a>
                            <small class="text-muted text-center d-block mt-1">Carry over verified ownership provenance into a new listing.</small>
                        </div>
                    <?php endif; ?>

                    <?php if ($isOwner): ?>
                        <div class="d-flex flex-column gap-2">
                            <a href="<?= url('products/edit.php?id=' . $product['id']) ?>" class="btn btn-outline-primary w-100 py-2 fw-semibold">
                                <i class="bi bi-pencil-square me-1"></i> Edit Listing Details
                            </a>
                            <form method="POST" action="<?= url('products/delete.php') ?>" data-confirm="Are you sure you want to remove this listing from the marketplace?">
                                <?= csrf_field() ?>
                                <input type="hidden" name="product_id" value="<?= $product['id'] ?>">
                                <button type="submit" class="btn btn-outline-danger w-100 py-2 fw-semibold">
                                    <i class="bi bi-trash3 me-1"></i> Remove Listing
                                </button>
                            </form>
                        </div>
                    <?php else: ?>
                        <div class="d-flex flex-column gap-2">
                            <?php if ($product['status'] === 'available'): ?>
                                <a href="<?= url('orders/checkout.php?product_id=' . $product['id']) ?>" class="btn btn-primary w-100 py-3 fs-5 shadow-sm">
                                    <i class="bi bi-bag-check-fill me-1"></i> Buy Now / Reserve Item
                                </a>
                                <a href="<?= url('chat/conversation.php?product_id=' . $product['id']) ?>" class="btn btn-accent w-100 py-2 fs-6 shadow-sm">
                                    <i class="bi bi-chat-dots-fill me-1"></i> Chat with Seller
                                </a>
                            <?php elseif ($product['status'] === 'reserved'): ?>
                                <button class="btn btn-warning w-100 py-3 fs-5 fw-bold" disabled>
                                    <i class="bi bi-hourglass-split me-1"></i> Item Currently Reserved
                                </button>
                                <a href="<?= url('chat/conversation.php?product_id=' . $product['id']) ?>" class="btn btn-outline-secondary w-100 py-2">
                                    <i class="bi bi-chat-dots me-1"></i> Contact Seller
                                </a>
                            <?php else: ?>
                                <button class="btn btn-secondary w-100 py-3 fs-5" disabled>
                                    <i class="bi bi-check2-all me-1"></i> This Item Has Been Sold
                                </button>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Price Transparency & Algorithmic Panel -->
                <div class="price-engine-box mb-3">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <div class="d-flex align-items-center gap-2">
                            <i class="bi bi-graph-up-arrow text-primary fs-5"></i>
                            <h6 class="fw-bold mb-0 text-dark">Price Transparency Engine</h6>
                        </div>
                        <span class="badge bg-light text-primary border" style="font-size:0.65rem;">FAIR VALUATION</span>
                    </div>

                    <div class="p-3 bg-white rounded-3 border mb-2">
                        <div class="d-flex justify-content-between align-items-baseline mb-1">
                            <span class="small text-muted">Fair Campus Range:</span>
                            <span class="fw-bold text-dark"><?= format_price($priceSuggestion['min_price']) ?> – <?= format_price($priceSuggestion['max_price']) ?></span>
                        </div>
                        <div class="d-flex justify-content-between align-items-baseline">
                            <span class="small text-muted">Suggested Target:</span>
                            <span class="fw-bold text-primary fs-5"><?= format_price($priceSuggestion['recommended_price']) ?></span>
                        </div>
                    </div>

                    <p class="small text-secondary mb-0" style="font-size:0.8rem; line-height:1.5;">
                        <i class="bi bi-info-circle me-1 text-primary"></i> <?= e($priceSuggestion['explanation']) ?>
                    </p>
                </div>

                <!-- Seller Profile Card -->
                <div class="card card-uniswap border-0 shadow-sm p-3 mb-3">
                    <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
                        <div class="d-flex align-items-center gap-3">
                            <img src="<?= $product['seller_avatar'] ? asset($product['seller_avatar']) : asset('assets/img/avatars/user1.png') ?>" alt="<?= e($product['seller_name']) ?>" class="rounded-circle" width="56" height="56" style="object-fit:cover;">
                            <div>
                                <div class="d-flex align-items-center gap-1">
                                    <a href="<?= url('student/profile.php?id=' . $product['seller_id']) ?>" class="fw-bold text-dark text-decoration-none">
                                        <?= e($product['seller_name']) ?>
                                    </a>
                                    <?php if ($product['seller_verification_status'] === 'verified'): ?>
                                        <i class="bi bi-patch-check-fill text-primary" title="Verified JECRC Student"></i>
                                    <?php endif; ?>
                                </div>
                                <div class="small text-muted"><?= e($product['seller_course']) ?> • <?= e($product['seller_year']) ?></div>
                                <div class="d-flex align-items-center gap-2 mt-1">
                                    <span class="badge-verified-student" style="font-size:0.7rem;"><i class="bi bi-mortarboard-fill"></i> JECRC Student</span>
                                </div>
                            </div>
                        </div>
                        <a href="<?= url('student/profile.php?id=' . $product['seller_id']) ?>" class="btn btn-light btn-sm border small">
                            Profile
                        </a>
                    </div>

                    <div class="row g-2 text-center border-top pt-2 small">
                        <div class="col-6 border-end">
                            <div class="text-muted" style="font-size:0.75rem;">Seller Rating</div>
                            <div class="fw-bold text-warning d-flex align-items-center justify-content-center gap-1">
                                <i class="bi bi-star-fill"></i>
                                <span><?= $sellerReviews['total_reviews'] > 0 ? number_format((float)$sellerReviews['avg_rating'], 1) : 'New' ?></span>
                                <span class="text-muted fw-normal">(<?= (int)$sellerReviews['total_reviews'] ?>)</span>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="text-muted" style="font-size:0.75rem;">Campus Sales</div>
                            <div class="fw-bold text-dark"><?= $totalItemsSold ?> item<?= $totalItemsSold !== 1 ? 's' : '' ?> sold</div>
                        </div>
                    </div>
                </div>

                <!-- Safety & Report Actions -->
                <div class="d-flex justify-content-between align-items-center px-2 small text-muted flex-wrap gap-2">
                    <span><i class="bi bi-shield-check text-success me-1"></i> Cash / Escrow Protected</span>
                    <?php if (!$isOwner): ?>
                        <div class="d-flex align-items-center gap-3">
                            <button type="button" class="btn btn-link text-muted btn-sm p-0 text-decoration-none" data-bs-toggle="modal" data-bs-target="#reportModal">
                                <i class="bi bi-flag me-1"></i> Report listing
                            </button>
                            <button type="button" class="btn btn-link text-muted btn-sm p-0 text-decoration-none" data-bs-toggle="modal" data-bs-target="#reportUserModal">
                                <i class="bi bi-person-exclamation me-1"></i> Report user
                            </button>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Similar Campus Products -->
    <?php if (!empty($similarProducts)): ?>
        <div class="mt-5 pt-3">
            <h4 class="fw-bold text-dark mb-4">Similar Items in <?= e($product['category_name']) ?></h4>
            <div class="row g-4">
                <?php foreach ($similarProducts as $sim): ?>
                    <div class="col-md-3 col-6">
                        <a href="<?= url('products/view.php?id=' . $sim['id']) ?>" class="text-decoration-none">
                            <div class="product-card">
                                <div class="product-img-wrapper">
                                    <img src="<?= asset($sim['image_path'] ?: 'assets/img/demo/cycle_1.jpg') ?>" class="product-img" alt="<?= e($sim['title']) ?>" loading="lazy">
                                </div>
                                <div class="product-content">
                                    <div class="product-price mb-1"><?= format_price($sim['price']) ?></div>
                                    <h6 class="fw-semibold text-dark text-truncate mb-2"><?= e($sim['title']) ?></h6>
                                    <div class="d-flex justify-content-between align-items-center mt-auto small text-muted">
                                        <span class="text-capitalize"><?= str_replace('_', ' ', $sim['condition']) ?></span>
                                        <span><i class="bi bi-geo-alt"></i> <?= e($sim['campus_location']) ?></span>
                                    </div>
                                </div>
                            </div>
                        </a>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

<!-- Report Listing Modal -->
<div class="modal fade" id="reportModal" tabindex="-1" aria-labelledby="reportModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius:16px;">
            <div class="modal-header border-bottom-0 pt-4 px-4">
                <h5 class="modal-title fw-bold" id="reportModalLabel">Report Campus Listing</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body px-4">
                <form id="reportForm">
                    <input type="hidden" name="product_id" value="<?= $product['id'] ?>">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Reason for reporting *</label>
                        <select name="reason" class="form-select" required>
                            <option value="Prohibited or restricted item">Prohibited or restricted campus item</option>
                            <option value="Fake or misleading original price claim">Fake or misleading original price claim</option>
                            <option value="Counterfeit or fraudulent product">Counterfeit or fraudulent product</option>
                            <option value="Suspicious or abusive seller behavior">Suspicious or abusive seller behavior</option>
                            <option value="Other university policy violation">Other university policy violation</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Additional Details (Optional)</label>
                        <textarea name="details" class="form-control" rows="3" placeholder="Provide any additional context for campus administrators..."></textarea>
                    </div>
                    <button type="submit" class="btn btn-danger w-100 py-2">Submit Report</button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Report User Modal -->
<div class="modal fade" id="reportUserModal" tabindex="-1" aria-labelledby="reportUserModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius:16px;">
            <div class="modal-header border-bottom-0 pt-4 px-4">
                <h5 class="modal-title fw-bold" id="reportUserModalLabel">Report Seller Account</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body px-4">
                <form id="reportUserForm">
                    <input type="hidden" name="user_id" value="<?= $product['seller_id'] ?>">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Reason for reporting <?= e($product['seller_name']) ?> *</label>
                        <select name="reason" class="form-select" required>
                            <option value="Harassment or abusive messages">Harassment or abusive messages</option>
                            <option value="Suspected scam or fraud attempt">Suspected scam or fraud attempt</option>
                            <option value="Fake student identity or impersonation">Fake student identity or impersonation</option>
                            <option value="Repeated no-show at campus meetup">Repeated no-show at campus meetup</option>
                            <option value="Other university policy violation">Other university policy violation</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Additional Details (Optional)</label>
                        <textarea name="details" class="form-control" rows="3" placeholder="Describe what happened for campus administrators..."></textarea>
                    </div>
                    <button type="submit" class="btn btn-danger w-100 py-2">Submit User Report</button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    // Gallery Thumbnail Switcher
    const mainImg = document.getElementById('mainGalleryImg');
    const thumbRow = document.getElementById('thumbGalleryRow');

    if (thumbRow && mainImg) {
        thumbRow.addEventListener('click', function (e) {
            const item = e.target.closest('.gallery-thumb-item');
            if (item) {
                const fullSrc = item.dataset.fullSrc;
                if (fullSrc) {
                    mainImg.style.opacity = '0.5';
                    setTimeout(() => {
                        mainImg.src = fullSrc;
                        mainImg.style.opacity = '1';
                    }, 100);

                    document.querySelectorAll('.gallery-thumb-item').forEach(i => {
                        i.classList.remove('border-primary', 'shadow-sm');
                    });
                    item.classList.add('border-primary', 'shadow-sm');
                }
            }
        });
    }

    // Report Form Handling (Listing & User)
    function bindReportForm(formId, modalId, successMsg) {
        const form = document.getElementById(formId);
        if (!form) return;
        form.addEventListener('submit', async function (e) {
            e.preventDefault();
            const formData = new FormData(form);
            const res = await UniSwap.fetch(`${window.UNISWAP_BASE_URL}/api/report.php`, {
                method: 'POST',
                body: new URLSearchParams(formData)
            });

            const modal = bootstrap.Modal.getInstance(document.getElementById(modalId));
            if (modal) modal.hide();

            if (res.success) {
                UniSwap.toast(successMsg, 'success', 'Report Submitted');
                form.reset();
            } else {
                UniSwap.toast(res.message || 'Could not submit report.', 'danger');
            }
        });
    }

    bindReportForm('reportForm', 'reportModal', 'Thank you. Campus administrators have received your listing report.');
    bindReportForm('reportUserForm', 'reportUserModal', 'Thank you. Campus administrators have received your user report.');
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
