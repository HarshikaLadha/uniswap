<?php
/**
 * UniSwap - Student Saved Items / Wishlist
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

require_login();
$currentUser = current_user();
$db = get_db();
$userId = (int)$currentUser['id'];

$stmt = $db->prepare("
    SELECT p.*,
           c.name AS category_name,
           (SELECT image_path FROM product_images WHERE product_id = p.id ORDER BY is_primary DESC, id ASC LIMIT 1) AS image_path,
           seller.full_name AS seller_name, seller.verification_status AS seller_verification,
           w.created_at AS saved_at
    FROM wishlists w
    JOIN products p ON w.product_id = p.id
    JOIN categories c ON p.category_id = c.id
    JOIN users seller ON p.seller_id = seller.id
    WHERE w.user_id = ? AND p.status != 'removed'
    ORDER BY w.created_at DESC
");
$stmt->execute([$userId]);
$wishlistItems = $stmt->fetchAll();

$pageTitle = 'Saved Wishlist';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h3 class="fw-bold text-dark mb-1">My Saved Items</h3>
            <p class="text-secondary small mb-0">Bookmarked campus gear and pre-loved essentials</p>
        </div>
        <a href="<?= url('products/browse.php') ?>" class="btn btn-outline-primary btn-sm">
            <i class="bi bi-search me-1"></i> Discover More Gear
        </a>
    </div>

    <?php if (!empty($wishlistItems)): ?>
        <div class="row g-4">
            <?php foreach ($wishlistItems as $item): ?>
                <div class="col-lg-3 col-md-4 col-sm-6">
                    <div class="product-card">
                        <div class="product-img-wrapper">
                            <img src="<?= asset($item['image_path'] ?: 'assets/img/demo/cycle_1.jpg') ?>" class="product-img" alt="<?= e($item['title']) ?>" loading="lazy">
                            <button type="button" class="wishlist-btn wishlist-toggle-btn active" data-product-id="<?= $item['id'] ?>" title="Remove from Wishlist">
                                <i class="bi bi-heart-fill text-danger"></i>
                            </button>
                            <?php if ($item['status'] !== 'available'): ?>
                                <div class="position-absolute bottom-0 start-0 m-2 badge bg-secondary text-uppercase" style="font-size:0.65rem;">
                                    <?= e($item['status']) ?>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="product-content">
                            <div class="d-flex justify-content-between align-items-baseline mb-1">
                                <div class="product-price"><?= format_price($item['price']) ?></div>
                                <div class="product-orig-price"><?= format_price($item['claimed_original_price']) ?></div>
                            </div>
                            <h6 class="fw-semibold text-dark mb-1 text-truncate">
                                <a href="<?= url('products/view.php?id=' . $item['id']) ?>" class="text-dark text-decoration-none">
                                    <?= e($item['title']) ?>
                                </a>
                            </h6>
                            <div class="small text-muted mb-3">
                                Seller: <?= e($item['seller_name']) ?>
                                <?php if ($item['seller_verification'] === 'verified'): ?>
                                    <i class="bi bi-patch-check-fill text-primary" title="Verified Student"></i>
                                <?php endif; ?>
                            </div>
                            <div class="mt-auto pt-2 border-top d-flex gap-2">
                                <a href="<?= url('products/view.php?id=' . $item['id']) ?>" class="btn btn-light border btn-sm w-50 py-1">View</a>
                                <?php if ($item['status'] === 'available'): ?>
                                    <a href="<?= url('orders/checkout.php?product_id=' . $item['id']) ?>" class="btn btn-primary btn-sm w-50 py-1">Buy Now</a>
                                <?php else: ?>
                                    <button class="btn btn-secondary btn-sm w-50 py-1" disabled>Unavailable</button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="card card-uniswap border-0 shadow-sm p-5 text-center">
            <i class="bi bi-heart text-muted" style="font-size: 3.5rem;"></i>
            <h5 class="fw-bold text-dark mt-3">Your wishlist is empty</h5>
            <p class="text-secondary small mb-3">Tap the heart icon on any listing while browsing to save it for later.</p>
            <a href="<?= url('products/browse.php') ?>" class="btn btn-primary btn-sm mx-auto" style="width: auto;">
                Explore Campus Listings
            </a>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
