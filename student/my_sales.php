<?php
/**
 * UniSwap - My Sales & Handover Tracker
 * Sellers track incoming orders, inspect buyer UTR numbers, and confirm handovers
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
$userId = (int)$currentUser['id'];

// Handle Seller Order Actions via State Machine
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    require_csrf();
    $orderId = (int)($_POST['order_id'] ?? 0);
    $action  = $_POST['action'];

    if ($orderId > 0 && in_array($action, ['seller_confirm', 'cancel_order', 'raise_dispute'], true)) {
        $target = match($action) {
            'seller_confirm' => 'seller_confirmed',
            'cancel_order'   => 'cancelled',
            'raise_dispute'  => 'disputed',
        };
        $note = trim($_POST['dispute_reason'] ?? '');
        $res = transition_order_status($db, $orderId, $target, $userId, $currentUser['role'], $note);

        if ($res['success']) {
            $_SESSION['flash_success'] = match($target) {
                'seller_confirmed' => 'Handover & payment receipt confirmed! Waiting for buyer confirmation to complete.',
                'cancelled'        => 'Order cancelled and listing released back to marketplace.',
                'disputed'         => 'Dispute raised and flagged for campus administrators.',
            };
        } else {
            $_SESSION['flash_warning'] = $res['message'];
        }
        header("Location: " . BASE_URL . "/student/my_sales.php");
        exit;
    }
}

$stmt = $db->prepare("
    SELECT o.*,
           p.title AS product_title, p.category_id,
           (SELECT image_path FROM product_images WHERE product_id = p.id ORDER BY is_primary DESC, id ASC LIMIT 1) AS product_image,
           buyer.id AS buyer_id, buyer.full_name AS buyer_name, buyer.avatar AS buyer_avatar,
           buyer.phone AS buyer_phone, buyer.course AS buyer_course, buyer.verification_status AS buyer_verification,
           EXISTS (SELECT 1 FROM reviews WHERE order_id = o.id AND reviewer_id = ?) AS has_reviewed
    FROM orders o
    JOIN products p ON o.product_id = p.id
    JOIN users buyer ON o.buyer_id = buyer.id
    WHERE o.seller_id = ?
    ORDER BY o.id DESC
");
$stmt->execute([$userId, $userId]);
$sales = $stmt->fetchAll();

$pageTitle = 'Sales Tracker';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h3 class="fw-bold text-dark mb-1">My Sales & Handover Tracker</h3>
            <p class="text-secondary small mb-0">Incoming orders, buyer verification, and campus handover status</p>
        </div>
        <a href="<?= url('student/my_listings.php') ?>" class="btn btn-outline-primary btn-sm">
            <i class="bi bi-tag me-1"></i> My Active Listings
        </a>
    </div>

    <div class="card card-uniswap border-0 shadow-sm p-4">
        <?php if (!empty($sales)): ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light small">
                        <tr>
                            <th>Order Ref & Date</th>
                            <th>Item Sold</th>
                            <th>Buyer Details</th>
                            <th>Earnings</th>
                            <th>Payment Channel</th>
                            <th>Handover Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($sales as $s): ?>
                            <tr>
                                <td>
                                    <div class="fw-bold text-dark small"><?= e($s['order_number']) ?></div>
                                    <div class="text-muted" style="font-size:0.75rem;"><?= date('M j, Y', strtotime($s['created_at'])) ?></div>
                                </td>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <img src="<?= asset($s['product_image'] ?: 'assets/img/demo/cycle_1.jpg') ?>" class="rounded-2 border" width="44" height="44" style="object-fit:cover;" alt="<?= e($s['product_title']) ?>" loading="lazy">
                                        <div>
                                            <a href="<?= url('products/view.php?id=' . $s['product_id']) ?>" class="fw-semibold text-dark text-decoration-none small d-block text-truncate" style="max-width:200px;">
                                                <?= e($s['product_title']) ?>
                                            </a>
                                            <span class="text-muted" style="font-size:0.75rem;"><i class="bi bi-geo-alt"></i> <?= e($s['meetup_location']) ?></span>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <div class="small fw-semibold text-dark"><?= e($s['buyer_name']) ?></div>
                                    <div class="text-muted" style="font-size:0.75rem;"><?= e($s['buyer_course']) ?> • <?= e($s['buyer_phone']) ?></div>
                                </td>
                                <td class="fw-bold text-primary fs-6"><?= format_price($s['amount']) ?></td>
                                <td>
                                    <span class="badge <?= $s['payment_method'] === 'razorpay' ? 'bg-primary' : ($s['payment_method'] === 'upi_qr' ? 'bg-teal' : 'bg-success') ?>" style="<?= $s['payment_method'] === 'upi_qr' ? 'background:#0d9488;' : '' ?>">
                                        <?= e(format_payment_method($s['payment_method'])) ?>
                                    </span>
                                    <?php if ($s['utr_number']): ?>
                                        <div class="small text-muted mt-1" style="font-size:0.7rem;">UTR: <code><?= e($s['utr_number']) ?></code></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php
                                    $statusBadge = match($s['order_status']) {
                                        'completed'        => 'bg-success',
                                        'seller_confirmed' => 'bg-primary',
                                        'cancelled'        => 'bg-secondary',
                                        'disputed'         => 'bg-danger',
                                        default            => 'bg-warning text-dark'
                                    };
                                    ?>
                                    <span class="badge <?= $statusBadge ?> text-capitalize">
                                        <?= e(str_replace('_', ' ', $s['order_status'])) ?>
                                    </span>
                                </td>
                                <td class="text-end">
                                    <div class="d-inline-flex flex-wrap justify-content-end gap-1">
                                        <?php if ($s['order_status'] === 'placed'): ?>
                                            <form method="POST" action="<?= url('student/my_sales.php') ?>" class="d-inline" data-confirm="Confirm handover and payment receipt?">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="order_id" value="<?= $s['id'] ?>">
                                                <input type="hidden" name="action" value="seller_confirm">
                                                <button type="submit" class="btn btn-success btn-sm py-1 px-2" title="Confirm Payment & Handover">
                                                    <i class="bi bi-check2"></i> Confirm Handover
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                        <?php if (in_array($s['order_status'], ['placed', 'seller_confirmed'], true)): ?>
                                            <form method="POST" action="<?= url('student/my_sales.php') ?>" class="d-inline" data-confirm="Cancel this order and relist the item?">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="order_id" value="<?= $s['id'] ?>">
                                                <input type="hidden" name="action" value="cancel_order">
                                                <button type="submit" class="btn btn-outline-danger btn-sm py-1 px-2" title="Cancel Order">
                                                    <i class="bi bi-x-circle"></i>
                                                </button>
                                            </form>
                                            <button type="button" class="btn btn-outline-warning btn-sm py-1 px-2 text-dark" title="Raise a Dispute" onclick="openSellerDisputeModal(<?= (int)$s['id'] ?>, '<?= e($s['order_number']) ?>')">
                                                <i class="bi bi-exclamation-triangle"></i>
                                            </button>
                                        <?php elseif ($s['order_status'] === 'completed'): ?>
                                            <a href="<?= url('orders/confirm_delivery.php?order_id=' . $s['id']) ?>" class="btn btn-light border btn-sm py-1 px-2" title="Review Buyer">
                                                <i class="bi bi-star<?= $s['has_reviewed'] ? '-fill text-warning' : '' ?>"></i>
                                            </a>
                                            <a href="<?= url('orders/invoice.php?order_id=' . $s['id']) ?>" target="_blank" class="btn btn-light border btn-sm py-1 px-2" title="Printable Invoice">
                                                <i class="bi bi-receipt"></i>
                                            </a>
                                        <?php endif; ?>
                                        <a href="<?= url('chat/conversation.php?product_id=' . $s['product_id']) ?>" class="btn btn-light border btn-sm py-1 px-2" title="Chat with Buyer">
                                            <i class="bi bi-chat-dots"></i>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="text-center py-5">
                <i class="bi bi-currency-rupee text-muted" style="font-size: 3.5rem;"></i>
                <h5 class="fw-bold text-dark mt-3">No sales recorded yet</h5>
                <p class="text-secondary small mb-3">When students place orders on your listings, handover tracking will appear here.</p>
                <a href="<?= url('products/create.php') ?>" class="btn btn-primary btn-sm">Post a New Listing</a>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Dispute Modal -->
<div class="modal fade" id="sellerDisputeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="<?= url('student/my_sales.php') ?>" class="modal-content border-0 shadow-lg" style="border-radius:16px;">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="raise_dispute">
            <input type="hidden" name="order_id" id="sellerDisputeOrderId">
            <div class="modal-header border-bottom-0 pt-4 px-4">
                <h5 class="modal-title fw-bold">Raise a Dispute (<span id="sellerDisputeOrderNum"></span>)</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body px-4">
                <p class="small text-secondary">Flagging this order alerts campus administrators to mediate and review payment/handover.</p>
                <textarea name="dispute_reason" class="form-control" rows="3" maxlength="250" placeholder="Describe the issue (e.g. invalid UTR, buyer no-show)..." required></textarea>
            </div>
            <div class="modal-footer border-top-0 pb-4 px-4">
                <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Close</button>
                <button type="submit" class="btn btn-warning btn-sm fw-semibold">Submit Dispute</button>
            </div>
        </form>
    </div>
</div>
<script>
function openSellerDisputeModal(id, orderNum) {
    document.getElementById('sellerDisputeOrderId').value = id;
    document.getElementById('sellerDisputeOrderNum').textContent = orderNum;
    new bootstrap.Modal(document.getElementById('sellerDisputeModal')).show();
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
