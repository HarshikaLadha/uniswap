<?php
/**
 * UniSwap - Order Placed & Payment Success Screen
 * Shows order summary, handover meetup spot, escrow guidance, and invoice link
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

require_login();
$currentUser = current_user();
$db = get_db();

$orderId = (int)($_GET['order_id'] ?? 0);
if (!$orderId) {
    header("Location: " . BASE_URL . "/student/my_orders.php");
    exit;
}

$stmt = $db->prepare("
    SELECT o.*,
           p.title AS product_title, p.category_id,
           (SELECT image_path FROM product_images WHERE product_id = p.id ORDER BY is_primary DESC, id ASC LIMIT 1) AS product_image,
           c.name AS category_name,
           seller.full_name AS seller_name, seller.phone AS seller_phone, seller.email AS seller_email,
           seller.avatar AS seller_avatar, seller.verification_status AS seller_verification
    FROM orders o
    JOIN products p ON o.product_id = p.id
    JOIN categories c ON p.category_id = c.id
    JOIN users seller ON o.seller_id = seller.id
    WHERE o.id = ? AND (o.buyer_id = ? OR o.seller_id = ?)
    LIMIT 1
");
$stmt->execute([$orderId, $currentUser['id'], $currentUser['id']]);
$order = $stmt->fetch();

if (!$order) {
    http_response_code(404);
    die('Order record not found or access denied.');
}

$isBuyer = ((int)$order['buyer_id'] === (int)$currentUser['id']);
$pageTitle = 'Order Placed: ' . $order['order_number'];
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-lg-7 col-md-9">
            <div class="card card-uniswap border-0 shadow-lg p-4 p-md-5 text-center mb-4">
                <!-- Checkmark Animation -->
                <div class="text-success mb-3">
                    <i class="bi bi-check-circle-fill" style="font-size: 4.5rem;"></i>
                </div>

                <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-1 rounded-pill small fw-bold mx-auto mb-2">
                    CAMPUS ORDER CONFIRMED
                </span>

                <h2 class="fw-bold text-dark mb-1">
                    <?= $order['payment_method'] === 'razorpay' ? 'Payment Held in Escrow' : 'Item Successfully Reserved!' ?>
                </h2>
                <p class="text-secondary small mb-4">
                    Order Reference: <strong class="text-dark"><?= e($order['order_number']) ?></strong>
                </p>

                <!-- Order Details Card -->
                <div class="p-3 bg-light rounded-3 text-start mb-4 border">
                    <div class="d-flex align-items-center gap-3 mb-3 border-bottom pb-3">
                        <img src="<?= asset($order['product_image'] ?: 'assets/img/demo/cycle_1.jpg') ?>" class="rounded-3 border" width="60" height="60" style="object-fit:cover;" alt="Item photo">
                        <div>
                            <h6 class="fw-bold text-dark mb-1"><?= e($order['product_title']) ?></h6>
                            <div class="small text-muted"><?= e($order['category_name']) ?> • <strong class="text-primary"><?= format_price($order['amount']) ?></strong></div>
                        </div>
                    </div>

                    <div class="row g-2 small">
                        <div class="col-sm-5 text-muted">Payment Method:</div>
                        <div class="col-sm-7 fw-semibold text-capitalize">
                            <?php if ($order['payment_method'] === 'razorpay'): ?>
                                <span class="badge bg-primary">Razorpay Escrow (Held)</span>
                            <?php elseif ($order['payment_method'] === 'upi_qr'): ?>
                                <span class="badge bg-teal" style="background:#0d9488; color:#fff;">Seller Direct UPI (UTR: <?= e($order['utr_number'] ?? 'Submitted') ?>)</span>
                            <?php else: ?>
                                <span class="badge bg-success">Cash on Campus Meetup</span>
                            <?php endif; ?>
                        </div>

                        <div class="col-sm-5 text-muted">Campus Handover Spot:</div>
                        <div class="col-sm-7 fw-semibold text-dark"><i class="bi bi-geo-alt text-danger"></i> <?= e($order['meetup_location']) ?></div>

                        <div class="col-sm-5 text-muted">Agreed Time:</div>
                        <div class="col-sm-7 fw-semibold text-dark"><i class="bi bi-clock text-primary"></i> <?= e($order['meetup_time']) ?></div>

                        <div class="col-sm-5 text-muted"><?= $isBuyer ? 'Seller:' : 'Buyer:' ?></div>
                        <div class="col-sm-7 fw-semibold text-dark">
                            <?= e($order['seller_name']) ?>
                            <?php if ($order['seller_verification'] === 'verified'): ?>
                                <i class="bi bi-patch-check-fill text-primary" title="Verified Student"></i>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Escrow Guidance Note -->
                <div class="alert alert-info border-0 text-start small mb-4" style="background:#e0f2fe;">
                    <div class="d-flex gap-2">
                        <i class="bi bi-shield-check fs-4 text-primary"></i>
                        <div>
                            <strong>What happens next?</strong>
                            <div class="mt-1 text-secondary">
                                <?php if ($order['payment_method'] === 'razorpay'): ?>
                                    Meet the seller at <strong><?= e($order['meetup_location']) ?></strong>. Inspect the item thoroughly. Once satisfied, click <strong>"Confirm Delivery"</strong> below to release the escrow funds to the seller and unlock the review form!
                                <?php elseif ($order['payment_method'] === 'upi_qr'): ?>
                                    Meet at <strong><?= e($order['meetup_location']) ?></strong>. The seller will verify your UTR transfer and confirm the physical handover in their dashboard.
                                <?php else: ?>
                                    Meet at <strong><?= e($order['meetup_location']) ?></strong> with exact cash of <?= format_price($order['amount']) ?>. Both parties will confirm handover upon exchange.
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Action Buttons -->
                <div class="d-flex flex-wrap justify-content-center gap-2">
                    <?php if ($isBuyer && $order['order_status'] !== 'completed'): ?>
                        <a href="<?= url('orders/confirm_delivery.php?order_id=' . $order['id']) ?>" class="btn btn-success px-4 py-2 fw-semibold">
                            <i class="bi bi-check-circle me-1"></i> I Received the Item (Confirm Delivery)
                        </a>
                    <?php endif; ?>

                    <a href="<?= url('orders/invoice.php?order_id=' . $order['id']) ?>" target="_blank" class="btn btn-outline-primary px-3 py-2">
                        <i class="bi bi-receipt me-1"></i> Printable Invoice
                    </a>

                    <a href="<?= url('chat/conversation.php?product_id=' . $order['product_id']) ?>" class="btn btn-outline-secondary px-3 py-2">
                        <i class="bi bi-chat-dots me-1"></i> Message <?= $isBuyer ? 'Seller' : 'Buyer' ?>
                    </a>

                    <a href="<?= url('student/my_orders.php') ?>" class="btn btn-light border px-3 py-2">
                        My Purchases
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
