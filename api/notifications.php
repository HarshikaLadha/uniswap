<?php
/**
 * UniSwap API - Notifications Endpoint
 * Fetch unread notifications, mark individual notification or all notifications as read
 */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/functions.php';

$currentUser = require_api_user();
$db = get_db();
$action = $_REQUEST['action'] ?? 'list';

try {
    if ($action === 'mark_all_read') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Method not allowed']);
            exit;
        }
        require_csrf();
        $db->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?")->execute([$currentUser['id']]);
        echo json_encode(['success' => true, 'unread_count' => 0, 'message' => 'All notifications marked as read.']);
        exit;
    } elseif ($action === 'mark_read') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Method not allowed']);
            exit;
        }
        require_csrf();
        $notifId = (int)($_POST['id'] ?? 0);
        if ($notifId > 0) {
            $db->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?")->execute([$notifId, $currentUser['id']]);
        }
        $unreadCount = get_unread_notifications_count((int)$currentUser['id'], $db);
        echo json_encode(['success' => true, 'unread_count' => $unreadCount]);
        exit;
    } else {
        // Fetch recent notifications
        $stmt = $db->prepare("
            SELECT id, type, message, link, is_read, created_at
            FROM notifications
            WHERE user_id = ?
            ORDER BY id DESC LIMIT 10
        ");
        $stmt->execute([$currentUser['id']]);
        $rawNotifs = $stmt->fetchAll();

        $formatted = [];
        foreach ($rawNotifs as $n) {
            $rawLink = $n['link'] ?? '';
            $href = '';
            if ($rawLink !== '') {
                $href = preg_match('#^https?://#i', $rawLink) ? $rawLink : url($rawLink);
            }
            $formatted[] = [
                'id'         => (int)$n['id'],
                'type'       => $n['type'],
                'message'    => e($n['message']),
                'href'       => $href,
                'is_read'    => (bool)$n['is_read'],
                'time_ago'   => time_ago($n['created_at']),
                'created_at' => $n['created_at']
            ];
        }

        $unreadCount = get_unread_notifications_count((int)$currentUser['id'], $db);
        $unreadMessagesCount = get_unread_messages_count((int)$currentUser['id'], $db);

        echo json_encode([
            'success'               => true,
            'unread_count'          => $unreadCount,
            'unread_messages_count' => $unreadMessagesCount,
            'data'                  => $formatted
        ]);
        exit;
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => safe_error_message($e, 'Failed to process notifications')]);
}
