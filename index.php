<?php
/**
 * UniSwap - Landing Page
 * Hero section, live search, campus metrics, workflow, category grid, featured listings, and safety zones
 */

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/price_engine.php';

$db = get_db();

// Fetch platform statistics
$stats = [
    'total_products'  => (int)$db->query("SELECT COUNT(*) FROM products WHERE status = 'available'")->fetchColumn(),
    'verified_users'  => (int)$db->query("SELECT COUNT(*) FROM users WHERE role = 'student' AND verification_status = 'verified'")->fetchColumn(),
    'completed_sales' => (int)$db->query("SELECT COUNT(*) FROM orders WHERE order_status = 'completed'")->fetchColumn(),
    'categories'      => (int)$db->query("SELECT COUNT(*) FROM categories")->fetchColumn()
];

// Fetch categories with listing counts
$catStmt = $db->query("
    SELECT c.*, COUNT(p.id) AS count
    FROM categories c
    LEFT JOIN products p ON c.id = p.category_id AND p.status = 'available'
    GROUP BY c.id
    ORDER BY count DESC, c.name ASC
");
$categories = $catStmt->fetchAll();

// Fetch 8 featured latest available listings
$featuredStmt = $db->query("
    SELECT p.id, p.title, p.price, p.claimed_original_price, p.condition, p.campus_location, p.purchase_year,
           c.id AS category_id, c.name AS category_name, c.depreciation_rate_per_year,
           u.full_name AS seller_name, u.verification_status AS seller_verification,
           (SELECT COALESCE(ROUND(AVG(r.rating), 1), 0) FROM reviews r WHERE r.reviewee_id = u.id) AS seller_rating,
           (SELECT COUNT(*) FROM reviews r WHERE r.reviewee_id = u.id) AS seller_reviews_count,
           (SELECT image_path FROM product_images WHERE product_id = p.id ORDER BY is_primary DESC, id ASC LIMIT 1) AS image_path,
           EXISTS (SELECT 1 FROM purchase_proofs WHERE product_id = p.id AND verified_by_admin = 1) AS is_proof_verified
    FROM products p
    JOIN categories c ON p.category_id = c.id
    JOIN users u ON p.seller_id = u.id
    WHERE p.status = 'available'
    ORDER BY p.id DESC
    LIMIT 8
");
$featuredProducts = $featuredStmt->fetchAll();

// Fetch up to 2 recent real student reviews (if any completed orders have reviews)
$recentReviews = $db->query("
    SELECT r.rating, r.comment, u.full_name, u.course, u.avatar
    FROM reviews r
    JOIN users u ON r.reviewer_id = u.id
    WHERE r.comment IS NOT NULL AND r.comment != ''
    ORDER BY r.id DESC
    LIMIT 2
")->fetchAll();

$pageTitle = 'UniSwap • JECRC University Second-Hand Marketplace';
$pageDescription = 'Buy and sell textbooks, bicycles, monitors, room coolers, and hostel essentials safely between verified students at JECRC University, Jaipur.';
require_once __DIR__ . '/includes/header.php';
?>

<!-- Hero Section -->
<section class="py-5" style="background: linear-gradient(145deg, #1e1b4b 0%, #312e81 40%, #0f766e 100%); color: #ffffff; position: relative; overflow: hidden;">
    <!-- Abstract Glow Orbs -->
    <div style="position: absolute; top: -100px; right: -80px; width: 420px; height: 420px; background: rgba(20, 184, 166, 0.22); border-radius: 50%; filter: blur(90px); pointer-events: none;"></div>
    <div style="position: absolute; bottom: -80px; left: -60px; width: 380px; height: 380px; background: rgba(99, 102, 241, 0.25); border-radius: 50%; filter: blur(80px); pointer-events: none;"></div>

    <div class="container-xl py-4 position-relative" style="z-index: 1;">
        <div class="row align-items-center g-5">
            <div class="col-lg-7">
                <!-- University Pill Badge -->
                <div class="d-inline-flex align-items-center gap-2 px-3 py-1 rounded-pill mb-3" style="background: rgba(255, 255, 255, 0.12); backdrop-filter: blur(8px); border: 1px solid rgba(255, 255, 255, 0.2); font-size: 0.825rem; font-weight: 600;">
                    <i class="bi bi-mortarboard-fill text-warning"></i> Exclusively for JECRC University, Jaipur
                </div>

                <h1 class="display-4 fw-extrabold tracking-tight mb-3 text-white" style="letter-spacing: -0.03em; line-height: 1.15; font-weight: 800;">
                    Buy & Sell Pre-Loved Campus Gear with <span style="background: linear-gradient(90deg, #5eead4, #93c5fd); -webkit-background-clip: text; -webkit-text-fill-color: transparent;">True Price Transparency</span>.
                </h1>

                <p class="fs-5 text-indigo-100 mb-4" style="color: #e0e7ff; max-width: 580px; font-weight: 400; line-height: 1.6;">
                    No scammers. No middleman commissions. Connect directly with fellow students on campus, verify original purchase bills, and get algorithmic fair price recommendations.
                </p>

                <!-- Integrated Hero Search Form -->
                <div class="p-2 rounded-4 mb-4 shadow-lg" style="background: rgba(255, 255, 255, 0.95); backdrop-filter: blur(10px); max-width: 620px;">
                    <form action="<?= url('products/browse.php') ?>" method="GET" class="row g-2 align-items-center">
                        <div class="col-md-7">
                            <div class="input-group">
                                <span class="input-group-text bg-transparent border-0 text-muted ps-3"><i class="bi bi-search fs-5"></i></span>
                                <input type="text" name="q" class="form-control border-0 shadow-none ps-2" placeholder="Textbooks, cycle, monitor, kettle..." style="font-size:0.95rem;">
                            </div>
                        </div>
                        <div class="col-md-5 d-flex gap-2">
                            <select name="category" class="form-select border-0 shadow-none bg-light small" style="font-size:0.85rem;">
                                <option value="all">All Categories</option>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?= e($cat['slug']) ?>"><?= e($cat['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit" class="btn btn-primary px-3 fw-bold flex-shrink-0" style="border-radius:10px;">
                                Search
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Quick Tags -->
                <div class="d-flex align-items-center gap-2 flex-wrap small text-indigo-200" style="color: #c7d2fe;">
                    <span class="fw-semibold">Popular:</span>
                    <a href="<?= url('products/browse.php?category=cycles-vehicles') ?>" class="badge rounded-pill bg-white text-dark text-decoration-none px-3 py-2 shadow-sm">Bicycles</a>
                    <a href="<?= url('products/browse.php?category=books-study-material') ?>" class="badge rounded-pill bg-white text-dark text-decoration-none px-3 py-2 shadow-sm">BCA Books</a>
                    <a href="<?= url('products/browse.php?category=appliances') ?>" class="badge rounded-pill bg-white text-dark text-decoration-none px-3 py-2 shadow-sm">Induction Cookers</a>
                    <a href="<?= url('products/browse.php?category=electronics') ?>" class="badge rounded-pill bg-white text-dark text-decoration-none px-3 py-2 shadow-sm">Monitors</a>
                </div>
            </div>

            <!-- Right Hero Graphic / Feature Teaser -->
            <div class="col-lg-5">
                <div class="p-4 rounded-4 shadow-2xl" style="background: rgba(255, 255, 255, 0.1); backdrop-filter: blur(16px); border: 1px solid rgba(255, 255, 255, 0.2);">
                    <div class="d-flex align-items-center justify-content-between mb-3 border-bottom pb-3" style="border-color: rgba(255, 255, 255, 0.15) !important;">
                        <div class="d-flex align-items-center gap-2">
                            <i class="bi bi-shield-check-fill text-teal fs-4" style="color:#2dd4bf;"></i>
                            <div class="fw-bold text-white">Price Transparency Card</div>
                        </div>
                        <span class="badge bg-success" style="font-size:0.7rem;">Verified Deal</span>
                    </div>

                    <div class="p-3 rounded-3 mb-3" style="background: rgba(15, 23, 42, 0.4); border: 1px solid rgba(255, 255, 255, 0.1);">
                        <div class="small text-indigo-200 mb-1" style="color:#c7d2fe;">Item: Hero Sprint 26T Mountain Cycle</div>
                        <div class="d-flex justify-content-between align-items-baseline">
                            <span class="fs-3 fw-extrabold text-white">₹3,800</span>
                            <span class="small text-muted text-decoration-line-through" style="color:#94a3b8 !important;">Original: ₹7,200</span>
                        </div>
                        <div class="mt-2 progress" style="height: 6px;">
                            <div class="progress-bar bg-teal" style="width: 75%; background-color: #14b8a6;"></div>
                        </div>
                        <div class="d-flex justify-content-between small mt-1" style="font-size:0.7rem; color:#cbd5e1;">
                            <span>Min: ₹3,350</span>
                            <span class="fw-bold text-teal" style="color:#2dd4bf;">Fair Market Price</span>
                            <span>Max: ₹4,250</span>
                        </div>
                    </div>

                    <div class="small text-indigo-100" style="color:#e0e7ff; line-height: 1.5;">
                        <i class="bi bi-check2-circle text-teal me-1" style="color:#2dd4bf;"></i> 2 years age • 15% annual depreciation • 70% physical condition multiplier applied.
                    </div>

                    <div class="mt-4 pt-3 border-top d-flex gap-2" style="border-color: rgba(255, 255, 255, 0.15) !important;">
                        <a href="<?= url('products/browse.php') ?>" class="btn btn-accent btn-sm w-50 py-2">
                            Browse All
                        </a>
                        <a href="<?= url('products/create.php') ?>" class="btn btn-outline-light btn-sm w-50 py-2">
                            Sell My Item
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Live Campus Metrics Strip -->
<section class="py-4 bg-white border-bottom shadow-sm">
    <div class="container-xl">
        <div class="row g-4 text-center">
            <div class="col-md-3 col-6 border-end-md">
                <div class="fs-2 fw-extrabold text-primary mb-0"><?= $stats['total_products'] ?>+</div>
                <div class="small text-muted fw-semibold">Live Campus Listings</div>
            </div>
            <div class="col-md-3 col-6 border-end-md">
                <div class="fs-2 fw-extrabold text-teal mb-0" style="color:var(--accent-600);"><?= $stats['verified_users'] ?></div>
                <div class="small text-muted fw-semibold">Verified JECRC Students</div>
            </div>
            <div class="col-md-3 col-6 border-end-md">
                <div class="fs-2 fw-extrabold text-dark mb-0"><?= $stats['completed_sales'] ?>+</div>
                <div class="small text-muted fw-semibold">Campus Handover Orders</div>
            </div>
            <div class="col-md-3 col-6">
                <div class="fs-2 fw-extrabold text-warning mb-0"><?= $stats['categories'] ?></div>
                <div class="small text-muted fw-semibold">Specialized Categories</div>
            </div>
        </div>
    </div>
</section>

<!-- How It Works Section -->
<section class="py-5" id="how-it-works">
    <div class="container-xl py-3">
        <div class="text-center mb-5">
            <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-3 py-1 rounded-pill small fw-bold mb-2">CAMPUS WORKFLOW</span>
            <h2 class="fw-bold text-dark">How UniSwap Works for You</h2>
            <p class="text-secondary small mx-auto" style="max-width: 520px;">
                Designed specifically for campus life: safe handovers, verified peers, and fair pricing formulas.
            </p>
        </div>

        <div class="row g-4">
            <!-- Step 1 -->
            <div class="col-md-4">
                <div class="card card-uniswap border-0 shadow-sm p-4 h-100 text-center">
                    <div class="brand-icon-box mx-auto mb-3" style="width:58px; height:58px; font-size:1.6rem;">
                        <i class="bi bi-person-badge-fill"></i>
                    </div>
                    <h5 class="fw-bold text-dark mb-2">1. Verify Your Student ID</h5>
                    <p class="small text-secondary mb-0">
                        Upload your JECRC University identity card to unlock trusted status. Only verified students can post listings and make purchase offers.
                    </p>
                </div>
            </div>

            <!-- Step 2 -->
            <div class="col-md-4">
                <div class="card card-uniswap border-0 shadow-sm p-4 h-100 text-center">
                    <div class="brand-icon-box mx-auto mb-3" style="width:58px; height:58px; font-size:1.6rem; background: linear-gradient(135deg, var(--accent-600), #0284c7);">
                        <i class="bi bi-calculator-fill"></i>
                    </div>
                    <h5 class="fw-bold text-dark mb-2">2. Algorithmic Price Guidance</h5>
                    <p class="small text-secondary mb-0">
                        Our engine uses annual category depreciation rates, age, and condition multipliers to recommend a transparent, fair price range to both buyers and sellers.
                    </p>
                </div>
            </div>

            <!-- Step 3 -->
            <div class="col-md-4">
                <div class="card card-uniswap border-0 shadow-sm p-4 h-100 text-center">
                    <div class="brand-icon-box mx-auto mb-3" style="width:58px; height:58px; font-size:1.6rem; background: linear-gradient(135deg, #10b981, #059669);">
                        <i class="bi bi-shield-check"></i>
                    </div>
                    <h5 class="fw-bold text-dark mb-2">3. Safe Campus Handover</h5>
                    <p class="small text-secondary mb-0">
                        Meet at designated campus spots (e.g. cafeteria or central lawn). Pay securely via Razorpay Escrow, direct Seller UPI QR, or Cash on Meetup.
                    </p>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Browse Categories Grid -->
<section class="py-5 bg-light">
    <div class="container-xl">
        <div class="d-flex justify-content-between align-items-end mb-4 flex-wrap gap-2">
            <div>
                <span class="badge bg-teal-subtle text-teal border border-teal-subtle px-3 py-1 rounded-pill small fw-bold mb-2" style="background:#ccfbf1; color:#0f766e; border-color:#99f6e4;">CAMPUS CATEGORIES</span>
                <h3 class="fw-bold text-dark mb-0">Browse by Gear Category</h3>
            </div>
            <a href="<?= url('products/browse.php') ?>" class="text-decoration-none fw-semibold small text-primary">
                View All Categories <i class="bi bi-arrow-right"></i>
            </a>
        </div>

        <div class="row g-3">
            <?php foreach ($categories as $c): ?>
                <div class="col-lg-2 col-md-3 col-6">
                    <a href="<?= url('products/browse.php?category=' . urlencode($c['slug'])) ?>" class="text-decoration-none">
                        <div class="card card-uniswap border-0 shadow-sm p-3 text-center h-100 hover-lift">
                            <div class="mx-auto mb-2 d-flex align-items-center justify-content-center rounded-circle" style="width:48px; height:48px; background:#eef2ff; color:var(--primary-700); font-size:1.35rem;">
                                <i class="bi <?= e($c['icon']) ?>"></i>
                            </div>
                            <h6 class="fw-semibold text-dark mb-1 small text-truncate"><?= e($c['name']) ?></h6>
                            <span class="badge bg-light text-muted border" style="font-size:0.7rem;"><?= (int)$c['count'] ?> item<?= (int)$c['count'] !== 1 ? 's' : '' ?></span>
                        </div>
                    </a>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- Featured Campus Listings -->
<section class="py-5">
    <div class="container-xl">
        <div class="d-flex justify-content-between align-items-end mb-4 flex-wrap gap-2">
            <div>
                <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-3 py-1 rounded-pill small fw-bold mb-2">HOT ON CAMPUS</span>
                <h3 class="fw-bold text-dark mb-0">Fresh Listings from Students</h3>
            </div>
            <a href="<?= url('products/browse.php') ?>" class="btn btn-outline-primary btn-sm px-3">
                See All Listings <i class="bi bi-arrow-right"></i>
            </a>
        </div>

        <?php if (empty($featuredProducts)): ?>
            <div class="card card-uniswap border-0 shadow-sm p-5 text-center">
                <i class="bi bi-tags text-muted mb-2" style="font-size: 2.5rem;"></i>
                <h5 class="fw-bold text-dark">No listings posted yet</h5>
                <p class="text-secondary small mb-3">Verify your student ID and be the first student on campus to list textbooks, electronics, or room gear.</p>
                <div>
                    <a href="<?= url('products/create.php') ?>" class="btn btn-primary btn-sm px-4">List an Item</a>
                </div>
            </div>
        <?php else: ?>
        <div class="row g-4">
            <?php foreach ($featuredProducts as $item): ?>
                <?php
                // Evaluate deal quality
                $suggest = PriceEngine::suggest(
                    (int)$item['category_id'],
                    (int)$item['purchase_year'],
                    $item['condition'],
                    (float)$item['claimed_original_price'],
                    (bool)$item['is_proof_verified'],
                    $item['title'],
                    (int)$item['id'],
                    $db
                );
                $deal = PriceEngine::evaluateDeal((float)$item['price'], $suggest['min_price'], $suggest['max_price']);
                ?>
                <div class="col-lg-3 col-md-4 col-sm-6">
                    <div class="product-card">
                        <div class="product-img-wrapper">
                            <img src="<?= asset($item['image_path'] ?: 'assets/img/demo/cycle_1.jpg') ?>" class="product-img" alt="<?= e($item['title']) ?>" loading="lazy">
                            <button type="button" class="wishlist-btn wishlist-toggle-btn" data-product-id="<?= $item['id'] ?>" title="Save">
                                <i class="bi bi-heart"></i>
                            </button>
                            <div class="product-deal-tag">
                                <span class="<?= $deal['bs_badge'] ?> text-white fw-bold px-2 py-1 rounded-pill" style="font-size:0.65rem;">
                                    <i class="bi <?= $deal['icon'] ?>"></i> <?= $deal['label'] ?>
                                </span>
                            </div>
                        </div>
                        <div class="product-content">
                            <div class="d-flex justify-content-between align-items-baseline mb-1">
                                <div class="product-price"><?= format_price($item['price']) ?></div>
                                <div class="product-orig-price"><?= format_price($item['claimed_original_price']) ?></div>
                            </div>
                            <h6 class="fw-semibold text-dark mb-1 text-truncate">
                                <a href="<?= url('products/view.php?id=' . $item['id']) ?>" class="text-dark text-decoration-none"><?= e($item['title']) ?></a>
                            </h6>
                            <div class="d-flex align-items-center gap-1 small text-muted mb-2">
                                <span><?= e($item['seller_name']) ?></span>
                                <?php if ($item['seller_verification'] === 'verified'): ?>
                                    <i class="bi bi-patch-check-fill text-primary" title="Verified Student"></i>
                                <?php endif; ?>
                                <span class="ms-auto text-warning fw-semibold" style="font-size:0.75rem;" title="Seller Rating">
                                    <i class="bi bi-star-fill"></i>
                                    <?= (int)$item['seller_reviews_count'] > 0 ? number_format((float)$item['seller_rating'], 1) . ' (' . (int)$item['seller_reviews_count'] . ')' : 'New' ?>
                                </span>
                            </div>
                            <div class="d-flex justify-content-between align-items-center mt-auto pt-2 border-top small text-muted" style="font-size:0.75rem;">
                                <span><i class="bi bi-geo-alt"></i> <?= e($item['campus_location']) ?></span>
                                <span class="badge bg-light text-dark border"><?= ucwords(str_replace('_', ' ', $item['condition'])) ?></span>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</section>

<!-- Designated Campus Meetup Zones -->
<section class="py-5 bg-white border-top border-bottom" id="safety-tips">
    <div class="container-xl">
        <div class="row align-items-center g-4">
            <div class="col-lg-6">
                <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-1 rounded-pill small fw-bold mb-2">CAMPUS SAFETY</span>
                <h3 class="fw-bold text-dark mb-3">Safe & Transparent Campus Meetup Zones</h3>
                <p class="text-secondary small mb-4">
                    UniSwap eliminates the danger of meeting strangers off-campus. All exchanges occur right inside JECRC University at well-lit, CCTV-monitored student zones.
                </p>

                <div class="d-flex flex-column gap-3">
                    <div class="d-flex align-items-start gap-3 p-3 rounded-3 bg-light border">
                        <i class="bi bi-cup-hot-fill fs-3 text-primary mt-1"></i>
                        <div>
                            <div class="fw-bold text-dark">Central University Cafeteria & Food Court</div>
                            <div class="small text-muted">Ideal spot for exchanging electronics, headphones, and testing laptops over a cup of coffee.</div>
                        </div>
                    </div>

                    <div class="d-flex align-items-start gap-3 p-3 rounded-3 bg-light border">
                        <i class="bi bi-book-half fs-3 text-teal mt-1" style="color:var(--accent-600);"></i>
                        <div>
                            <div class="fw-bold text-dark">Central Library Plaza & Front Steps</div>
                            <div class="small text-muted">Quiet, open public area perfect for book handovers, course notes, and study material.</div>
                        </div>
                    </div>

                    <div class="d-flex align-items-start gap-3 p-3 rounded-3 bg-light border">
                        <i class="bi bi-bicycle fs-3 text-success mt-1"></i>
                        <div>
                            <div class="fw-bold text-dark">Hostel Block Parking & Cycle Hubs</div>
                            <div class="small text-muted">Open space with room for test-riding bicycles, inspecting study tables, and room appliances.</div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="p-4 p-md-5 rounded-4 shadow-sm" style="background: linear-gradient(135deg, #f8fafc, #eef2ff); border: 1.5px solid #c7d2fe;">
                    <?php if (!empty($recentReviews)): ?>
                        <div class="brand-icon-box mb-3" style="width:48px; height:48px; font-size:1.4rem;">
                            <i class="bi bi-chat-heart-fill"></i>
                        </div>
                        <h4 class="fw-bold text-dark mb-2">Recent Student Reviews</h4>
                        <p class="text-secondary small mb-4">Verified feedback from completed JECRC campus handovers.</p>
                        <?php foreach ($recentReviews as $idx => $rev): ?>
                            <blockquote class="blockquote small text-secondary mb-2 fst-italic">
                                "<?= e($rev['comment']) ?>"
                            </blockquote>
                            <div class="d-flex align-items-center gap-2 <?= $idx === 0 && count($recentReviews) > 1 ? 'mb-4' : '' ?>">
                                <img src="<?= $rev['avatar'] ? asset($rev['avatar']) : asset('assets/img/avatars/user1.png') ?>" class="rounded-circle" width="36" height="36" style="object-fit:cover;" alt="<?= e($rev['full_name']) ?>" loading="lazy">
                                <div>
                                    <div class="fw-bold small text-dark mb-0"><?= e($rev['full_name']) ?></div>
                                    <div class="text-muted" style="font-size:0.75rem;"><?= e($rev['course']) ?> • <?= (int)$rev['rating'] ?>/5 Stars</div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="brand-icon-box mb-3" style="width:48px; height:48px; font-size:1.4rem;">
                            <i class="bi bi-shield-lock-fill"></i>
                        </div>
                        <h4 class="fw-bold text-dark mb-2">Campus Trust & Escrow Protections</h4>
                        <p class="text-secondary small mb-4">Built by BCA students at JECRC University for safe peer trading.</p>
                        <ul class="list-unstyled small text-secondary mb-0 d-flex flex-column gap-3">
                            <li class="d-flex align-items-start gap-2">
                                <i class="bi bi-patch-check-fill text-primary mt-1"></i>
                                <span><strong>Student ID Verification:</strong> Only admin-approved JECRC students can list items or place orders.</span>
                            </li>
                            <li class="d-flex align-items-start gap-2">
                                <i class="bi bi-lock-fill text-success mt-1"></i>
                                <span><strong>Escrow & Handover Confirmation:</strong> Online payments stay held until you inspect the item and confirm receipt.</span>
                            </li>
                            <li class="d-flex align-items-start gap-2">
                                <i class="bi bi-clock-history text-teal mt-1" style="color:var(--accent-600);"></i>
                                <span><strong>Ownership Provenance & Reviews:</strong> Genuine student reviews and transfer history unlock automatically after completed trades.</span>
                            </li>
                        </ul>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Final CTA Banner -->
<section class="py-5" style="background: linear-gradient(135deg, var(--primary-800), var(--primary-900)); color: #ffffff;">
    <div class="container-xl py-4 text-center">
        <h2 class="display-6 fw-extrabold mb-3 text-white">Graduating Soon or Moving Hostels?</h2>
        <p class="fs-6 text-indigo-200 mb-4 mx-auto" style="color:#c7d2fe; max-width: 580px;">
            Turn your study desks, kettles, monitors, and course books into instant cash while helping your juniors save money.
        </p>
        <div class="d-flex justify-content-center gap-3 flex-wrap">
            <a href="<?= url('products/create.php') ?>" class="btn btn-accent px-4 py-2 fw-semibold fs-6 shadow">
                <i class="bi bi-plus-circle me-1"></i> List an Item Now
            </a>
            <a href="<?= url('auth/register.php') ?>" class="btn btn-outline-light px-4 py-2 fw-semibold fs-6">
                Register Student Account
            </a>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
