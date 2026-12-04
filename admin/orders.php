<?php
/**
 * UniSwap - Admin Orders, Escrow Oversight & CSV Export
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/order_service.php';

require_admin();
$currentUser = current_user();
$db = get_db();

// Handle CSV Export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $stmt = $db->query("
        SELECT o.order_number, p.title AS product_title,
               b.full_name AS buyer_name, b.email AS buyer_email,
               s.full_name AS seller_name, s.email AS seller_email,
               o.amount, o.payment_method, o.payment_status, o.order_status,
               o.meetup_location, o.meetup_time, o.utr_number,
               o.created_at, o.completed_at
        FROM orders o
        JOIN products p ON o.product_id = p.id
        JOIN users b ON o.buyer_id = b.id
        JOIN users s ON o.seller_id = s.id
        ORDER BY o.id DESC
    ");
    $orders = $stmt->fetchAll();

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=uniswap_orders_' . date('Ymd_His') . '.csv');

    $output = fopen('php://output', 'w');
    fputcsv($output, [
        'Order Number', 'Product', 'Buyer Name', 'Buyer Email',
        'Seller Name', 'Seller Email', 'Amount (INR)', 'Payment Method',
        'Payment Status', 'Order Status', 'Meetup Location', 'Meetup Time',
        'UTR Number', 'Created At', 'Completed At'
    ]);

    foreach ($orders as $o) {
        fputcsv($output, [
            csv_safe_cell($o['order_number']),
            csv_safe_cell($o['product_title']),
            csv_safe_cell($o['buyer_name']),
            csv_safe_cell($o['buyer_email']),
            csv_safe_cell($o['seller_name']),
            csv_safe_cell($o['seller_email']),
            $o['amount'],
            csv_safe_cell($o['payment_method']),
            csv_safe_cell($o['payment_status']),
            csv_safe_cell($o['order_status']),
            csv_safe_cell($o['meetup_location']),
            csv_safe_cell($o['meetup_time']),
            csv_safe_cell($o['utr_number'] ?: 'N/A'),
            $o['created_at'],
            $o['completed_at'] ?: 'N/A'
        ]);
    }
    fclose($output);
    log_activity($currentUser['id'], "Admin exported orders CSV", $db);
    exit;
}

// Handle Admin Order State Overrides (Dispute resolution / Escrow release / Refund)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $orderId = (int)($_POST['order_id'] ?? 0);
    $action = $_POST['action'] ?? '';

    if ($orderId > 0) {
        $chk = $db->prepare("SELECT * FROM orders WHERE id = ?");
        $chk->execute([$orderId]);
        $order = $chk->fetch();

        if ($order) {
            if ($action === 'force_complete') {
                $res = transition_order_status($db, $orderId, 'completed', (int)$currentUser['id'], 'admin');
                if ($res['success']) {
                    $_SESSION['flash_success'] = "Order #{$order['order_number']} marked as completed.";
                } else {
                    $_SESSION['flash_warning'] = $res['message'];
                }
            } elseif ($action === 'force_cancel_refund') {
                $res = transition_order_status($db, $orderId, 'cancelled', (int)$currentUser['id'], 'admin');
                if ($res['success']) {
                    $_SESSION['flash_success'] = "Order #{$order['order_number']} cancelled and payment marked refunded.";
                } else {
                    $_SESSION['flash_warning'] = $res['message'];
                }
            } elseif ($action === 'mark_refunded') {
                $db->prepare("UPDATE orders SET payment_status = 'refunded' WHERE id = ?")->execute([$orderId]);
                $db->prepare("UPDATE payments SET status = 'REFUNDED' WHERE order_id = ?")->execute([$orderId]);
                add_notification((int)$order['buyer_id'], 'order', "Payment for Order #{$order['order_number']} has been marked refunded by Admin.", "student/my_orders.php", $db);
                log_activity($currentUser['id'], "Admin marked Order #{$order['order_number']} as refunded", $db);
                $_SESSION['flash_success'] = "Order #{$order['order_number']} payment marked as refunded.";
            }
            header("Location: " . BASE_URL . "/admin/orders.php");
            exit;
        }
    }
}

// KPI Summary
$totalOrders     = (int)$db->query("SELECT COUNT(*) FROM orders")->fetchColumn();
$completedVolume = (float)$db->query("SELECT COALESCE(SUM(amount), 0) FROM orders WHERE order_status = 'completed'")->fetchColumn();
$heldEscrow      = (float)$db->query("SELECT COALESCE(SUM(amount), 0) FROM orders WHERE payment_status = 'held'")->fetchColumn();
$disputedCount   = (int)$db->query("SELECT COUNT(*) FROM orders WHERE order_status = 'disputed'")->fetchColumn();

// Filters & Query
$search = trim($_GET['search'] ?? '');
$orderStatus = trim($_GET['order_status'] ?? 'all');
$paymentStatus = trim($_GET['payment_status'] ?? 'all');

$where = ["1=1"];
$params = [];

if (!empty($search)) {
    $where[] = "(o.order_number LIKE ? OR p.title LIKE ? OR b.full_name LIKE ? OR s.full_name LIKE ? OR o.utr_number LIKE ?)";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
}

if ($orderStatus !== 'all') {
    $where[] = "o.order_status = ?";
    $params[] = $orderStatus;
}

if ($paymentStatus !== 'all') {
    $where[] = "o.payment_status = ?";
    $params[] = $paymentStatus;
}

$whereClause = implode(" AND ", $where);
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;
$offset = ($page - 1) * $perPage;

$cntStmt = $db->prepare("
    SELECT COUNT(*)
    FROM orders o
    JOIN products p ON o.product_id = p.id
    JOIN users b ON o.buyer_id = b.id
    JOIN users s ON o.seller_id = s.id
    WHERE {$whereClause}
");
$cntStmt->execute($params);
$totalRows = (int)$cntStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $perPage));

$query = "
    SELECT o.*, p.title AS product_title,
           b.full_name AS buyer_name, b.email AS buyer_email,
           s.full_name AS seller_name, s.email AS seller_email,
           pay.gateway_order_id, pay.gateway_payment_id, pay.status AS gateway_status
    FROM orders o
    JOIN products p ON o.product_id = p.id
    JOIN users b ON o.buyer_id = b.id
    JOIN users s ON o.seller_id = s.id
    LEFT JOIN payments pay ON pay.id = (SELECT MAX(id) FROM payments WHERE order_id = o.id)
    WHERE {$whereClause}
    ORDER BY o.id DESC
    LIMIT {$perPage} OFFSET {$offset}
";
$stmt = $db->prepare($query);
$stmt->execute($params);
$orders = $stmt->fetchAll();

$pageTitle = 'Orders & Escrow Oversight - Admin';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container-xl py-4">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <div class="d-flex align-items-center gap-2">
                <a href="<?= url('admin/dashboard.php') ?>" class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-arrow-left"></i> Console
                </a>
                <h3 class="fw-bold text-dark mb-0">Orders & Escrow Oversight</h3>
            </div>
            <p class="text-secondary small mb-0">Manage campus transactions, audit Razorpay escrow holds, and inspect UPI UTR verifications</p>
        </div>

        <div class="d-flex gap-2">
            <a href="<?= url('admin/orders.php?export=csv') ?>" class="btn btn-success btn-sm">
                <i class="bi bi-file-earmark-spreadsheet me-1"></i> Export Orders CSV
            </a>
        </div>
    </div>

    <?php if ($flashSuccess = flash_success()): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i> <?= e($flashSuccess) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- KPI Summary Row -->
    <div class="row g-3 mb-4">
        <div class="col-md-3 col-6">
            <div class="card card-uniswap border-0 shadow-sm p-3">
                <div class="small text-muted fw-semibold">Total Orders</div>
                <div class="fs-4 fw-bold text-dark"><?= $totalOrders ?></div>
                <div class="small text-muted mt-1">All time campus transactions</div>
            </div>
        </div>
        <div class="col-md-3 col-6">
            <div class="card card-uniswap border-0 shadow-sm p-3">
                <div class="small text-muted fw-semibold">Completed Volume</div>
                <div class="fs-4 fw-bold text-success"><?= format_price($completedVolume) ?></div>
                <div class="small text-success mt-1"><i class="bi bi-check-all"></i> Settled Handover</div>
            </div>
        </div>
        <div class="col-md-3 col-6">
            <div class="card card-uniswap border-0 shadow-sm p-3">
                <div class="small text-muted fw-semibold">In Escrow (Held)</div>
                <div class="fs-4 fw-bold text-primary"><?= format_price($heldEscrow) ?></div>
                <div class="small text-primary mt-1"><i class="bi bi-shield-lock"></i> Protected by Platform</div>
            </div>
        </div>
        <div class="col-md-3 col-6">
            <div class="card card-uniswap border-0 shadow-sm p-3">
                <div class="small text-muted fw-semibold">Disputed Orders</div>
                <div class="fs-4 fw-bold <?= $disputedCount > 0 ? 'text-danger' : 'text-secondary' ?>"><?= $disputedCount ?></div>
                <div class="small text-muted mt-1">Requires admin review</div>
            </div>
        </div>
    </div>

    <!-- Filters Strip -->
    <div class="card card-uniswap border-0 shadow-sm p-3 mb-4">
        <form method="GET" action="<?= url('admin/orders.php') ?>" class="row g-2 align-items-center">
            <div class="col-md-4">
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
                    <input type="text" name="search" class="form-control" placeholder="Order #, student name, UTR..." value="<?= e($search) ?>">
                </div>
            </div>
            <div class="col-md-3 col-6">
                <select name="order_status" class="form-select form-select-sm">
                    <option value="all" <?= $orderStatus === 'all' ? 'selected' : '' ?>>All Order Statuses</option>
                    <option value="placed" <?= $orderStatus === 'placed' ? 'selected' : '' ?>>Placed</option>
                    <option value="seller_confirmed" <?= $orderStatus === 'seller_confirmed' ? 'selected' : '' ?>>Seller Confirmed</option>
                    <option value="completed" <?= $orderStatus === 'completed' ? 'selected' : '' ?>>Completed</option>
                    <option value="disputed" <?= $orderStatus === 'disputed' ? 'selected' : '' ?>>Disputed</option>
                    <option value="cancelled" <?= $orderStatus === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
                </select>
            </div>
            <div class="col-md-3 col-6">
                <select name="payment_status" class="form-select form-select-sm">
                    <option value="all" <?= $paymentStatus === 'all' ? 'selected' : '' ?>>All Payment Statuses</option>
                    <option value="pending" <?= $paymentStatus === 'pending' ? 'selected' : '' ?>>Pending</option>
                    <option value="paid" <?= $paymentStatus === 'paid' ? 'selected' : '' ?>>Paid</option>
                    <option value="held" <?= $paymentStatus === 'held' ? 'selected' : '' ?>>Held in Escrow</option>
                    <option value="refunded" <?= $paymentStatus === 'refunded' ? 'selected' : '' ?>>Refunded</option>
                    <option value="failed" <?= $paymentStatus === 'failed' ? 'selected' : '' ?>>Failed</option>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm w-100">Filter</button>
                <a href="<?= url('admin/orders.php') ?>" class="btn btn-outline-secondary btn-sm">Reset</a>
            </div>
        </form>
    </div>

    <!-- Orders Table -->
    <div class="card card-uniswap border-0 shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Order #</th>
                        <th>Product & Amount</th>
                        <th>Buyer</th>
                        <th>Seller</th>
                        <th>Payment</th>
                        <th>Order Status</th>
                        <th>Meetup & UTR</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($orders)): ?>
                        <tr>
                            <td colspan="8" class="text-center py-5 text-muted">
                                <i class="bi bi-receipt fs-1 d-block mb-2 text-secondary"></i>
                                No orders matching the criteria.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($orders as $o): ?>
                            <tr>
                                <td>
                                    <a href="<?= url('orders/invoice.php?order_number=' . urlencode($o['order_number'])) ?>" target="_blank" class="fw-bold text-decoration-none text-primary">
                                        <?= e($o['order_number']) ?>
                                    </a>
                                    <small class="text-muted d-block"><?= date('M d, H:i', strtotime($o['created_at'])) ?></small>
                                </td>
                                <td>
                                    <div class="fw-semibold text-dark text-truncate" style="max-width: 170px;" title="<?= e($o['product_title']) ?>">
                                        <?= e($o['product_title']) ?>
                                    </div>
                                    <span class="fw-bold text-primary"><?= format_price($o['amount']) ?></span>
                                </td>
                                <td>
                                    <div class="fw-semibold text-dark"><?= e($o['buyer_name']) ?></div>
                                    <small class="text-muted"><?= e($o['buyer_email']) ?></small>
                                </td>
                                <td>
                                    <div class="fw-semibold text-dark"><?= e($o['seller_name']) ?></div>
                                    <small class="text-muted"><?= e($o['seller_email']) ?></small>
                                </td>
                                <td>
                                    <div class="small fw-semibold text-capitalize mb-1">
                                        <?php if ($o['payment_method'] === 'razorpay'): ?>
                                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle">Razorpay Escrow</span>
                                        <?php elseif ($o['payment_method'] === 'upi_qr'): ?>
                                            <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle">UPI QR Direct</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle">Cash on Meetup</span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($o['payment_status'] === 'held'): ?>
                                        <span class="badge bg-warning text-dark"><i class="bi bi-lock-fill"></i> Held in Escrow</span>
                                    <?php elseif ($o['payment_status'] === 'paid'): ?>
                                        <span class="badge bg-success"><i class="bi bi-check-circle"></i> Paid / Released</span>
                                    <?php elseif ($o['payment_status'] === 'refunded'): ?>
                                        <span class="badge bg-danger"><i class="bi bi-arrow-counterclockwise"></i> Refunded</span>
                                    <?php else: ?>
                                        <span class="badge bg-light text-muted border"><?= ucfirst($o['payment_status']) ?></span>
                                    <?php endif; ?>
                                    <?php if (!empty($o['gateway_payment_id']) || !empty($o['gateway_status'])): ?>
                                        <div class="text-muted mt-1" style="font-size:0.7rem;">
                                            <?= e($o['gateway_status'] ?: '') ?>
                                            <?= !empty($o['gateway_payment_id']) ? ' • <code>' . e($o['gateway_payment_id']) . '</code>' : '' ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($o['order_status'] === 'completed'): ?>
                                        <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1">
                                            <i class="bi bi-check-all me-1"></i> Completed
                                        </span>
                                    <?php elseif ($o['order_status'] === 'disputed'): ?>
                                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1">
                                            <i class="bi bi-exclamation-triangle-fill me-1"></i> Disputed
                                        </span>
                                    <?php elseif ($o['order_status'] === 'cancelled'): ?>
                                        <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle px-2 py-1">
                                            Cancelled
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-2 py-1">
                                            <?= ucfirst(str_replace('_', ' ', $o['order_status'])) ?>
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <small class="d-block text-secondary text-truncate" style="max-width: 140px;" title="<?= e($o['meetup_location']) ?>">
                                        <i class="bi bi-geo-alt"></i> <?= e($o['meetup_location']) ?>
                                    </small>
                                    <?php if (!empty($o['utr_number'])): ?>
                                        <span class="badge bg-light text-dark border font-monospace">UTR: <?= e($o['utr_number']) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <div class="dropdown">
                                        <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown">
                                            Manage
                                        </button>
                                        <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                                            <li>
                                                <a class="dropdown-item" href="<?= url('orders/invoice.php?order_number=' . urlencode($o['order_number'])) ?>" target="_blank">
                                                    <i class="bi bi-receipt me-2 text-primary"></i> View Printable Invoice
                                                </a>
                                            </li>
                                            <?php if ($o['order_status'] !== 'completed'): ?>
                                                <li><hr class="dropdown-divider"></li>
                                                <li>
                                                    <form method="POST" action="<?= url('admin/orders.php') ?>" data-confirm="Override: Mark order completed and release escrow/sale?">
                                                        <?= csrf_field() ?>
                                                        <input type="hidden" name="order_id" value="<?= (int)$o['id'] ?>">
                                                        <input type="hidden" name="action" value="force_complete">
                                                        <button type="submit" class="dropdown-item text-success">
                                                            <i class="bi bi-check2-circle me-2"></i> Force Complete Order
                                                        </button>
                                                    </form>
                                                </li>
                                            <?php endif; ?>
                                            <?php if ($o['payment_status'] !== 'refunded'): ?>
                                                <li>
                                                    <form method="POST" action="<?= url('admin/orders.php') ?>" data-confirm="Mark payment as refunded?">
                                                        <?= csrf_field() ?>
                                                        <input type="hidden" name="order_id" value="<?= (int)$o['id'] ?>">
                                                        <input type="hidden" name="action" value="mark_refunded">
                                                        <button type="submit" class="dropdown-item text-warning">
                                                            <i class="bi bi-arrow-counterclockwise me-2"></i> Mark Refunded
                                                        </button>
                                                    </form>
                                                </li>
                                            <?php endif; ?>
                                            <?php if (!in_array($o['order_status'], ['cancelled', 'completed'])): ?>
                                                <li>
                                                    <form method="POST" action="<?= url('admin/orders.php') ?>" data-confirm="Override: Cancel order and refund escrow payment?">
                                                        <?= csrf_field() ?>
                                                        <input type="hidden" name="order_id" value="<?= (int)$o['id'] ?>">
                                                        <input type="hidden" name="action" value="force_cancel_refund">
                                                        <button type="submit" class="dropdown-item text-danger">
                                                            <i class="bi bi-x-circle me-2"></i> Cancel & Refund Escrow
                                                        </button>
                                                    </form>
                                                </li>
                                            <?php endif; ?>
                                        </ul>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?= render_pagination($page, $totalPages, $_GET) ?>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
