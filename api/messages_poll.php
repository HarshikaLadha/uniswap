<?php
/**
 * UniSwap API - Chat Polling Endpoint
 * Fetches recent messages incrementally and marks incoming messages as read
 */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$currentUser = require_api_user();
$db = get_db();

$conversationId = (int)($_GET['conversation_id'] ?? 0);
$afterId        = (int)($_GET['after_id'] ?? 0);

if (!$conversationId) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Missing conversation_id']);
    exit;
}

// Verify conversation membership
$stmt = $db->prepare("
    SELECT id, buyer_id, seller_id
    FROM conversations
    WHERE id = ? AND (buyer_id = ? OR seller_id = ?)
    LIMIT 1
");
$stmt->execute([$conversationId, $currentUser['id'], $currentUser['id']]);
$conv = $stmt->fetch();

if (!$conv) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Access denied']);
    exit;
}

try {
    // Fetch new messages
    $msgStmt = $db->prepare("
        SELECT id, sender_id, body, is_read, created_at
        FROM messages
        WHERE conversation_id = ? AND id > ?
        ORDER BY id ASC
    ");
    $msgStmt->execute([$conversationId, $afterId]);
    $rawMessages = $msgStmt->fetchAll();

    // Mark any incoming unread messages as read
    $markStmt = $db->prepare("
        UPDATE messages
        SET is_read = 1
        WHERE conversation_id = ? AND sender_id != ? AND is_read = 0
    ");
    $markStmt->execute([$conversationId, $currentUser['id']]);

    // Fetch IDs of current user's sent messages that have been read by the recipient
    $readStmt = $db->prepare("
        SELECT id
        FROM messages
        WHERE conversation_id = ? AND sender_id = ? AND is_read = 1
        ORDER BY id ASC
    ");
    $readStmt->execute([$conversationId, $currentUser['id']]);
    $readIds = array_map('intval', $readStmt->fetchAll(PDO::FETCH_COLUMN));

    $messages = [];
    foreach ($rawMessages as $m) {
        $messages[] = [
            'id'             => (int)$m['id'],
            'sender_id'      => (int)$m['sender_id'],
            'is_mine'        => ((int)$m['sender_id'] === (int)$currentUser['id']),
            'body'           => e($m['body']),
            'formatted_time' => date('g:i A', strtotime($m['created_at'])),
            'is_read'        => (bool)$m['is_read'],
            'created_at'     => $m['created_at']
        ];
    }

    echo json_encode([
        'success'  => true,
        'data'     => $messages,
        'read_ids' => $readIds
    ]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => safe_error_message($e, 'Failed to poll messages')]);
}
