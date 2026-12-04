<?php
/**
 * UniSwap - Real-time Buyer-Seller Chat Interface
 * Incremental 3-second polling, quick response chips, product snapshot bar, and auto-scroll
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/functions.php';

require_login();
$currentUser = current_user();
$db = get_db();

$conversationId = (int)($_GET['id'] ?? 0);
$productId      = (int)($_GET['product_id'] ?? 0);

// If product_id supplied, locate or create conversation
if ($productId > 0 && !$conversationId) {
    $pStmt = $db->prepare("SELECT id, seller_id, title FROM products WHERE id = ? LIMIT 1");
    $pStmt->execute([$productId]);
    $prod = $pStmt->fetch();

    if (!$prod) {
        $_SESSION['flash_warning'] = 'Product not found.';
        header("Location: " . BASE_URL . "/products/browse.php");
        exit;
    }

    if ((int)$prod['seller_id'] === (int)$currentUser['id']) {
        $_SESSION['flash_warning'] = 'You cannot initiate a chat on your own listing.';
        header("Location: " . BASE_URL . "/products/view.php?id=" . $productId);
        exit;
    }

    // Check if conversation already exists
    $cStmt = $db->prepare("SELECT id FROM conversations WHERE product_id = ? AND buyer_id = ? LIMIT 1");
    $cStmt->execute([$productId, $currentUser['id']]);
    $existingId = $cStmt->fetchColumn();

    if ($existingId) {
        $conversationId = (int)$existingId;
    } else {
        // Create conversation
        $createStmt = $db->prepare("INSERT INTO conversations (product_id, buyer_id, seller_id, created_at) VALUES (?, ?, ?, ?)");
        $createStmt->execute([$productId, $currentUser['id'], $prod['seller_id'], date('Y-m-d H:i:s')]);
        $conversationId = (int)$db->lastInsertId();
    }
}

if (!$conversationId) {
    header("Location: " . BASE_URL . "/chat/inbox.php");
    exit;
}

// Fetch conversation metadata
$convStmt = $db->prepare("
    SELECT c.*,
           p.id AS product_id, p.title AS product_title, p.price AS product_price, p.status AS product_status,
           p.campus_location,
           (SELECT image_path FROM product_images WHERE product_id = p.id ORDER BY is_primary DESC, id ASC LIMIT 1) AS product_image,
           other.id AS other_id, other.full_name AS other_name, other.avatar AS other_avatar,
           other.course AS other_course, other.year AS other_year, other.verification_status AS other_verification
    FROM conversations c
    JOIN products p ON c.product_id = p.id
    JOIN users other ON (CASE WHEN c.buyer_id = ? THEN c.seller_id ELSE c.buyer_id END) = other.id
    WHERE c.id = ? AND (c.buyer_id = ? OR c.seller_id = ?)
    LIMIT 1
");
$convStmt->execute([$currentUser['id'], $conversationId, $currentUser['id'], $currentUser['id']]);
$conversation = $convStmt->fetch();

if (!$conversation) {
    http_response_code(403);
    die('Forbidden: You do not have permission to view this chat.');
}

// Mark incoming messages as read
$db->prepare("
    UPDATE messages
    SET is_read = 1
    WHERE conversation_id = ? AND sender_id != ? AND is_read = 0
")->execute([$conversationId, $currentUser['id']]);

// Fetch initial messages
$msgStmt = $db->prepare("
    SELECT id, sender_id, body, is_read, created_at
    FROM messages
    WHERE conversation_id = ?
    ORDER BY id ASC
");
$msgStmt->execute([$conversationId]);
$messages = $msgStmt->fetchAll();

$latestMessageId = !empty($messages) ? end($messages)['id'] : 0;
$pageTitle = 'Chat with ' . $conversation['other_name'];
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container py-4">
    <div class="row justify-content-center">
        <div class="col-lg-9">
            <!-- Back to Inbox and Product Snapshot Bar -->
            <div class="d-flex align-items-center justify-content-between mb-3">
                <a href="<?= url('chat/inbox.php') ?>" class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-arrow-left me-1"></i> Back to Inbox
                </a>
                <span class="small text-muted">
                    <i class="bi bi-shield-check text-success"></i> UniSwap Verified Peer Messaging
                </span>
            </div>

            <!-- Product Header Bar -->
            <div class="card card-uniswap border-0 shadow-sm p-3 mb-3" style="background:#ffffff;">
                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
                    <div class="d-flex align-items-center gap-3">
                        <img src="<?= asset($conversation['product_image'] ?: 'assets/img/demo/cycle_1.jpg') ?>" class="rounded-3 border" width="56" height="56" style="object-fit:cover;" alt="Product">
                        <div>
                            <div class="d-flex align-items-center gap-2">
                                <h6 class="fw-bold text-dark mb-0 text-truncate" style="max-width:320px;">
                                    <a href="<?= url('products/view.php?id=' . $conversation['product_id']) ?>" class="text-dark text-decoration-none">
                                        <?= e($conversation['product_title']) ?>
                                    </a>
                                </h6>
                                <?php if ($conversation['product_status'] === 'reserved'): ?>
                                    <span class="badge bg-warning text-dark" style="font-size:0.65rem;">Reserved</span>
                                <?php elseif ($conversation['product_status'] === 'sold'): ?>
                                    <span class="badge bg-secondary" style="font-size:0.65rem;">Sold</span>
                                <?php endif; ?>
                            </div>
                            <div class="small text-muted mt-1">
                                Asking: <strong class="text-primary"><?= format_price($conversation['product_price']) ?></strong>
                                • <i class="bi bi-geo-alt"></i> <?= e($conversation['campus_location']) ?>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex align-items-center gap-2">
                        <?php if ((int)$conversation['buyer_id'] === (int)$currentUser['id'] && $conversation['product_status'] === 'available'): ?>
                            <a href="<?= url('orders/checkout.php?product_id=' . $conversation['product_id']) ?>" class="btn btn-primary btn-sm px-3 shadow-sm">
                                <i class="bi bi-bag-check-fill me-1"></i> Buy Now
                            </a>
                        <?php endif; ?>
                        <a href="<?= url('products/view.php?id=' . $conversation['product_id']) ?>" class="btn btn-light border btn-sm">
                            View Listing
                        </a>
                    </div>
                </div>
            </div>

            <!-- Main Chat Card -->
            <div class="chat-window">
                <!-- Chat Window Header -->
                <div class="p-3 border-bottom d-flex align-items-center justify-content-between bg-white" style="border-radius: var(--radius-lg) var(--radius-lg) 0 0;">
                    <div class="d-flex align-items-center gap-3">
                        <div class="position-relative">
                            <img src="<?= $conversation['other_avatar'] ? asset($conversation['other_avatar']) : asset('assets/img/avatars/user1.png') ?>" alt="<?= e($conversation['other_name']) ?>" class="rounded-circle" width="44" height="44" style="object-fit:cover;">
                            <?php if ($conversation['other_verification'] === 'verified'): ?>
                                <i class="bi bi-patch-check-fill text-primary position-absolute bottom-0 end-0 bg-white rounded-circle" style="font-size:0.8rem;"></i>
                            <?php endif; ?>
                        </div>
                        <div>
                            <div class="fw-bold text-dark d-flex align-items-center gap-1">
                                <?= e($conversation['other_name']) ?>
                                <?php if ($conversation['other_verification'] === 'verified'): ?>
                                    <span class="badge-verified-student" style="font-size:0.65rem;">Verified</span>
                                <?php endif; ?>
                            </div>
                            <div class="text-muted small" style="font-size:0.75rem;">
                                <?= e($conversation['other_course']) ?> • <?= e($conversation['other_year']) ?>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex align-items-center gap-1 small text-success fw-semibold">
                        <span class="p-1 bg-success rounded-circle d-inline-block"></span>
                        <span style="font-size:0.75rem;">Connected</span>
                    </div>
                </div>

                <!-- Messages Stream Container -->
                <div class="chat-messages-container" id="chatContainer">
                    <?php if (!empty($messages)): ?>
                        <?php foreach ($messages as $msg): ?>
                            <?php $isMine = ((int)$msg['sender_id'] === (int)$currentUser['id']); ?>
                            <div class="chat-bubble <?= $isMine ? 'sent' : 'received' ?>" data-msg-id="<?= $msg['id'] ?>">
                                <?= nl2br(e($msg['body'])) ?>
                                <div class="chat-meta">
                                    <span><?= date('g:i A', strtotime($msg['created_at'])) ?></span>
                                    <?php if ($isMine): ?>
                                        <i class="bi bi-check2<?= $msg['is_read'] ? '-all text-info' : '' ?>"></i>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="text-center py-5 text-muted small" id="noMessagesPlaceholder">
                            <i class="bi bi-chat-heart fs-1 text-primary-subtle d-block mb-2"></i>
                            Start the campus negotiation! Say hello or use one of the quick replies below.
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Quick Reply Chips -->
                <div class="p-2 bg-light border-top d-flex gap-2 overflow-auto" id="quickReplyRow">
                    <button type="button" class="quick-reply-chip">Is this available?</button>
                    <button type="button" class="quick-reply-chip">Can you lower the price?</button>
                    <button type="button" class="quick-reply-chip">Where can we meet?</button>
                </div>

                <!-- Input Footer -->
                <div class="p-3 bg-white border-top" style="border-radius: 0 0 var(--radius-lg) var(--radius-lg);">
                    <form id="chatSendForm" class="d-flex gap-2">
                        <input type="hidden" name="conversation_id" value="<?= $conversationId ?>">
                        <input type="text" name="body" id="messageInput" class="form-control" maxlength="1000" placeholder="Type your message to <?= e(explode(' ', $conversation['other_name'])[0]) ?>..." autocomplete="off" required>
                        <button type="submit" class="btn btn-primary px-4 fw-semibold shadow-sm d-flex align-items-center gap-1" id="sendBtn">
                            <span>Send</span> <i class="bi bi-send-fill"></i>
                        </button>
                    </form>
                    <div class="d-flex justify-content-end mt-1">
                        <small class="text-muted" id="charCountLabel" style="font-size:0.7rem;">0 / 1000</small>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const chatContainer = document.getElementById('chatContainer');
    const sendForm      = document.getElementById('chatSendForm');
    const messageInput  = document.getElementById('messageInput');
    const sendBtn       = document.getElementById('sendBtn');
    const quickChips    = document.querySelectorAll('.quick-reply-chip');
    const noMsgPlace    = document.getElementById('noMessagesPlaceholder');
    const charCountLbl  = document.getElementById('charCountLabel');

    const conversationId = <?= $conversationId ?>;
    let latestMessageId  = <?= $latestMessageId ?>;
    let pollInterval     = null;

    // Scroll to bottom
    function scrollToBottom() {
        chatContainer.scrollTop = chatContainer.scrollHeight;
    }
    scrollToBottom();

    function updateCharCount() {
        if (charCountLbl) {
            charCountLbl.textContent = `${messageInput.value.length} / 1000`;
        }
    }
    messageInput.addEventListener('input', updateCharCount);

    // Quick Reply Click
    quickChips.forEach(chip => {
        chip.addEventListener('click', function () {
            messageInput.value = this.textContent.trim();
            updateCharCount();
            messageInput.focus();
        });
    });

    // Send Message Handler
    sendForm.addEventListener('submit', async function (e) {
        e.preventDefault();
        const text = messageInput.value.trim();
        if (!text) return;
        if (text.length > 1000) {
            UniSwap.toast('Message cannot exceed 1000 characters.', 'warning');
            return;
        }

        messageInput.disabled = true;
        sendBtn.disabled = true;

        const res = await UniSwap.fetch(`${window.UNISWAP_BASE_URL}/api/messages_send.php`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({
                conversation_id: conversationId,
                body: text
            })
        });

        messageInput.disabled = false;
        sendBtn.disabled = false;
        messageInput.focus();

        if (res.success && res.data) {
            messageInput.value = '';
            updateCharCount();
            if (noMsgPlace) noMsgPlace.remove();
            if (res.data.id > latestMessageId) {
                latestMessageId = res.data.id;
            }
            appendMessage(res.data.body, res.data.formatted_time, true, res.data.id);
            scrollToBottom();
        } else {
            UniSwap.toast(res.message || 'Failed to send message.', 'danger');
        }
    });

    function appendMessage(body, time, isMine, id) {
        if (document.querySelector(`.chat-bubble[data-msg-id="${id}"]`)) return;

        const bubbleHtml = `
            <div class="chat-bubble ${isMine ? 'sent' : 'received'}" data-msg-id="${id}">
                ${body.replace(/\n/g, '<br>')}
                <div class="chat-meta">
                    <span>${time}</span>
                    ${isMine ? '<i class="bi bi-check2"></i>' : ''}
                </div>
            </div>
        `;
        chatContainer.insertAdjacentHTML('beforeend', bubbleHtml);
    }

    function updateReadReceipts(readIds) {
        if (!Array.isArray(readIds) || readIds.length === 0) return;
        const readSet = new Set(readIds.map(Number));
        document.querySelectorAll('.chat-bubble.sent[data-msg-id]').forEach(bubble => {
            const msgId = Number(bubble.dataset.msgId);
            if (readSet.has(msgId)) {
                const icon = bubble.querySelector('.chat-meta i');
                if (icon && !icon.classList.contains('bi-check2-all')) {
                    icon.className = 'bi bi-check2-all text-info';
                }
            }
        });
    }

    // Incremental Real-time Polling (Every 3 seconds, paused when tab is hidden)
    async function pollMessages() {
        if (document.hidden) return;
        try {
            const res = await UniSwap.fetch(`${window.UNISWAP_BASE_URL}/api/messages_poll.php?conversation_id=${conversationId}&after_id=${latestMessageId}`);
            if (res.success) {
                if (Array.isArray(res.data) && res.data.length > 0) {
                    if (noMsgPlace) noMsgPlace.remove();
                    let hasNew = false;
                    res.data.forEach(msg => {
                        if (msg.id > latestMessageId) {
                            latestMessageId = msg.id;
                        }
                        if (!msg.is_mine) {
                            appendMessage(msg.body, msg.formatted_time, false, msg.id);
                            hasNew = true;
                        }
                    });
                    if (hasNew) {
                        scrollToBottom();
                    }
                }
                if (res.read_ids) {
                    updateReadReceipts(res.read_ids);
                }
            }
        } catch (err) {
            // Silently swallow intermittent network glitches during polling
        }
    }

    function startPolling() {
        if (pollInterval) clearInterval(pollInterval);
        pollInterval = setInterval(pollMessages, 3000);
    }

    function stopPolling() {
        if (pollInterval) {
            clearInterval(pollInterval);
            pollInterval = null;
        }
    }

    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            stopPolling();
        } else {
            pollMessages();
            startPolling();
        }
    });

    if (!document.hidden) {
        startPolling();
    }

    window.addEventListener('beforeunload', stopPolling);
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
