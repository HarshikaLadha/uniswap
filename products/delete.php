<?php
/**
 * UniSwap - Delete Product Listing
 * Verifies seller ownership or admin role, soft-deletes the listing
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/functions.php';

require_login();
require_csrf();

$productId = (int)($_POST['product_id'] ?? 0);
if (!$productId) {
    header("Location: " . BASE_URL . "/student/my_listings.php");
    exit;
}

$currentUser = current_user();
$db = get_db();

// Verify ownership or admin privileges
$stmt = $db->prepare("SELECT id, seller_id, title FROM products WHERE id = ? LIMIT 1");
$stmt->execute([$productId]);
$product = $stmt->fetch();

if (!$product) {
    $_SESSION['flash_warning'] = 'Listing not found.';
    header("Location: " . BASE_URL . "/student/my_listings.php");
    exit;
}

if (!is_admin() && (int)$product['seller_id'] !== (int)$currentUser['id']) {
    http_response_code(403);
    die('Forbidden: You do not own this listing.');
}

// Soft delete
$upd = $db->prepare("UPDATE products SET status = 'removed', updated_at = ? WHERE id = ?");
$upd->execute([date('Y-m-d H:i:s'), $productId]);

log_activity($currentUser['id'], "Removed listing #{$productId}: {$product['title']}", $db);

$_SESSION['flash_success'] = "Listing '{$product['title']}' has been removed from the campus marketplace.";

$defaultReturn = is_admin() ? BASE_URL . '/admin/products.php' : BASE_URL . '/student/my_listings.php';
$returnUrl = safe_redirect_url($_POST['return_url'] ?? '', $defaultReturn);
header("Location: " . $returnUrl);
exit;
