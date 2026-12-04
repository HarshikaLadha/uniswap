<?php
/**
 * UniSwap - Admin Management Console Dashboard
 * Executive KPIs, Chart.js analytics for category distributions and order trends, and moderation queues
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

require_admin();
$currentUser = current_user();
$db = get_db();

// Aggregate KPIs
$totalUsers       = (int)$db->query("SELECT COUNT(*) FROM users WHERE role = 'student'")->fetchColumn();
$verifiedStudents = (int)$db->query("SELECT COUNT(*) FROM users WHERE role = 'student' AND verification_status = 'verified'")->fetchColumn();
$pendingVerifs    = (int)$db->query("SELECT COUNT(*) FROM student_verifications WHERE status = 'pending'")->fetchColumn();
$totalListings    = (int)$db->query("SELECT COUNT(*) FROM products WHERE status != 'removed'")->fetchColumn();
$activeListings   = (int)$db->query("SELECT COUNT(*) FROM products WHERE status = 'available'")->fetchColumn();
$pendingProofs    = (int)$db->query("SELECT COUNT(*) FROM purchase_proofs WHERE verified_by_admin = 0")->fetchColumn();
$totalOrders      = (int)$db->query("SELECT COUNT(*) FROM orders")->fetchColumn();
$completedOrders  = (int)$db->query("SELECT COUNT(*) FROM orders WHERE order_status = 'completed'")->fetchColumn();
$disputedOrders   = (int)$db->query("SELECT COUNT(*) FROM orders WHERE order_status = 'disputed'")->fetchColumn();
$totalTransacted  = (float)$db->query("SELECT COALESCE(SUM(amount), 0) FROM orders WHERE order_status = 'completed'")->fetchColumn();
$openReports      = (int)$db->query("SELECT COUNT(*) FROM reports WHERE status = 'open'")->fetchColumn();

// Category Distribution for Chart
$catStmt = $db->query("
    SELECT c.name, COUNT(p.id) AS count
    FROM categories c
    LEFT JOIN products p ON c.id = p.category_id AND p.status != 'removed'
    GROUP BY c.id
    ORDER BY count DESC
");
$catStats = $catStmt->fetchAll();

$catLabels = array_column($catStats, 'name');
$catCounts = array_map('intval', array_column($catStats, 'count'));

// Last 6 Months Labels & Maps (Orders per Month + New Users per Month)
$monthBuckets = [];
$ordersPerMonthMap = [];
$usersPerMonthMap  = [];
for ($i = 5; $i >= 0; $i--) {
    $ym = date('Y-m', strtotime("-{$i} months"));
    $monthBuckets[$ym] = date('M Y', strtotime("-{$i} months"));
    $ordersPerMonthMap[$ym] = 0;
    $usersPerMonthMap[$ym]  = 0;
}

$sixMonthsStart = date('Y-m-01 00:00:00', strtotime('-5 months'));

$ordMonthStmt = $db->prepare("
    SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym, COUNT(*) AS cnt
    FROM orders
    WHERE created_at >= ?
    GROUP BY ym
");
$ordMonthStmt->execute([$sixMonthsStart]);
foreach ($ordMonthStmt->fetchAll() as $r) {
    if (isset($ordersPerMonthMap[$r['ym']])) {
        $ordersPerMonthMap[$r['ym']] = (int)$r['cnt'];
    }
}

$usrMonthStmt = $db->prepare("
    SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym, COUNT(*) AS cnt
    FROM users
    WHERE role = 'student' AND created_at >= ?
    GROUP BY ym
");
$usrMonthStmt->execute([$sixMonthsStart]);
foreach ($usrMonthStmt->fetchAll() as $r) {
    if (isset($usersPerMonthMap[$r['ym']])) {
        $usersPerMonthMap[$r['ym']] = (int)$r['cnt'];
    }
}

$monthLabels      = array_values($monthBuckets);
$ordersMonthData  = array_values($ordersPerMonthMap);
$usersMonthData   = array_values($usersPerMonthMap);

// Payment Methods Split
$paySplitRows = $db->query("SELECT payment_method, COUNT(*) AS cnt FROM orders GROUP BY payment_method")->fetchAll();
$payLabels = [];
$payCounts = [];
foreach ($paySplitRows as $pr) {
    $payLabels[] = ucwords(str_replace('_', ' ', $pr['payment_method']));
    $payCounts[] = (int)$pr['cnt'];
}

$pageTitle = 'Admin Console';
$extraScripts = ['https://cdn.jsdelivr.net/npm/chart.js'];
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container-xl py-4">
    <!-- Admin Header Strip -->
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <div class="d-flex align-items-center gap-2">
                <h3 class="fw-bold text-dark mb-0">Admin Management Console</h3>
                <span class="badge bg-danger">Restricted Access</span>
            </div>
            <p class="text-secondary small mb-0">University platform administration, student verification, and transaction auditing</p>
        </div>

        <div class="d-flex gap-2">
            <a href="<?= url('admin/verifications.php') ?>" class="btn btn-warning btn-sm position-relative">
                <i class="bi bi-person-badge me-1"></i> ID Review Queue
                <?php if ($pendingVerifs > 0): ?>
                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger"><?= $pendingVerifs ?></span>
                <?php endif; ?>
            </a>
            <a href="<?= url('admin/reports.php') ?>" class="btn btn-danger btn-sm position-relative">
                <i class="bi bi-flag me-1"></i> Reports
                <?php if ($openReports > 0): ?>
                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-warning text-dark"><?= $openReports ?></span>
                <?php endif; ?>
            </a>
        </div>
    </div>

    <!-- Alert Banner for Pending Action Items -->
    <?php if ($pendingVerifs > 0 || $openReports > 0 || $pendingProofs > 0 || $disputedOrders > 0): ?>
        <div class="alert alert-warning border-0 shadow-sm mb-4 d-flex align-items-center justify-content-between flex-wrap gap-2" style="background:#fffbeb; border-left: 4px solid #f59e0b !important;">
            <div class="d-flex align-items-center gap-2">
                <i class="bi bi-exclamation-triangle-fill fs-5 text-warning"></i>
                <span class="small fw-semibold text-dark">
                    Pending administrative tasks: <strong><?= $pendingVerifs ?></strong> student ID verifications, <strong><?= $pendingProofs ?></strong> purchase proofs, <strong><?= $openReports ?></strong> open reports, and <strong><?= $disputedOrders ?></strong> disputed orders.
                </span>
            </div>
            <a href="<?= url('admin/verifications.php') ?>" class="btn btn-warning btn-sm py-1 px-3">
                Process Queue
            </a>
        </div>
    <?php endif; ?>

    <!-- KPI Metric Cards Grid -->
    <div class="row g-3 mb-4">
        <div class="col-lg-3 col-sm-6">
            <div class="card card-uniswap border-0 shadow-sm p-3">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <div class="small text-muted fw-semibold">Total Students</div>
                        <div class="fs-3 fw-extrabold text-dark"><?= $totalUsers ?></div>
                        <div class="small text-success mt-1"><i class="bi bi-patch-check-fill"></i> <?= $verifiedStudents ?> Verified</div>
                    </div>
                    <div class="brand-icon-box" style="width:48px; height:48px; font-size:1.4rem; background:#e0e7ff; color:var(--primary-700);">
                        <i class="bi bi-people-fill"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-3 col-sm-6">
            <div class="card card-uniswap border-0 shadow-sm p-3">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <div class="small text-muted fw-semibold">Campus Listings</div>
                        <div class="fs-3 fw-extrabold text-dark"><?= $totalListings ?></div>
                        <div class="small text-primary mt-1"><?= $activeListings ?> Active for Sale</div>
                    </div>
                    <div class="brand-icon-box" style="width:48px; height:48px; font-size:1.4rem; background:#ccfbf1; color:var(--accent-700);">
                        <i class="bi bi-tags-fill"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-3 col-sm-6">
            <div class="card card-uniswap border-0 shadow-sm p-3">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <div class="small text-muted fw-semibold">Campus Orders</div>
                        <div class="fs-3 fw-extrabold text-dark"><?= $totalOrders ?></div>
                        <div class="small text-success mt-1"><?= $completedOrders ?> Completed Handover</div>
                    </div>
                    <div class="brand-icon-box" style="width:48px; height:48px; font-size:1.4rem; background:#ecfdf5; color:#047857;">
                        <i class="bi bi-box-seam-fill"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-3 col-sm-6">
            <div class="card card-uniswap border-0 shadow-sm p-3">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <div class="small text-muted fw-semibold">Transacted Volume</div>
                        <div class="fs-3 fw-extrabold text-primary"><?= format_price($totalTransacted) ?></div>
                        <div class="small text-muted mt-1">Direct Student-to-Student</div>
                    </div>
                    <div class="brand-icon-box" style="width:48px; height:48px; font-size:1.4rem; background:#fef3c7; color:#b45309;">
                        <i class="bi bi-currency-rupee"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Charts Row (4 Chart.js Graphs) -->
    <div class="row g-4 mb-4">
        <!-- New Users per Month -->
        <div class="col-lg-6">
            <div class="card card-uniswap border-0 shadow-sm p-4 h-100">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="fw-bold text-dark mb-0">New Users per Month</h5>
                    <span class="badge bg-light text-muted border">Last 6 Months</span>
                </div>
                <div style="height: 260px;">
                    <canvas id="newUsersChart"></canvas>
                </div>
            </div>
        </div>

        <!-- Category Distribution -->
        <div class="col-lg-6">
            <div class="card card-uniswap border-0 shadow-sm p-4 h-100">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="fw-bold text-dark mb-0">Listings per Category</h5>
                    <span class="badge bg-light text-muted border">Live Distribution</span>
                </div>
                <div style="height: 260px;">
                    <canvas id="categoryDistChart"></canvas>
                </div>
            </div>
        </div>

        <!-- Monthly Order Trend -->
        <div class="col-lg-6">
            <div class="card card-uniswap border-0 shadow-sm p-4 h-100">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="fw-bold text-dark mb-0">Orders per Month</h5>
                    <span class="badge bg-light text-muted border">Last 6 Months</span>
                </div>
                <div style="height: 260px;">
                    <canvas id="orderTrendChart"></canvas>
                </div>
            </div>
        </div>

        <!-- Payment Methods Split -->
        <div class="col-lg-6">
            <div class="card card-uniswap border-0 shadow-sm p-4 h-100">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="fw-bold text-dark mb-0">Payment Methods Split</h5>
                    <span class="badge bg-light text-muted border">All Orders</span>
                </div>
                <div style="height: 260px;">
                    <canvas id="paymentSplitChart"></canvas>
                </div>
            </div>
        </div>
    </div>

    <!-- Management Modules Grid -->
    <div class="row g-3">
        <div class="col-md-3 col-6">
            <a href="<?= url('admin/users.php') ?>" class="text-decoration-none">
                <div class="card card-uniswap border-0 shadow-sm p-3 text-center h-100 hover-lift">
                    <i class="bi bi-people fs-2 text-primary mb-2"></i>
                    <h6 class="fw-bold text-dark mb-1">User Management</h6>
                    <div class="small text-muted">Search, block, export CSV</div>
                </div>
            </a>
        </div>

        <div class="col-md-3 col-6">
            <a href="<?= url('admin/verifications.php') ?>" class="text-decoration-none">
                <div class="card card-uniswap border-0 shadow-sm p-3 text-center h-100 hover-lift">
                    <i class="bi bi-person-badge fs-2 text-warning mb-2"></i>
                    <h6 class="fw-bold text-dark mb-1">ID Verifications</h6>
                    <div class="small text-muted"><?= $pendingVerifs ?> pending review</div>
                </div>
            </a>
        </div>

        <div class="col-md-3 col-6">
            <a href="<?= url('admin/products.php') ?>" class="text-decoration-none">
                <div class="card card-uniswap border-0 shadow-sm p-3 text-center h-100 hover-lift">
                    <i class="bi bi-tags fs-2 text-teal mb-2" style="color:var(--accent-600);"></i>
                    <h6 class="fw-bold text-dark mb-1">Product Moderation</h6>
                    <div class="small text-muted">Inspect proofs, history & remove</div>
                </div>
            </a>
        </div>

        <div class="col-md-3 col-6">
            <a href="<?= url('admin/categories.php') ?>" class="text-decoration-none">
                <div class="card card-uniswap border-0 shadow-sm p-3 text-center h-100 hover-lift">
                    <i class="bi bi-grid-3x3-gap fs-2 text-info mb-2"></i>
                    <h6 class="fw-bold text-dark mb-1">Categories & Rates</h6>
                    <div class="small text-muted">Manage depreciation %</div>
                </div>
            </a>
        </div>

        <div class="col-md-3 col-6">
            <a href="<?= url('admin/orders.php') ?>" class="text-decoration-none">
                <div class="card card-uniswap border-0 shadow-sm p-3 text-center h-100 hover-lift">
                    <i class="bi bi-receipt-cutoff fs-2 text-success mb-2"></i>
                    <h6 class="fw-bold text-dark mb-1">Orders & Escrow</h6>
                    <div class="small text-muted"><?= $disputedOrders ?> disputed • CSV export</div>
                </div>
            </a>
        </div>

        <div class="col-md-3 col-6">
            <a href="<?= url('admin/reports.php') ?>" class="text-decoration-none">
                <div class="card card-uniswap border-0 shadow-sm p-3 text-center h-100 hover-lift">
                    <i class="bi bi-flag fs-2 text-danger mb-2"></i>
                    <h6 class="fw-bold text-dark mb-1">Dispute Reports</h6>
                    <div class="small text-muted"><?= $openReports ?> open reports</div>
                </div>
            </a>
        </div>

        <div class="col-md-3 col-6">
            <a href="<?= url('admin/price_reference.php') ?>" class="text-decoration-none">
                <div class="card card-uniswap border-0 shadow-sm p-3 text-center h-100 hover-lift">
                    <i class="bi bi-calculator fs-2 text-primary mb-2"></i>
                    <h6 class="fw-bold text-dark mb-1">Price Parameters</h6>
                    <div class="small text-muted">Depreciation formula rules</div>
                </div>
            </a>
        </div>

        <div class="col-md-3 col-6">
            <a href="<?= url('admin/activity_log.php') ?>" class="text-decoration-none">
                <div class="card card-uniswap border-0 shadow-sm p-3 text-center h-100 hover-lift">
                    <i class="bi bi-journal-text fs-2 text-secondary mb-2"></i>
                    <h6 class="fw-bold text-dark mb-1">Activity Log</h6>
                    <div class="small text-muted">Audit trail & admin actions</div>
                </div>
            </a>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    // 1. New Users per Month
    const usersCtx = document.getElementById('newUsersChart');
    if (usersCtx && window.Chart) {
        new Chart(usersCtx, {
            type: 'bar',
            data: {
                labels: <?= json_encode($monthLabels) ?>,
                datasets: [{
                    label: 'New Students',
                    data: <?= json_encode($usersMonthData) ?>,
                    backgroundColor: 'rgba(79, 70, 229, 0.85)',
                    borderRadius: 6
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
            }
        });
    }

    // 2. Category Distribution Doughnut Chart
    const catCtx = document.getElementById('categoryDistChart');
    if (catCtx && window.Chart) {
        new Chart(catCtx, {
            type: 'doughnut',
            data: {
                labels: <?= json_encode($catLabels) ?>,
                datasets: [{
                    data: <?= json_encode($catCounts) ?>,
                    backgroundColor: [
                        '#4f46e5', '#0d9488', '#f59e0b', '#10b981', '#0284c7',
                        '#8b5cf6', '#ec4899', '#f97316', '#64748b', '#14b8a6'
                    ],
                    borderWidth: 2,
                    borderColor: '#ffffff'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'right', labels: { boxWidth: 12, font: { size: 11 } } }
                }
            }
        });
    }

    // 3. Monthly Orders Line Trend
    const orderCtx = document.getElementById('orderTrendChart');
    if (orderCtx && window.Chart) {
        new Chart(orderCtx, {
            type: 'line',
            data: {
                labels: <?= json_encode($monthLabels) ?>,
                datasets: [{
                    label: 'Campus Orders',
                    data: <?= json_encode($ordersMonthData) ?>,
                    borderColor: '#0d9488',
                    backgroundColor: 'rgba(13, 148, 136, 0.1)',
                    fill: true,
                    tension: 0.35,
                    borderWidth: 3,
                    pointRadius: 4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
            }
        });
    }

    // 4. Payment Methods Split
    const payCtx = document.getElementById('paymentSplitChart');
    if (payCtx && window.Chart) {
        new Chart(payCtx, {
            type: 'pie',
            data: {
                labels: <?= json_encode($payLabels) ?>,
                datasets: [{
                    data: <?= json_encode($payCounts) ?>,
                    backgroundColor: ['#4f46e5', '#0d9488', '#10b981', '#f59e0b'],
                    borderWidth: 2,
                    borderColor: '#ffffff'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'right', labels: { boxWidth: 12, font: { size: 11 } } }
                }
            }
        });
    }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
