<?php
/**
 * UniSwap API - Report Listing or User
 */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/functions.php';

$currentUser = require_api_user(null, 'Please log in to submit a report.');
require_csrf();
$db = get_db();

$productId = !empty($_POST['product_id']) ? (int)$_POST['product_id'] : null;
$userId    = !empty($_POST['user_id']) ? (int)$_POST['user_id'] : null;
$reason    = trim($_POST['reason'] ?? '');
$details   = trim($_POST['details'] ?? '');

if (!$productId && !$userId) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'A valid product or user target is required.']);
    exit;
}

if (empty($reason) || mb_strlen($reason, 'UTF-8') > 150) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Please provide a valid reason (max 150 characters).']);
    exit;
}

if (mb_strlen($details, 'UTF-8') > 1000) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Report details cannot exceed 1000 characters.']);
    exit;
}

try {
    // Validate target and prevent self-reporting
    if ($productId) {
        $pCheck = $db->prepare("SELECT id, seller_id FROM products WHERE id = ? AND status != 'removed' LIMIT 1");
        $pCheck->execute([$productId]);
        $targetProd = $pCheck->fetch();
        if (!$targetProd) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Listing not found.']);
            exit;
        }
        if ((int)$targetProd['seller_id'] === (int)$currentUser['id']) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'You cannot report your own listing.']);
            exit;
        }

        // Duplicate-report prevention
        $dupStmt = $db->prepare("SELECT id FROM reports WHERE reporter_id = ? AND product_id = ? AND status = 'open' LIMIT 1");
        $dupStmt->execute([$currentUser['id'], $productId]);
        if ($dupStmt->fetch()) {
            http_response_code(409);
            echo json_encode(['success' => false, 'message' => 'You have already submitted an open report for this listing.']);
            exit;
        }
    }

    if ($userId) {
        if ($userId === (int)$currentUser['id']) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'You cannot report your own account.']);
            exit;
        }
        $uCheck = $db->prepare("SELECT id FROM users WHERE id = ? LIMIT 1");
        $uCheck->execute([$userId]);
        if (!$uCheck->fetch()) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Reported user not found.']);
            exit;
        }

        // Duplicate-report prevention
        $dupStmt = $db->prepare("SELECT id FROM reports WHERE reporter_id = ? AND user_id = ? AND status = 'open' LIMIT 1");
        $dupStmt->execute([$currentUser['id'], $userId]);
        if ($dupStmt->fetch()) {
            http_response_code(409);
            echo json_encode(['success' => false, 'message' => 'You have already submitted an open report for this user.']);
            exit;
        }
    }

    $now = date('Y-m-d H:i:s');
    $stmt = $db->prepare("
        INSERT INTO reports (reporter_id, product_id, user_id, reason, details, status, created_at)
        VALUES (?, ?, ?, ?, ?, 'open', ?)
    ");
    $stmt->execute([
        $currentUser['id'],
        $productId,
        $userId,
        $reason,
        $details,
        $now
    ]);

    echo json_encode([
        'success' => true,
        'message' => 'Report submitted successfully. University moderators will investigate.'
    ]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => safe_error_message($e, 'Failed to submit report')]);
}
