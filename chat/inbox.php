<?php
/**
 * UniSwap - Student Chat Inbox
 * Aggregated conversations with unread counts, context filtering, and last activity timestamps
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

require_login();
$currentUser = current_user();
$db = get_db();

$tab = $_GET['tab'] ?? 'all';

// Query conversations
$sql = "
    SELECT c.id, c.product_id, c.created_at,
           p.title AS product_title, p.price, p.status AS product_status,
           (SELECT image_path FROM product_images WHERE product_id = p.id ORDER BY is_primary DESC, id ASC LIMIT 1) AS product_image,
           other.id AS other_id, other.full_name AS other_name, other.avatar AS other_avatar,
           other.course AS other_course, other.verification_status AS other_verification,
           (SELECT body FROM messages WHERE conversation_id = c.id ORDER BY id DESC LIMIT 1) AS last_message_body,
           (SELECT created_at FROM messages WHERE conversation_id = c.id ORDER BY id DESC LIMIT 1) AS last_message_time,
           (SELECT COUNT(*) FROM messages WHERE conversation_id = c.id AND sender_id != ? AND is_read = 0) AS unread_count,
           CASE WHEN c.buyer_id = ? THEN 'buying' ELSE 'selling' END AS role_context
    FROM conversations c
    JOIN products p ON c.product_id = p.id
    JOIN users other ON (CASE WHEN c.buyer_id = ? THEN c.seller_id ELSE c.buyer_id END) = other.id
    WHERE c.buyer_id = ? OR c.seller_id = ?
";

if ($tab === 'buying') {
    $sql .= " AND c.buyer_id = " . (int)$currentUser['id'];
} elseif ($tab === 'selling') {
    $sql .= " AND c.seller_id = " . (int)$currentUser['id'];
}

$sql .= " ORDER BY COALESCE(last_message_time, c.created_at) DESC";

$stmt = $db->prepare($sql);
$stmt->execute([
    $currentUser['id'],
    $currentUser['id'],
    $currentUser['id'],
    $currentUser['id'],
    $currentUser['id']
]);
$conversations = $stmt->fetchAll();

$pageTitle = 'Chat Inbox';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container py-4">
    <div class="row justify-content-center">
        <div class="col-lg-9">
            <!-- Header Strip -->
            <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
                <div>
                    <h3 class="fw-bold text-dark mb-1">Messages & Chat</h3>
                    <p class="text-secondary small mb-0">Direct campus communication with buyers and sellers</p>
                </div>
                <div class="btn-group btn-group-sm shadow-sm" role="group">
                    <a href="<?= url('chat/inbox.php?tab=all') ?>" class="btn <?= $tab === 'all' ? 'btn-primary' : 'btn-light border' ?>">All Chats</a>
                    <a href="<?= url('chat/inbox.php?tab=buying') ?>" class="btn <?= $tab === 'buying' ? 'btn-primary' : 'btn-light border' ?>">Buying</a>
                    <a href="<?= url('chat/inbox.php?tab=selling') ?>" class="btn <?= $tab === 'selling' ? 'btn-primary' : 'btn-light border' ?>">Selling</a>
                </div>
            </div>

            <!-- Conversations List -->
            <div class="card card-uniswap border-0 shadow-sm overflow-hidden">
                <?php if (!empty($conversations)): ?>
                    <div class="list-group list-group-flush">
                        <?php foreach ($conversations as $conv): ?>
                            <a href="<?= url('chat/conversation.php?id=' . $conv['id']) ?>" class="list-group-item list-group-item-action p-3 d-flex align-items-center gap-3 transition-all <?= (int)$conv['unread_count'] > 0 ? 'bg-light' : '' ?>">
                                <!-- Avatar -->
                                <div class="position-relative">
                                    <img src="<?= $conv['other_avatar'] ? asset($conv['other_avatar']) : asset('assets/img/avatars/user1.png') ?>" alt="<?= e($conv['other_name']) ?>" class="rounded-circle" width="52" height="52" style="object-fit:cover;">
                                    <?php if ($conv['other_verification'] === 'verified'): ?>
                                        <i class="bi bi-patch-check-fill text-primary position-absolute bottom-0 end-0 bg-white rounded-circle" style="font-size:0.9rem;" title="Verified Student"></i>
                                    <?php endif; ?>
                                </div>

                                <!-- Body Details -->
                                <div class="flex-grow-1 overflow-hidden">
                                    <div class="d-flex justify-content-between align-items-baseline mb-1">
                                        <div class="d-flex align-items-center gap-2">
                                            <h6 class="fw-bold text-dark mb-0"><?= e($conv['other_name']) ?></h6>
                                            <span class="badge <?= $conv['role_context'] === 'buying' ? 'bg-info-subtle text-info border' : 'bg-primary-subtle text-primary border' ?>" style="font-size:0.65rem;">
                                                <?= strtoupper($conv['role_context']) ?>
                                            </span>
                                        </div>
                                        <small class="text-muted" style="font-size:0.75rem;">
                                            <?= $conv['last_message_time'] ? time_ago($conv['last_message_time']) : time_ago($conv['created_at']) ?>
                                        </small>
                                    </div>

                                    <div class="small fw-semibold text-primary mb-1 text-truncate">
                                        <i class="bi bi-tag me-1"></i> <?= e($conv['product_title']) ?> • <?= format_price($conv['price']) ?>
                                    </div>

                                    <p class="mb-0 small text-truncate <?= (int)$conv['unread_count'] > 0 ? 'fw-bold text-dark' : 'text-muted' ?>">
                                        <?= e($conv['last_message_body'] ?? 'No messages yet. Start the conversation!') ?>
                                    </p>
                                </div>

                                <!-- Product Thumbnail & Unread Badge -->
                                <div class="text-end d-flex flex-column align-items-end gap-1 flex-shrink-0">
                                    <img src="<?= asset($conv['product_image'] ?: 'assets/img/demo/cycle_1.jpg') ?>" class="rounded-2 border" width="48" height="48" style="object-fit:cover;" alt="Product">
                                    <?php if ((int)$conv['unread_count'] > 0): ?>
                                        <span class="badge rounded-pill bg-danger" style="font-size:0.7rem;">
                                            <?= $conv['unread_count'] ?> new
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="text-center py-5 px-3">
                        <div class="brand-icon-box mx-auto mb-3" style="width:60px; height:60px; font-size:1.8rem; background:#f1f5f9; color:#94a3b8;">
                            <i class="bi bi-chat-left-dots"></i>
                        </div>
                        <h5 class="fw-bold text-dark">No chat conversations yet</h5>
                        <p class="text-secondary small mx-auto mb-3" style="max-width: 400px;">
                            When you message a seller on a product listing or a buyer contacts you about your items, your conversations will show up here.
                        </p>
                        <a href="<?= url('products/browse.php') ?>" class="btn btn-outline-primary btn-sm">
                            Browse Marketplace
                        </a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
