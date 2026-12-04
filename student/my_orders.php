<?php
/**
 * UniSwap - My Purchases & Campus Orders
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

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    require_csrf();
    $orderId = (int)($_POST['order_id'] ?? 0);
    $action  = $_POST['action'];

    if ($orderId > 0 && in_array($action, ['cancel_order', 'raise_dispute'], true)) {
        $target = ($action === 'cancel_order') ? 'cancelled' : 'disputed';
        $note   = trim($_POST['dispute_reason'] ?? '');
        $res    = transition_order_status($db, $orderId, $target, $userId, $currentUser['role'], $note);
        if ($res['success']) {
            $_SESSION['flash_success'] = ($target === 'cancelled')
                ? 'Order cancelled and item reservation released.'
                : 'Dispute raised and flagged for campus administration.';
        } else {
            $_SESSION['flash_warning'] = $res['message'];
        }
        header("Location: " . BASE_URL . "/student/my_orders.php");
        exit;
    }
}

$stmt = $db->prepare("
    SELECT o.*,
           p.title AS product_title, p.category_id,
           (SELECT image_path FROM product_images WHERE product_id = p.id ORDER BY is_primary DESC, id ASC LIMIT 1) AS product_image,
           seller.id AS seller_id, seller.full_name AS seller_name, seller.avatar AS seller_avatar,
           c.name AS category_name,
           EXISTS (SELECT 1 FROM reviews WHERE order_id = o.id AND reviewer_id = ?) AS has_reviewed
    FROM orders o
    JOIN products p ON o.product_id = p.id
    JOIN categories c ON p.category_id = c.id
    JOIN users seller ON o.seller_id = seller.id
    WHERE o.buyer_id = ?
    ORDER BY o.id DESC
");
$stmt->execute([$userId, $userId]);
$orders = $stmt->fetchAll();

$pageTitle = 'My Purchases';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h3 class="fw-bold text-dark mb-1">My Campus Purchases</h3>
            <p class="text-secondary small mb-0">Track items you have reserved or purchased from fellow students</p>
        </div>
        <a href="<?= url('products/browse.php') ?>" class="btn btn-outline-primary btn-sm">
            <i class="bi bi-search me-1"></i> Browse Marketplace
        </a>
    </div>

    <div class="card card-uniswap border-0 shadow-sm p-4">
        <?php if (!empty($orders)): ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light small">
                        <tr>
                            <th>Order Ref & Date</th>
                            <th>Item Purchased</th>
                            <th>Seller</th>
                            <th>Amount</th>
                            <th>Payment</th>
                            <th>Order Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($orders as $o): ?>
                            <tr>
                                <td>
                                    <div class="fw-bold text-dark small"><?= e($o['order_number']) ?></div>
                                    <div class="text-muted" style="font-size:0.75rem;"><?= date('M j, Y', strtotime($o['created_at'])) ?></div>
                                </td>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <img src="<?= asset($o['product_image'] ?: 'assets/img/demo/cycle_1.jpg') ?>" class="rounded-2 border" width="44" height="44" style="object-fit:cover;" alt="<?= e($o['product_title']) ?>" loading="lazy">
                                        <div>
                                            <a href="<?= url('products/view.php?id=' . $o['product_id']) ?>" class="fw-semibold text-dark text-decoration-none small d-block text-truncate" style="max-width:200px;">
                                                <?= e($o['product_title']) ?>
                                            </a>
                                            <span class="text-muted" style="font-size:0.75rem;"><i class="bi bi-geo-alt"></i> <?= e($o['meetup_location']) ?></span>
                                        </div>
                                    </div>
                                </td>
                                <td class="small">
                                    <span class="fw-semibold text-dark"><?= e($o['seller_name']) ?></span>
                                </td>
                                <td class="fw-bold text-primary"><?= format_price($o['amount']) ?></td>
                                <td>
                                    <span class="badge <?= $o['payment_status'] === 'paid' ? 'bg-success' : ($o['payment_status'] === 'held' ? 'bg-primary' : 'bg-warning text-dark') ?>" style="font-size:0.7rem;">
                                        <?= e(format_payment_method($o['payment_method'])) ?> (<?= ucfirst(e($o['payment_status'])) ?>)
                                    </span>
                                </td>
                                <td>
                                    <?php
                                    $statusBadge = match($o['order_status']) {
                                        'completed'        => 'bg-success',
                                        'seller_confirmed' => 'bg-primary',
                                        'cancelled'        => 'bg-secondary',
                                        'disputed'         => 'bg-danger',
                                        default            => 'bg-warning text-dark'
                                    };
                                    ?>
                                    <span class="badge <?= $statusBadge ?> text-capitalize">
                                        <?= e(str_replace('_', ' ', $o['order_status'])) ?>
                                    </span>
                                </td>
                                <td class="text-end">
                                    <div class="d-inline-flex flex-wrap justify-content-end gap-1">
                                        <?php if (in_array($o['order_status'], ['placed', 'seller_confirmed'], true)): ?>
                                            <a href="<?= url('orders/confirm_delivery.php?order_id=' . $o['id']) ?>" class="btn btn-success btn-sm py-1 px-2" title="Confirm Receipt">
                                                <i class="bi bi-check-circle"></i> Confirm
                                            </a>
                                            <form method="POST" action="<?= url('student/my_orders.php') ?>" class="d-inline" data-confirm="Cancel this order and release the reservation?">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="order_id" value="<?= $o['id'] ?>">
                                                <input type="hidden" name="action" value="cancel_order">
                                                <button type="submit" class="btn btn-outline-danger btn-sm py-1 px-2" title="Cancel Order">
                                                    <i class="bi bi-x-circle"></i>
                                                </button>
                                            </form>
                                            <button type="button" class="btn btn-outline-warning btn-sm py-1 px-2 text-dark" title="Raise a Dispute" onclick="openBuyerDisputeModal(<?= (int)$o['id'] ?>, '<?= e($o['order_number']) ?>')">
                                                <i class="bi bi-exclamation-triangle"></i>
                                            </button>
                                        <?php elseif ($o['order_status'] === 'completed'): ?>
                                            <a href="<?= url('products/create.php?relist_from=' . $o['product_id']) ?>" class="btn btn-warning btn-sm py-1 px-2 text-dark fw-semibold" title="Relist This Item">
                                                <i class="bi bi-arrow-repeat"></i> Relist
                                            </a>
                                            <a href="<?= url('orders/confirm_delivery.php?order_id=' . $o['id']) ?>" class="btn btn-light border btn-sm py-1 px-2" title="Review Seller">
                                                <i class="bi bi-star<?= $o['has_reviewed'] ? '-fill text-warning' : '' ?>"></i>
                                            </a>
                                            <a href="<?= url('orders/invoice.php?order_id=' . $o['id']) ?>" target="_blank" class="btn btn-light border btn-sm py-1 px-2" title="Printable Invoice">
                                                <i class="bi bi-receipt"></i>
                                            </a>
                                        <?php endif; ?>
                                        <a href="<?= url('chat/conversation.php?product_id=' . $o['product_id']) ?>" class="btn btn-light border btn-sm py-1 px-2" title="Chat">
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
                <i class="bi bi-bag-x text-muted" style="font-size: 3.5rem;"></i>
                <h5 class="fw-bold text-dark mt-3">No purchases recorded yet</h5>
                <p class="text-secondary small mb-3">When you reserve or buy gear from other students, your orders will appear here.</p>
                <a href="<?= url('products/browse.php') ?>" class="btn btn-primary btn-sm">Explore Campus Marketplace</a>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Dispute Modal -->
<div class="modal fade" id="buyerDisputeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="<?= url('student/my_orders.php') ?>" class="modal-content border-0 shadow-lg" style="border-radius:16px;">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="raise_dispute">
            <input type="hidden" name="order_id" id="buyerDisputeOrderId">
            <div class="modal-header border-bottom-0 pt-4 px-4">
                <h5 class="modal-title fw-bold">Raise a Dispute (<span id="buyerDisputeOrderNum"></span>)</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body px-4">
                <p class="small text-secondary">Flagging this order alerts campus administrators to mediate and review payment/handover.</p>
                <textarea name="dispute_reason" class="form-control" rows="3" maxlength="250" placeholder="Describe the issue (e.g. seller did not show up, item mismatch)..." required></textarea>
            </div>
            <div class="modal-footer border-top-0 pb-4 px-4">
                <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Close</button>
                <button type="submit" class="btn btn-warning btn-sm fw-semibold">Submit Dispute</button>
            </div>
        </form>
    </div>
</div>
<script>
function openBuyerDisputeModal(id, orderNum) {
    document.getElementById('buyerDisputeOrderId').value = id;
    document.getElementById('buyerDisputeOrderNum').textContent = orderNum;
    new bootstrap.Modal(document.getElementById('buyerDisputeModal')).show();
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
