<?php
/**
 * UniSwap API - Send Chat Message Endpoint
 */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/functions.php';

$currentUser = require_api_user(null, 'Please log in to send messages.');
require_csrf();
$db = get_db();

$conversationId = (int)($_POST['conversation_id'] ?? 0);
$body           = trim($_POST['body'] ?? '');

if (!$conversationId || empty($body)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Conversation ID and message content are required.']);
    exit;
}

if (mb_strlen($body, 'UTF-8') > 1000) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Message is too long (max 1000 characters).']);
    exit;
}

// Rate limit: max 15 messages per 60 seconds per user (strictly PHP clock)
$rateCutoff = date('Y-m-d H:i:s', time() - 60);
$rateStmt = $db->prepare("
    SELECT COUNT(*) FROM messages
    WHERE sender_id = ? AND created_at >= ?
");
$rateStmt->execute([$currentUser['id'], $rateCutoff]);
if ((int)$rateStmt->fetchColumn() >= 15) {
    http_response_code(429);
    echo json_encode(['success' => false, 'message' => 'You are sending messages too quickly. Please wait a moment.']);
    exit;
}

// Verify conversation membership
$stmt = $db->prepare("
    SELECT c.*, p.title AS product_title
    FROM conversations c
    JOIN products p ON c.product_id = p.id
    WHERE c.id = ? AND (c.buyer_id = ? OR c.seller_id = ?)
    LIMIT 1
");
$stmt->execute([$conversationId, $currentUser['id'], $currentUser['id']]);
$conv = $stmt->fetch();

if (!$conv) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Access denied: You are not a member of this chat.']);
    exit;
}

try {
    // Insert message with explicit PHP IST timestamp
    $now = date('Y-m-d H:i:s');
    $ins = $db->prepare("INSERT INTO messages (conversation_id, sender_id, body, is_read, created_at) VALUES (?, ?, ?, 0, ?)");
    $ins->execute([$conversationId, $currentUser['id'], $body, $now]);
    $msgId = (int)$db->lastInsertId();

    // Determine recipient
    $recipientId = ((int)$conv['buyer_id'] === (int)$currentUser['id']) ? (int)$conv['seller_id'] : (int)$conv['buyer_id'];

    // Send in-app notification
    create_notification(
        $recipientId,
        'chat',
        "New message from {$currentUser['full_name']} regarding '{$conv['product_title']}'",
        "chat/conversation.php?id={$conversationId}",
        $db
    );

    echo json_encode([
        'success' => true,
        'data'    => [
            'id'             => $msgId,
            'conversation_id'=> $conversationId,
            'sender_id'      => (int)$currentUser['id'],
            'body'           => e($body),
            'formatted_time' => date('g:i A', strtotime($now)),
            'created_at'     => $now
        ]
    ]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => safe_error_message($e, 'Failed to send message')]);
}
