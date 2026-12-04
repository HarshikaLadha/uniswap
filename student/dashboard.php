<?php
/**
 * UniSwap - Student Dashboard
 * Comprehensive metrics, monthly sales analytics with Chart.js, and recent transaction tables
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

require_login();
$currentUser = current_user();
$db = get_db();
$userId = (int)$currentUser['id'];

// Metrics
$activeListingsCount = (int)$db->query("SELECT COUNT(*) FROM products WHERE seller_id = {$userId} AND status = 'available'")->fetchColumn();
$soldItemsCount      = (int)$db->query("SELECT COUNT(*) FROM products WHERE seller_id = {$userId} AND status = 'sold'")->fetchColumn();
$totalEarnings       = (float)$db->query("SELECT COALESCE(SUM(amount), 0) FROM orders WHERE seller_id = {$userId} AND order_status = 'completed'")->fetchColumn();
$purchasesCount      = (int)$db->query("SELECT COUNT(*) FROM orders WHERE buyer_id = {$userId} AND order_status != 'cancelled'")->fetchColumn();
$totalPurchases      = (float)$db->query("SELECT COALESCE(SUM(amount), 0) FROM orders WHERE buyer_id = {$userId} AND order_status = 'completed'")->fetchColumn();
$unreadMessages      = get_unread_messages_count($userId, $db);
$wishlistCount       = (int)$db->query("SELECT COUNT(*) FROM wishlists WHERE user_id = {$userId}")->fetchColumn();

$ratStmt = $db->prepare("SELECT COUNT(*) AS cnt, COALESCE(ROUND(AVG(rating), 1), 0) AS avg_rating FROM reviews WHERE reviewee_id = ?");
$ratStmt->execute([$userId]);
$ratingRow = $ratStmt->fetch();
$avgRating = (float)$ratingRow['avg_rating'];
$ratingCount = (int)$ratingRow['cnt'];

// Real 6-month Earnings per Month
$months = [];
$earningsMap = [];
for ($i = 5; $i >= 0; $i--) {
    $ym = date('Y-m', strtotime("-{$i} months"));
    $months[$ym] = date('M Y', strtotime("-{$i} months"));
    $earningsMap[$ym] = 0.0;
}
$sixMonthsStart = date('Y-m-01 00:00:00', strtotime('-5 months'));
$earnStmt = $db->prepare("
    SELECT DATE_FORMAT(COALESCE(completed_at, created_at), '%Y-%m') AS ym, COALESCE(SUM(amount), 0) AS total
    FROM orders
    WHERE seller_id = ? AND order_status = 'completed'
      AND COALESCE(completed_at, created_at) >= ?
    GROUP BY ym
");
$earnStmt->execute([$userId, $sixMonthsStart]);
foreach ($earnStmt->fetchAll() as $row) {
    if (isset($earningsMap[$row['ym']])) {
        $earningsMap[$row['ym']] = (float)$row['total'];
    }
}
$earningsLabels = array_values($months);
$earningsValues = array_values($earningsMap);

// Listings by Category
$catStmt = $db->prepare("
    SELECT c.name, COUNT(p.id) AS count
    FROM products p
    JOIN categories c ON p.category_id = c.id
    WHERE p.seller_id = ? AND p.status != 'removed'
    GROUP BY c.id, c.name
    ORDER BY count DESC
");
$catStmt->execute([$userId]);
$myCatRows = $catStmt->fetchAll();
$myCatLabels = array_column($myCatRows, 'name');
$myCatCounts = array_map('intval', array_column($myCatRows, 'count'));

// Recent Activity
$actStmt = $db->prepare("SELECT action, created_at FROM activity_log WHERE user_id = ? ORDER BY id DESC LIMIT 6");
$actStmt->execute([$userId]);
$recentActivity = $actStmt->fetchAll();

// Recent Listings
$listStmt = $db->prepare("
    SELECT p.*,
           c.name AS category_name,
           (SELECT image_path FROM product_images WHERE product_id = p.id ORDER BY is_primary DESC, id ASC LIMIT 1) AS image_path
    FROM products p
    JOIN categories c ON p.category_id = c.id
    WHERE p.seller_id = ? AND p.status != 'removed'
    ORDER BY p.id DESC LIMIT 5
");
$listStmt->execute([$userId]);
$recentListings = $listStmt->fetchAll();

// Recent Purchases
$buyStmt = $db->prepare("
    SELECT o.*, p.title AS product_title, seller.full_name AS seller_name
    FROM orders o
    JOIN products p ON o.product_id = p.id
    JOIN users seller ON o.seller_id = seller.id
    WHERE o.buyer_id = ?
    ORDER BY o.id DESC LIMIT 5
");
$buyStmt->execute([$userId]);
$recentPurchases = $buyStmt->fetchAll();

// Recent Sales
$saleStmt = $db->prepare("
    SELECT o.*, p.title AS product_title, buyer.full_name AS buyer_name
    FROM orders o
    JOIN products p ON o.product_id = p.id
    JOIN users buyer ON o.buyer_id = buyer.id
    WHERE o.seller_id = ?
    ORDER BY o.id DESC LIMIT 5
");
$saleStmt->execute([$userId]);
$recentSales = $saleStmt->fetchAll();

$pageTitle = 'Student Dashboard';
$extraScripts = ['https://cdn.jsdelivr.net/npm/chart.js'];
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container py-4">
    <!-- Welcome Header Strip -->
    <div class="card card-uniswap border-0 shadow-sm p-4 mb-4" style="background: linear-gradient(135deg, #1e1b4b, #312e81); color: #ffffff;">
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-3">
            <div class="d-flex align-items-center gap-3">
                <img src="<?= $currentUser['avatar'] ? asset($currentUser['avatar']) : asset('assets/img/avatars/user1.png') ?>" alt="<?= e($currentUser['full_name']) ?>" class="rounded-circle border border-2 border-white" width="64" height="64" style="object-fit:cover;">
                <div>
                    <h3 class="fw-bold mb-1">Hello, <?= e($currentUser['full_name']) ?>!</h3>
                    <div class="text-indigo-200 small" style="color:#c7d2fe;">
                        <?= e($currentUser['course']) ?> (<?= e($currentUser['year']) ?>) • <?= e($currentUser['university_id_no']) ?>
                    </div>
                </div>
            </div>

            <div class="d-flex gap-2">
                <a href="<?= url('products/create.php') ?>" class="btn btn-accent btn-sm px-3 shadow">
                    <i class="bi bi-plus-circle me-1"></i> List New Item
                </a>
                <a href="<?= url('student/profile.php') ?>" class="btn btn-outline-light btn-sm px-3">
                    <i class="bi bi-gear me-1"></i> Settings
                </a>
            </div>
        </div>
    </div>

    <!-- Verification Status Banner -->
    <?php if ($currentUser['verification_status'] === 'verified'): ?>
        <div class="alert alert-success border-0 shadow-sm mb-4 d-flex align-items-center justify-content-between flex-wrap gap-2">
            <div class="d-flex align-items-center gap-2">
                <i class="bi bi-patch-check-fill fs-5"></i>
                <span class="small fw-semibold">Verified Student Account — Full access to listing, chat, and campus checkout is active.</span>
            </div>
            <a href="<?= url('student/profile.php?id=' . $userId) ?>" class="btn btn-sm btn-outline-success">View Public Profile</a>
        </div>
    <?php elseif ($currentUser['verification_status'] === 'pending'): ?>
        <div class="alert alert-warning border-0 shadow-sm mb-4 d-flex align-items-center justify-content-between flex-wrap gap-2">
            <div class="d-flex align-items-center gap-2">
                <i class="bi bi-clock-history fs-5"></i>
                <span class="small fw-semibold">ID Verification Pending — Campus administrators are reviewing your student ID card.</span>
            </div>
            <a href="<?= url('student/verification.php') ?>" class="btn btn-sm btn-warning">Check Status</a>
        </div>
    <?php else: ?>
        <div class="alert alert-danger border-0 shadow-sm mb-4 d-flex align-items-center justify-content-between flex-wrap gap-2">
            <div class="d-flex align-items-center gap-2">
                <i class="bi bi-exclamation-octagon-fill fs-5"></i>
                <span class="small fw-semibold">Account Unverified — Upload your student ID card to unlock selling and purchasing.</span>
            </div>
            <a href="<?= url('student/verification.php') ?>" class="btn btn-sm btn-danger">Verify Account Now</a>
        </div>
    <?php endif; ?>

    <!-- Stats Counters Grid (6 Stat Cards) -->
    <div class="row g-3 mb-4">
        <div class="col-lg-2 col-md-4 col-6">
            <div class="card card-uniswap border-0 shadow-sm p-3 text-center h-100">
                <div class="text-primary fs-3 mb-1"><i class="bi bi-tag-fill"></i></div>
                <div class="fs-4 fw-extrabold text-dark mb-0"><?= $activeListingsCount ?></div>
                <div class="small text-muted">Active Listings</div>
            </div>
        </div>

        <div class="col-lg-2 col-md-4 col-6">
            <div class="card card-uniswap border-0 shadow-sm p-3 text-center h-100">
                <div class="text-success fs-3 mb-1"><i class="bi bi-check2-circle"></i></div>
                <div class="fs-4 fw-extrabold text-dark mb-0"><?= $soldItemsCount ?></div>
                <div class="small text-muted">Items Sold</div>
            </div>
        </div>

        <div class="col-lg-2 col-md-4 col-6">
            <div class="card card-uniswap border-0 shadow-sm p-3 text-center h-100">
                <div class="text-teal fs-3 mb-1" style="color:var(--accent-600);"><i class="bi bi-currency-rupee"></i></div>
                <div class="fs-4 fw-extrabold text-dark mb-0"><?= format_price($totalEarnings) ?></div>
                <div class="small text-muted">Total Earnings</div>
            </div>
        </div>

        <div class="col-lg-2 col-md-4 col-6">
            <div class="card card-uniswap border-0 shadow-sm p-3 text-center h-100">
                <div class="text-info fs-3 mb-1"><i class="bi bi-bag-check-fill"></i></div>
                <div class="fs-4 fw-extrabold text-dark mb-0"><?= $purchasesCount ?></div>
                <div class="small text-muted">Purchases (<?= format_price($totalPurchases) ?>)</div>
            </div>
        </div>

        <div class="col-lg-2 col-md-4 col-6">
            <div class="card card-uniswap border-0 shadow-sm p-3 text-center h-100">
                <div class="text-danger fs-3 mb-1"><i class="bi bi-chat-dots-fill"></i></div>
                <div class="fs-4 fw-extrabold text-dark mb-0"><?= $unreadMessages ?></div>
                <div class="small text-muted">Unread Messages</div>
            </div>
        </div>

        <div class="col-lg-2 col-md-4 col-6">
            <div class="card card-uniswap border-0 shadow-sm p-3 text-center h-100">
                <div class="text-warning fs-3 mb-1"><i class="bi bi-star-fill"></i></div>
                <div class="fs-4 fw-extrabold text-dark mb-0"><?= $ratingCount > 0 ? number_format($avgRating, 1) : 'New' ?></div>
                <div class="small text-muted">Avg Rating (<?= $ratingCount ?>)</div>
            </div>
        </div>
    </div>

    <!-- Charts Row -->
    <div class="row g-4 mb-4">
        <!-- Earnings Per Month -->
        <div class="col-lg-7">
            <div class="card card-uniswap border-0 shadow-sm p-4 h-100">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="fw-bold text-dark mb-0">Earnings per Month</h5>
                    <span class="badge bg-light text-muted border">Last 6 Months</span>
                </div>
                <div style="height: 250px;">
                    <canvas id="salesAnalyticsChart"></canvas>
                </div>
            </div>
        </div>

        <!-- Listings by Category -->
        <div class="col-lg-5">
            <div class="card card-uniswap border-0 shadow-sm p-4 h-100">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="fw-bold text-dark mb-0">Listings by Category</h5>
                    <span class="badge bg-light text-muted border">Your Catalog</span>
                </div>
                <?php if (!empty($myCatCounts)): ?>
                    <div style="height: 250px;">
                        <canvas id="listingsByCatChart"></canvas>
                    </div>
                <?php else: ?>
                    <div class="text-center py-5 text-muted small">No listings posted yet to chart by category.</div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Quick Hub and Recent Activity -->
    <div class="row g-4 mb-4">
        <!-- Quick Actions -->
        <div class="col-lg-5">
            <div class="card card-uniswap border-0 shadow-sm p-4 h-100">
                <h5 class="fw-bold text-dark mb-3">Quick Actions</h5>
                <div class="d-flex flex-column gap-2">
                    <a href="<?= url('products/create.php') ?>" class="btn btn-primary text-start py-2 d-flex justify-content-between align-items-center">
                        <span><i class="bi bi-plus-circle me-2"></i> List an Item for Sale</span>
                        <i class="bi bi-arrow-right"></i>
                    </a>
                    <a href="<?= url('student/my_orders.php') ?>" class="btn btn-light border text-start py-2 d-flex justify-content-between align-items-center">
                        <span><i class="bi bi-bag me-2 text-info"></i> View My Orders & Purchases</span>
                        <span class="badge bg-info rounded-pill"><?= $purchasesCount ?></span>
                    </a>
                    <a href="<?= url('student/my_sales.php') ?>" class="btn btn-light border text-start py-2 d-flex justify-content-between align-items-center">
                        <span><i class="bi bi-currency-rupee me-2 text-success"></i> Sales Tracker</span>
                        <span class="badge bg-success rounded-pill"><?= count($recentSales) ?></span>
                    </a>
                    <a href="<?= url('student/my_listings.php') ?>" class="btn btn-light border text-start py-2 d-flex justify-content-between align-items-center">
                        <span><i class="bi bi-tag me-2 text-primary"></i> Manage Listings</span>
                        <span class="badge bg-primary rounded-pill"><?= $activeListingsCount ?></span>
                    </a>
                    <a href="<?= url('student/verification.php') ?>" class="btn btn-light border text-start py-2 d-flex justify-content-between align-items-center">
                        <span><i class="bi bi-person-badge me-2 text-warning"></i> Verify Account / ID Status</span>
                        <span class="badge bg-secondary"><?= ucfirst($currentUser['verification_status']) ?></span>
                    </a>
                </div>
            </div>
        </div>

        <!-- Recent Activity -->
        <div class="col-lg-7">
            <div class="card card-uniswap border-0 shadow-sm p-4 h-100">
                <h5 class="fw-bold text-dark mb-3">Recent Activity</h5>
                <?php if (!empty($recentActivity)): ?>
                    <ul class="list-group list-group-flush small">
                        <?php foreach ($recentActivity as $act): ?>
                            <li class="list-group-item px-0 py-2 d-flex justify-content-between align-items-center">
                                <span class="text-dark"><i class="bi bi-activity text-primary me-2"></i><?= e($act['action']) ?></span>
                                <span class="text-muted flex-shrink-0 ms-2"><?= time_ago($act['created_at']) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php else: ?>
                    <div class="text-center py-4 text-muted small">No recent activity logged yet.</div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Recent Listings Table -->
    <div class="card card-uniswap border-0 shadow-sm p-4 mb-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="fw-bold text-dark mb-0">My Recent Listings</h5>
            <a href="<?= url('student/my_listings.php') ?>" class="small text-primary text-decoration-none fw-semibold">View All &raquo;</a>
        </div>

        <?php if (!empty($recentListings)): ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light small">
                        <tr>
                            <th>Item</th>
                            <th>Category</th>
                            <th>Asking Price</th>
                            <th>Status</th>
                            <th>Views</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentListings as $l): ?>
                            <tr>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <img src="<?= asset($l['image_path'] ?: 'assets/img/demo/cycle_1.jpg') ?>" class="rounded-2 border" width="40" height="40" style="object-fit:cover;" alt="<?= e($l['title']) ?>" loading="lazy">
                                        <div class="fw-semibold text-dark text-truncate" style="max-width:240px;"><?= e($l['title']) ?></div>
                                    </div>
                                </td>
                                <td class="small"><?= e($l['category_name']) ?></td>
                                <td class="fw-bold text-primary"><?= format_price($l['price']) ?></td>
                                <td>
                                    <span class="badge <?= $l['status'] === 'available' ? 'bg-success' : ($l['status'] === 'reserved' ? 'bg-warning text-dark' : 'bg-secondary') ?> text-capitalize">
                                        <?= e($l['status']) ?>
                                    </span>
                                </td>
                                <td class="small text-muted"><?= (int)$l['views'] ?></td>
                                <td class="text-end">
                                    <a href="<?= url('products/view.php?id=' . $l['id']) ?>" class="btn btn-sm btn-light border py-1 px-2" title="View"><i class="bi bi-eye"></i></a>
                                    <a href="<?= url('products/edit.php?id=' . $l['id']) ?>" class="btn btn-sm btn-light border py-1 px-2" title="Edit"><i class="bi bi-pencil"></i></a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="text-center py-4 text-muted small">
                You haven't listed any items for sale yet. <a href="<?= url('products/create.php') ?>">Post your first listing!</a>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const ctx = document.getElementById('salesAnalyticsChart');
    if (ctx && window.Chart) {
        new Chart(ctx, {
            type: 'bar',
            data: {
                labels: <?= json_encode($earningsLabels) ?>,
                datasets: [{
                    label: 'Earnings (₹)',
                    data: <?= json_encode($earningsValues) ?>,
                    backgroundColor: 'rgba(79, 70, 229, 0.85)',
                    borderRadius: 6
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: { callback: function(val) { return '₹' + val; } }
                    }
                }
            }
        });
    }

    const catCtx = document.getElementById('listingsByCatChart');
    if (catCtx && window.Chart) {
        new Chart(catCtx, {
            type: 'doughnut',
            data: {
                labels: <?= json_encode($myCatLabels) ?>,
                datasets: [{
                    data: <?= json_encode($myCatCounts) ?>,
                    backgroundColor: ['#4f46e5', '#0d9488', '#f59e0b', '#10b981', '#0284c7', '#8b5cf6', '#ec4899', '#f97316'],
                    borderWidth: 2,
                    borderColor: '#ffffff'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom', labels: { boxWidth: 12, font: { size: 11 } } }
                }
            }
        });
    }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
