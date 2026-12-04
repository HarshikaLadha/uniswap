<?php
/**
 * UniSwap API - Razorpay Signature Verification & Escrow Activation
 * Validates HMAC SHA256 signature server-side, flags payment as escrow-held
 */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/functions.php';

$currentUser = require_api_user();
require_csrf();
$db = get_db();

$action            = $_POST['action'] ?? 'verify';
$internalOrderId   = (int)($_POST['internal_order_id'] ?? 0);
$razorpayOrderId   = trim($_POST['razorpay_order_id'] ?? '');
$razorpayPaymentId = trim($_POST['razorpay_payment_id'] ?? '');
$razorpaySignature = trim($_POST['razorpay_signature'] ?? '');

if (!$internalOrderId) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Missing internal order ID.']);
    exit;
}

try {
    $db->beginTransaction();

    // Lock order row for idempotent processing
    $oStmt = $db->prepare("SELECT * FROM orders WHERE id = ? AND buyer_id = ? FOR UPDATE");
    $oStmt->execute([$internalOrderId, $currentUser['id']]);
    $order = $oStmt->fetch();

    if (!$order) {
        $db->rollBack();
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Order record not found.']);
        exit;
    }

    // Handle cancel or failure callbacks idempotently
    if (in_array($action, ['cancel', 'failed'], true)) {
        if (in_array($order['payment_status'], ['held', 'paid'], true)) {
            $db->commit();
            echo json_encode([
                'success'      => true,
                'idempotent'   => true,
                'redirect_url' => url('orders/payment_success.php?order_id=' . $internalOrderId),
                'message'      => 'Order payment was already verified.'
            ]);
            exit;
        }

        if ($order['order_status'] === 'cancelled') {
            $db->commit();
            echo json_encode(['success' => true, 'idempotent' => true, 'message' => 'Order already cancelled.']);
            exit;
        }

        $payStatus = ($action === 'failed') ? 'failed' : 'pending';
        $gatewayStatus = ($action === 'failed') ? 'FAILED' : 'CANCELLED';
        $rawResponse = json_encode([
            'gateway' => 'razorpay',
            'event'   => $action,
            'at'      => date('Y-m-d H:i:s')
        ]);

        $db->prepare("UPDATE payments SET status = ?, raw_response = ? WHERE order_id = ?")
           ->execute([$gatewayStatus, $rawResponse, $internalOrderId]);
        $db->prepare("UPDATE orders SET payment_status = ?, order_status = 'cancelled' WHERE id = ?")
           ->execute([$payStatus, $internalOrderId]);
        $db->prepare("UPDATE products SET status = 'available', updated_at = ? WHERE id = ? AND status = 'reserved'")
           ->execute([date('Y-m-d H:i:s'), $order['product_id']]);

        $db->commit();
        echo json_encode(['success' => true, 'message' => 'Order ' . $action . ' handled and item released.']);
        exit;
    }

    // Idempotency guard: if already verified/held/paid, do not re-process or send duplicate notifications
    if (in_array($order['payment_status'], ['held', 'paid'], true)) {
        $db->commit();
        echo json_encode([
            'success'      => true,
            'idempotent'   => true,
            'redirect_url' => url('orders/payment_success.php?order_id=' . $internalOrderId),
            'message'      => 'Payment already verified.'
        ]);
        exit;
    }

    if (empty($razorpayOrderId) || empty($razorpayPaymentId) || empty($razorpaySignature)) {
        $db->rollBack();
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Missing transaction verification parameters.']);
        exit;
    }

    // Ensure razorpay_order_id matches the stored gateway order ID
    $pCheck = $db->prepare("SELECT gateway_order_id FROM payments WHERE order_id = ? LIMIT 1");
    $pCheck->execute([$internalOrderId]);
    $storedGatewayOrderId = $pCheck->fetchColumn();

    // Strict server-side HMAC SHA256 verification
    $expectedSignature = hash_hmac('sha256', $razorpayOrderId . '|' . $razorpayPaymentId, RAZORPAY_KEY_SECRET);
    $isValidSignature  = ($storedGatewayOrderId === $razorpayOrderId) && hash_equals($expectedSignature, $razorpaySignature);

    if (!$isValidSignature) {
        $rawFailed = json_encode([
            'gateway'           => 'razorpay',
            'gateway_order_id'  => $razorpayOrderId,
            'gateway_payment_id'=> $razorpayPaymentId,
            'status'            => 'SIGNATURE_MISMATCH',
            'at'                => date('Y-m-d H:i:s')
        ]);
        $db->prepare("UPDATE payments SET gateway_payment_id = ?, gateway_signature = ?, status = 'FAILED', raw_response = ? WHERE order_id = ?")
           ->execute([$razorpayPaymentId, $razorpaySignature, $rawFailed, $internalOrderId]);
        $db->prepare("UPDATE orders SET payment_status = 'failed', order_status = 'cancelled' WHERE id = ?")
           ->execute([$internalOrderId]);
        $db->prepare("UPDATE products SET status = 'available', updated_at = ? WHERE id = ? AND status = 'reserved'")
           ->execute([date('Y-m-d H:i:s'), $order['product_id']]);

        $db->commit();
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Security signature verification failed. Transaction rejected.']);
        exit;
    }

    // 1. Update Payment record
    $rawResponse = json_encode([
        'gateway'            => 'razorpay',
        'gateway_order_id'   => $razorpayOrderId,
        'gateway_payment_id' => $razorpayPaymentId,
        'gateway_signature'  => $razorpaySignature,
        'verified_at'        => date('Y-m-d H:i:s'),
        'mode'               => (defined('DEV_MODE') && DEV_MODE) ? 'test_mode' : 'live'
    ]);

    $pUpd = $db->prepare("
        UPDATE payments
        SET gateway_payment_id = ?, gateway_signature = ?, status = 'CAPTURED', raw_response = ?
        WHERE order_id = ?
    ");
    $pUpd->execute([$razorpayPaymentId, $razorpaySignature, $rawResponse, $internalOrderId]);

    // 2. Mark order payment as held in escrow
    $oUpd = $db->prepare("
        UPDATE orders
        SET payment_status = 'held', order_status = 'placed'
        WHERE id = ?
    ");
    $oUpd->execute([$internalOrderId]);

    // 3. Ensure product is reserved
    $db->prepare("UPDATE products SET status = 'reserved', updated_at = ? WHERE id = ?")->execute([date('Y-m-d H:i:s'), $order['product_id']]);

    // 4. Send Notifications
    create_notification(
        (int)$order['seller_id'],
        'order',
        "New order {$order['order_number']} received! Online payment held in escrow. Meet the buyer for handover.",
        "student/my_sales.php",
        $db
    );

    create_notification(
        (int)$order['buyer_id'],
        'order',
        "Your order {$order['order_number']} is confirmed! Funds are held in escrow until you confirm delivery.",
        "orders/payment_success.php?order_id={$internalOrderId}",
        $db
    );

    $db->commit();
    log_activity($currentUser['id'], "Paid for order #{$internalOrderId} via Razorpay (Held in Escrow)", $db);

    echo json_encode([
        'success'      => true,
        'redirect_url' => url('orders/payment_success.php?order_id=' . $internalOrderId),
        'message'      => 'Payment verified successfully. Funds held in campus escrow.'
    ]);

} catch (Exception $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => safe_error_message($e, 'Order finalization error')]);
}
