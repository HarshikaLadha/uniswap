<?php
/**
 * UniSwap API - Toggle Wishlist Status
 */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/functions.php';

$currentUser = require_api_user(null, 'Please log in to add items to your wishlist.');
require_csrf();
$db = get_db();
$productId = (int)($_POST['product_id'] ?? 0);

if (!$productId) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid product identifier.']);
    exit;
}

try {
    // Ensure product exists and is not removed
    $pChk = $db->prepare("SELECT id FROM products WHERE id = ? AND status != 'removed' LIMIT 1");
    $pChk->execute([$productId]);
    if (!$pChk->fetchColumn()) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Product not found.']);
        exit;
    }
    // Check if already in wishlist
    $stmt = $db->prepare("SELECT 1 FROM wishlists WHERE user_id = ? AND product_id = ? LIMIT 1");
    $stmt->execute([$currentUser['id'], $productId]);
    $exists = (bool)$stmt->fetchColumn();

    if ($exists) {
        $del = $db->prepare("DELETE FROM wishlists WHERE user_id = ? AND product_id = ?");
        $del->execute([$currentUser['id'], $productId]);
        $isSaved = false;
        $msg = 'Removed from your saved items.';
    } else {
        $ins = $db->prepare("INSERT INTO wishlists (user_id, product_id, created_at) VALUES (?, ?, ?)");
        $ins->execute([$currentUser['id'], $productId, date('Y-m-d H:i:s')]);
        $isSaved = true;
        $msg = 'Added to your saved wishlist!';
    }

    // Get updated total
    $cntStmt = $db->prepare("SELECT COUNT(*) FROM wishlists WHERE user_id = ?");
    $cntStmt->execute([$currentUser['id']]);
    $total = (int)$cntStmt->fetchColumn();

    echo json_encode([
        'success' => true,
        'data' => [
            'is_saved'       => $isSaved,
            'total_wishlist' => $total
        ],
        'message' => $msg
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => safe_error_message($e, 'Could not update wishlist')]);
}
