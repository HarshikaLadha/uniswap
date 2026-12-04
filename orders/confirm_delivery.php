<?php
/**
 * UniSwap - Delivery Confirmation & Escrow Release
 * Buyer confirms physical handover, releases escrow, updates product_history, and submits review
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/order_service.php';

require_login();
$currentUser = current_user();
$db = get_db();

$orderId = (int)($_GET['order_id'] ?? $_POST['order_id'] ?? 0);
if (!$orderId) {
    header("Location: " . BASE_URL . "/student/my_orders.php");
    exit;
}

$stmt = $db->prepare("
    SELECT o.*,
           p.title AS product_title, p.category_id,
           seller.id AS seller_id, seller.full_name AS seller_name, seller.avatar AS seller_avatar,
           buyer.id AS buyer_id, buyer.full_name AS buyer_name
    FROM orders o
    JOIN products p ON o.product_id = p.id
    JOIN users seller ON o.seller_id = seller.id
    JOIN users buyer ON o.buyer_id = buyer.id
    WHERE o.id = ? AND (o.buyer_id = ? OR o.seller_id = ? OR ? = 'admin')
    LIMIT 1
");
$stmt->execute([$orderId, $currentUser['id'], $currentUser['id'], $currentUser['role']]);
$order = $stmt->fetch();

if (!$order) {
    http_response_code(404);
    die('Order record not found or access denied.');
}

$isBuyer = ((int)$order['buyer_id'] === (int)$currentUser['id']);
$isSeller = ((int)$order['seller_id'] === (int)$currentUser['id']);

$error = '';
$success = '';

// Check if review already exists
$revStmt = $db->prepare("SELECT * FROM reviews WHERE order_id = ? AND reviewer_id = ? LIMIT 1");
$revStmt->execute([$orderId, $currentUser['id']]);
$existingReview = $revStmt->fetch();

// Handle Confirmation Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    require_csrf();

    $action = $_POST['action'];

    if ($action === 'confirm_delivery') {
        $target = ($isBuyer || is_admin()) ? 'completed' : 'seller_confirmed';
        $res = transition_order_status($db, $orderId, $target, (int)$currentUser['id'], $currentUser['role']);
        if ($res['success']) {
            $stmt->execute([$orderId, $currentUser['id'], $currentUser['id'], $currentUser['role']]);
            $order = $stmt->fetch();
            $success = ($target === 'completed')
                ? 'Delivery confirmed successfully! The transaction has been recorded in the permanent campus history.'
                : 'Handover confirmed! Waiting for buyer confirmation to complete the order.';
        } else {
            $error = $res['message'];
        }
    } elseif ($action === 'cancel_order') {
        $res = transition_order_status($db, $orderId, 'cancelled', (int)$currentUser['id'], $currentUser['role']);
        if ($res['success']) {
            $stmt->execute([$orderId, $currentUser['id'], $currentUser['id'], $currentUser['role']]);
            $order = $stmt->fetch();
            $success = 'Order cancelled and listing reservation released.';
        } else {
            $error = $res['message'];
        }
    } elseif ($action === 'raise_dispute') {
        $disputeReason = trim($_POST['dispute_reason'] ?? '');
        $res = transition_order_status($db, $orderId, 'disputed', (int)$currentUser['id'], $currentUser['role'], $disputeReason);
        if ($res['success']) {
            $stmt->execute([$orderId, $currentUser['id'], $currentUser['id'], $currentUser['role']]);
            $order = $stmt->fetch();
            $success = 'Dispute raised. Campus administrators have been notified to review this order.';
        } else {
            $error = $res['message'];
        }
    } elseif ($action === 'submit_review') {
        $rating = (int)($_POST['rating'] ?? 5);
        $comment = trim($_POST['comment'] ?? '');

        if ($order['order_status'] !== 'completed') {
            $error = 'Reviews are only unlocked after order completion.';
        } elseif (!$isBuyer && !$isSeller) {
            $error = 'Only the buyer or seller of this order can submit a review.';
        } elseif ($rating < 1 || $rating > 5) {
            $error = 'Please select a valid rating between 1 and 5 stars.';
        } elseif (mb_strlen($comment, 'UTF-8') > 500) {
            $error = 'Review comment cannot exceed 500 characters.';
        } elseif ($existingReview) {
            $error = 'You have already reviewed this transaction.';
        } else {
            $revieweeId = $isBuyer ? $order['seller_id'] : $order['buyer_id'];
            $insRev = $db->prepare("
                INSERT INTO reviews (order_id, reviewer_id, reviewee_id, rating, comment, created_at)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $insRev->execute([$orderId, $currentUser['id'], $revieweeId, $rating, $comment, date('Y-m-d H:i:s')]);

            create_notification(
                (int)$revieweeId,
                'review',
                "{$currentUser['full_name']} left you a {$rating}-star review for '{$order['product_title']}'.",
                "student/profile.php?id={$revieweeId}",
                $db
            );

            log_activity($currentUser['id'], "Submitted review for order #{$orderId}", $db);

            $revStmt->execute([$orderId, $currentUser['id']]);
            $existingReview = $revStmt->fetch();
            $success = 'Thank you! Your rating and feedback have been posted.';
        }
    }
}

$pageTitle = 'Confirm Handover: ' . $order['order_number'];
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-lg-7 col-md-9">
            <div class="card card-uniswap border-0 shadow-lg p-4 p-md-5 mb-4">
                <div class="d-flex align-items-center gap-3 mb-4">
                    <div class="brand-icon-box" style="width:48px; height:48px; font-size:1.4rem;">
                        <i class="bi bi-box2-check-fill"></i>
                    </div>
                    <div>
                        <h3 class="fw-bold text-dark mb-0">Delivery Confirmation</h3>
                        <p class="text-secondary small mb-0">Order #<?= e($order['order_number']) ?></p>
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
                        <i class="bi bi-exclamation-triangle-fill fs-5"></i>
                        <div><?= e($error) ?></div>
                    </div>
                <?php endif; ?>

                <!-- Order Status Banner -->
                <div class="p-3 rounded-3 mb-4 border d-flex justify-content-between align-items-center bg-light">
                    <div>
                        <div class="small text-muted">Order Status:</div>
                        <div class="fw-bold text-capitalize text-dark fs-5">
                            <?php if ($order['order_status'] === 'completed'): ?>
                                <span class="text-success"><i class="bi bi-check2-all"></i> Handover Completed</span>
                            <?php elseif ($order['order_status'] === 'cancelled'): ?>
                                <span class="text-secondary"><i class="bi bi-x-circle"></i> Cancelled</span>
                            <?php elseif ($order['order_status'] === 'disputed'): ?>
                                <span class="text-danger"><i class="bi bi-exclamation-triangle-fill"></i> Disputed (Admin Review)</span>
                            <?php elseif ($order['order_status'] === 'seller_confirmed'): ?>
                                <span class="text-primary"><i class="bi bi-person-check-fill"></i> Seller Confirmed (Awaiting Buyer Receipt)</span>
                            <?php else: ?>
                                <span class="text-warning-emphasis"><i class="bi bi-hourglass-split"></i> Placed (Awaiting Handover)</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="text-end">
                        <div class="small text-muted">Amount:</div>
                        <div class="fw-bold text-primary fs-5"><?= format_price($order['amount']) ?></div>
                    </div>
                </div>

                <!-- Confirmation Action (If active: placed or seller_confirmed) -->
                <?php if (in_array($order['order_status'], ['placed', 'seller_confirmed'], true)): ?>
                    <?php if ($isBuyer || is_admin()): ?>
                        <div class="p-4 rounded-3 border mb-4 text-center" style="background:#f0fdfa; border-color:#99f6e4 !important;">
                            <i class="bi bi-shield-check text-teal" style="font-size:3rem; color:var(--accent-600);"></i>
                            <h5 class="fw-bold text-dark mt-2 mb-2">Have you inspected and received the item?</h5>
                            <p class="small text-secondary mb-4 mx-auto" style="max-width:480px;">
                                Clicking the button below <?= $order['payment_method'] === 'razorpay' ? 'releases escrow funds to ' . e($order['seller_name']) . ' and ' : '' ?>completes the order and records permanent ownership history.
                            </p>

                            <form method="POST" action="<?= url('orders/confirm_delivery.php') ?>" data-confirm="Confirm that you have received and verified the item in person?">
                                <?= csrf_field() ?>
                                <input type="hidden" name="order_id" value="<?= $order['id'] ?>">
                                <input type="hidden" name="action" value="confirm_delivery">
                                <button type="submit" class="btn btn-success px-4 py-2 fs-6 fw-semibold shadow-sm">
                                    <i class="bi bi-check-circle-fill me-1"></i> I Received & Inspected the Item
                                </button>
                            </form>
                        </div>
                    <?php elseif ($isSeller && $order['order_status'] === 'placed'): ?>
                        <div class="p-4 rounded-3 border mb-4 text-center bg-light">
                            <h5 class="fw-bold text-dark mb-2">Confirm Seller Handover</h5>
                            <p class="small text-secondary mb-3">Confirm once you have handed over the item / verified payment from <?= e($order['buyer_name']) ?>.</p>
                            <form method="POST" action="<?= url('orders/confirm_delivery.php') ?>">
                                <?= csrf_field() ?>
                                <input type="hidden" name="order_id" value="<?= $order['id'] ?>">
                                <input type="hidden" name="action" value="confirm_delivery">
                                <button type="submit" class="btn btn-primary px-4 py-2 fw-semibold">Confirm Handover</button>
                            </form>
                        </div>
                    <?php endif; ?>

                    <?php if ($isBuyer || $isSeller): ?>
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
                            <form method="POST" action="<?= url('orders/confirm_delivery.php') ?>" data-confirm="Cancel this order and release the product back to the marketplace?">
                                <?= csrf_field() ?>
                                <input type="hidden" name="order_id" value="<?= $order['id'] ?>">
                                <input type="hidden" name="action" value="cancel_order">
                                <button type="submit" class="btn btn-outline-danger btn-sm">
                                    <i class="bi bi-x-circle me-1"></i> Cancel Order
                                </button>
                            </form>

                            <form method="POST" action="<?= url('orders/confirm_delivery.php') ?>" class="d-flex gap-2" data-confirm="Flag this order as disputed for admin intervention?">
                                <?= csrf_field() ?>
                                <input type="hidden" name="order_id" value="<?= $order['id'] ?>">
                                <input type="hidden" name="action" value="raise_dispute">
                                <input type="text" name="dispute_reason" class="form-control form-control-sm" placeholder="Dispute reason (optional)" maxlength="200">
                                <button type="submit" class="btn btn-outline-warning btn-sm text-dark text-nowrap">
                                    <i class="bi bi-exclamation-triangle me-1"></i> Raise a Dispute
                                </button>
                            </form>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>

                <!-- Review & Rating Section (Unlocked on completed order for participants only) -->
                <?php if ($order['order_status'] === 'completed' && ($isBuyer || $isSeller)): ?>
                    <div class="border-top pt-4">
                        <h5 class="fw-bold text-dark mb-2">
                            <?= $isBuyer ? 'Rate Your Experience with ' . e($order['seller_name']) : 'Rate Buyer ' . e($order['buyer_name']) ?>
                        </h5>

                        <?php if ($existingReview): ?>
                            <div class="p-3 bg-light rounded-3 border mt-3">
                                <div class="d-flex align-items-center gap-2 mb-1">
                                    <span class="fw-semibold text-dark">Your Rating:</span>
                                    <div class="star-rating">
                                        <?php for ($s = 1; $s <= 5; $s++): ?>
                                            <i class="bi bi-star-fill <?= $s <= $existingReview['rating'] ? 'text-warning' : 'text-muted' ?>"></i>
                                        <?php endfor; ?>
                                    </div>
                                    <span class="small text-muted">(<?= date('M j, Y', strtotime($existingReview['created_at'])) ?>)</span>
                                </div>
                                <?php if (!empty($existingReview['comment'])): ?>
                                    <p class="small text-secondary mb-0 fst-italic">"<?= e($existingReview['comment']) ?>"</p>
                                <?php endif; ?>
                            </div>
                        <?php else: ?>
                            <p class="small text-secondary mb-3">Help the JECRC University community stay safe by sharing feedback.</p>
                            <form method="POST" action="<?= url('orders/confirm_delivery.php') ?>">
                                <?= csrf_field() ?>
                                <input type="hidden" name="order_id" value="<?= $order['id'] ?>">
                                <input type="hidden" name="action" value="submit_review">

                                <div class="mb-3">
                                    <label class="form-label small fw-semibold">Rating (1 to 5 Stars) *</label>
                                    <select name="rating" class="form-select form-select-sm" style="max-width:200px;" required>
                                        <option value="5" selected>★★★★★ 5 Stars (Excellent)</option>
                                        <option value="4">★★★★☆ 4 Stars (Good)</option>
                                        <option value="3">★★★☆☆ 3 Stars (Average)</option>
                                        <option value="2">★★☆☆☆ 2 Stars (Below Average)</option>
                                        <option value="1">★☆☆☆☆ 1 Star (Poor)</option>
                                    </select>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label small fw-semibold">Feedback Comment (Optional, max 500 chars)</label>
                                    <textarea name="comment" rows="3" maxlength="500" class="form-control form-control-sm" placeholder="Promptness, item condition, polite communication..."></textarea>
                                </div>

                                <button type="submit" class="btn btn-primary btn-sm px-4 py-2">
                                    <i class="bi bi-star-fill me-1"></i> Submit Review
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <div class="mt-4 pt-3 border-top d-flex justify-content-between align-items-center">
                    <a href="<?= url('orders/invoice.php?order_id=' . $order['id']) ?>" target="_blank" class="btn btn-outline-secondary btn-sm">
                        <i class="bi bi-printer me-1"></i> View Printable Invoice
                    </a>
                    <a href="<?= url('student/my_orders.php') ?>" class="btn btn-light border btn-sm">
                        Back to My Purchases
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
