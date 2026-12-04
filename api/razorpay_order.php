<?php
/**
 * UniSwap API - Razorpay Order Creation Endpoint
 * Prepares server-side order and reserves payments table entry
 */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/functions.php';

$currentUser = require_api_user(null, 'Please log in to continue.');
require_csrf();
if (!is_verified_student()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Only verified students can place orders.']);
    exit;
}

$db = get_db();

$productId      = (int)($_POST['product_id'] ?? 0);
$meetupLocation = trim($_POST['meetup_location'] ?? 'Central Cafeteria');
$meetupTime     = trim($_POST['meetup_time'] ?? 'Today at 5:00 PM');

if (!$productId || empty($meetupLocation) || empty($meetupTime)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Valid product, meetup location, and time are required.']);
    exit;
}

try {
    $db->beginTransaction();

    // Atomic row lock so two concurrent requests cannot reserve the same product
    $pStmt = $db->prepare("SELECT * FROM products WHERE id = ? FOR UPDATE");
    $pStmt->execute([$productId]);
    $product = $pStmt->fetch();

    if (!$product || $product['status'] !== 'available') {
        $db->rollBack();
        http_response_code(409);
        echo json_encode(['success' => false, 'message' => 'Item is no longer available for purchase.']);
        exit;
    }

    if ((int)$product['seller_id'] === (int)$currentUser['id']) {
        $db->rollBack();
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'You cannot purchase your own item.']);
        exit;
    }

    // Server-side price strictly from DB
    $serverPrice    = (float)$product['price'];
    $amountInPaise  = (int)round($serverPrice * 100);
    $orderNumber    = 'ORD-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
    $gatewayOrderId = 'order_' . bin2hex(random_bytes(10));
    $now            = date('Y-m-d H:i:s');

    $ordStmt = $db->prepare("
        INSERT INTO orders (
            order_number, product_id, buyer_id, seller_id, amount,
            payment_method, payment_status, order_status,
            meetup_location, meetup_time, created_at
        ) VALUES (
            ?, ?, ?, ?, ?,
            'razorpay', 'pending', 'placed',
            ?, ?, ?
        )
    ");
    $ordStmt->execute([
        $orderNumber,
        $productId,
        $currentUser['id'],
        $product['seller_id'],
        $serverPrice,
        $meetupLocation,
        $meetupTime,
        $now
    ]);
    $internalOrderId = (int)$db->lastInsertId();

    // Create payment entry
    $payStmt = $db->prepare("
        INSERT INTO payments (order_id, gateway, gateway_order_id, amount, status, created_at)
        VALUES (?, 'razorpay', ?, ?, 'CREATED', ?)
    ");
    $payStmt->execute([$internalOrderId, $gatewayOrderId, $serverPrice, $now]);

    // Reserve product
    $db->prepare("UPDATE products SET status = 'reserved', updated_at = ? WHERE id = ? AND status = 'available'")->execute([$now, $productId]);

    $db->commit();

    $isDemoKey = (defined('DEV_MODE') && DEV_MODE && RAZORPAY_KEY_ID === 'rzp_test_JuDemoKey1029');
    $response = [
        'success'           => true,
        'order_id'          => $gatewayOrderId,
        'internal_order_id' => $internalOrderId,
        'order_number'      => $orderNumber,
        'amount'            => $amountInPaise,
        'currency'          => 'INR',
        'key_id'            => RAZORPAY_KEY_ID,
        'product_title'     => $product['title'],
        'is_demo_key'       => $isDemoKey,
        'customer'          => [
            'name'  => $currentUser['full_name'],
            'email' => $currentUser['email'],
            'phone' => $currentUser['phone']
        ]
    ];

    if ($isDemoKey) {
        $demoPaymentId = 'pay_test_' . bin2hex(random_bytes(6));
        $response['demo_payment_id'] = $demoPaymentId;
        $response['demo_signature']  = hash_hmac('sha256', $gatewayOrderId . '|' . $demoPaymentId, RAZORPAY_KEY_SECRET);
    }

    echo json_encode($response);

} catch (Exception $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => safe_error_message($e, 'Failed to initialize payment')]);
}
