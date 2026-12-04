<?php
/**
 * UniSwap - Order Lifecycle State Machine & Transaction Service
 * Enforces valid state transitions, ownership checks, atomic reservations, and history logging.
 */

require_once __DIR__ . '/functions.php';

/**
 * Valid order state transitions.
 */
function get_order_transitions(): array {
    return [
        'placed'           => ['seller_confirmed', 'completed', 'cancelled', 'disputed'],
        'seller_confirmed' => ['completed', 'cancelled', 'disputed'],
        'disputed'         => ['completed', 'cancelled'],
        'completed'        => [],
        'cancelled'        => [],
    ];
}

/**
 * Check whether transitioning from $fromStatus to $toStatus is allowed.
 */
function can_transition_order(string $fromStatus, string $toStatus): bool {
    $map = get_order_transitions();
    if (!isset($map[$fromStatus])) {
        return false;
    }
    return in_array($toStatus, $map[$fromStatus], true);
}

/**
 * Atomically transition an order's status inside a transaction with row locking.
 */
function transition_order_status(
    PDO $db,
    int $orderId,
    string $targetStatus,
    int $actorId,
    string $actorRole,
    string $reasonNote = ''
): array {
    $startedTx = !$db->inTransaction();
    try {
        if ($startedTx) {
            $db->beginTransaction();
        }

        $stmt = $db->prepare("
            SELECT o.*, p.title AS product_title
            FROM orders o
            JOIN products p ON o.product_id = p.id
            WHERE o.id = ?
            FOR UPDATE
        ");
        $stmt->execute([$orderId]);
        $order = $stmt->fetch();

        if (!$order) {
            if ($startedTx && $db->inTransaction()) {
                $db->rollBack();
            }
            return ['success' => false, 'code' => 404, 'message' => 'Order not found.'];
        }

        $isBuyer  = ((int)$order['buyer_id'] === $actorId);
        $isSeller = ((int)$order['seller_id'] === $actorId);
        $isAdmin  = ($actorRole === 'admin');

        if (!$isBuyer && !$isSeller && !$isAdmin) {
            if ($startedTx && $db->inTransaction()) {
                $db->rollBack();
            }
            return ['success' => false, 'code' => 403, 'message' => 'Access denied for this order.'];
        }

        $currentStatus = $order['order_status'];
        if (!can_transition_order($currentStatus, $targetStatus)) {
            if ($startedTx && $db->inTransaction()) {
                $db->rollBack();
            }
            return [
                'success' => false,
                'code'    => 400,
                'message' => "Invalid order transition from '{$currentStatus}' to '{$targetStatus}'."
            ];
        }

        // Role-based transition permissions
        if ($targetStatus === 'seller_confirmed' && !$isSeller && !$isAdmin) {
            if ($startedTx && $db->inTransaction()) {
                $db->rollBack();
            }
            return ['success' => false, 'code' => 403, 'message' => 'Only the seller can confirm handover/payment receipt.'];
        }

        if ($targetStatus === 'completed' && !$isBuyer && !$isAdmin) {
            if ($startedTx && $db->inTransaction()) {
                $db->rollBack();
            }
            return ['success' => false, 'code' => 403, 'message' => 'Only the buyer (or admin) can mark delivery as completed.'];
        }

        if ($currentStatus === 'disputed' && !$isAdmin) {
            if ($startedTx && $db->inTransaction()) {
                $db->rollBack();
            }
            return ['success' => false, 'code' => 403, 'message' => 'Disputed orders can only be resolved by an administrator.'];
        }

        $now = date('Y-m-d H:i:s');

        if ($targetStatus === 'seller_confirmed') {
            $newPayStatus = ($order['payment_method'] === 'razorpay') ? $order['payment_status'] : 'paid';
            $db->prepare("
                UPDATE orders
                SET order_status = 'seller_confirmed',
                    seller_confirmed_at = ?,
                    payment_status = ?
                WHERE id = ?
            ")->execute([$now, $newPayStatus, $orderId]);

            if ($order['payment_method'] !== 'razorpay') {
                $db->prepare("UPDATE payments SET status = 'CONFIRMED' WHERE order_id = ?")->execute([$orderId]);
            }

            create_notification(
                (int)$order['buyer_id'],
                'order',
                "Seller confirmed handover for Order {$order['order_number']} ('{$order['product_title']}'). Confirm receipt to complete and unlock reviews.",
                "orders/confirm_delivery.php?order_id={$orderId}",
                $db
            );
            log_activity($actorId, "Confirmed handover for order #{$order['order_number']}", $db);
        } elseif ($targetStatus === 'completed') {
            $db->prepare("
                UPDATE orders
                SET order_status = 'completed',
                    payment_status = 'paid',
                    buyer_confirmed_at = COALESCE(buyer_confirmed_at, ?),
                    seller_confirmed_at = COALESCE(seller_confirmed_at, ?),
                    completed_at = ?
                WHERE id = ?
            ")->execute([$now, $now, $now, $orderId]);

            if ($order['payment_method'] === 'razorpay') {
                $db->prepare("UPDATE payments SET status = 'RELEASED' WHERE order_id = ? AND status = 'CAPTURED'")->execute([$orderId]);
            } else {
                $db->prepare("UPDATE payments SET status = 'CONFIRMED' WHERE order_id = ?")->execute([$orderId]);
            }

            $db->prepare("UPDATE products SET status = 'sold', updated_at = ? WHERE id = ?")->execute([$now, $order['product_id']]);

            // Insert product_history once for this completed transaction
            $histChk = $db->prepare("
                SELECT id FROM product_history
                WHERE product_id = ? AND from_user_id = ? AND to_user_id = ? AND source = 'uniswap'
                ORDER BY id DESC LIMIT 1
            ");
            $histChk->execute([$order['product_id'], $order['seller_id'], $order['buyer_id']]);
            if (!$histChk->fetch()) {
                $db->prepare("
                    INSERT INTO product_history (product_id, from_user_id, to_user_id, sale_price, source, recorded_at)
                    VALUES (?, ?, ?, ?, 'uniswap', ?)
                ")->execute([
                    $order['product_id'],
                    $order['seller_id'],
                    $order['buyer_id'],
                    $order['amount'],
                    $now
                ]);
            }

            create_notification(
                (int)$order['seller_id'],
                'order',
                "Order {$order['order_number']} ('{$order['product_title']}') is completed! You can now rate the buyer.",
                "orders/confirm_delivery.php?order_id={$orderId}",
                $db
            );
            create_notification(
                (int)$order['buyer_id'],
                'order',
                "Order {$order['order_number']} ('{$order['product_title']}') is completed! Leave a review and view your invoice.",
                "orders/confirm_delivery.php?order_id={$orderId}",
                $db
            );
            log_activity($actorId, "Completed order #{$order['order_number']}", $db);
        } elseif ($targetStatus === 'cancelled') {
            $newPayStatus = in_array($order['payment_status'], ['held', 'paid'], true) ? 'refunded' : $order['payment_status'];
            $db->prepare("
                UPDATE orders
                SET order_status = 'cancelled',
                    payment_status = ?
                WHERE id = ?
            ")->execute([$newPayStatus, $orderId]);

            if ($newPayStatus === 'refunded') {
                $db->prepare("UPDATE payments SET status = 'REFUNDED' WHERE order_id = ?")->execute([$orderId]);
            } else {
                $db->prepare("UPDATE payments SET status = 'CANCELLED' WHERE order_id = ?")->execute([$orderId]);
            }

            $db->prepare("UPDATE products SET status = 'available', updated_at = ? WHERE id = ? AND status = 'reserved'")->execute([$now, $order['product_id']]);

            if ($isAdmin) {
                create_notification((int)$order['buyer_id'], 'order', "Order {$order['order_number']} was cancelled" . ($newPayStatus === 'refunded' ? ' and refunded' : '') . " by Admin.", "student/my_orders.php", $db);
                create_notification((int)$order['seller_id'], 'order', "Order {$order['order_number']} was cancelled by Admin. Your listing is available again.", "student/my_sales.php", $db);
            } else {
                $otherId = $isBuyer ? (int)$order['seller_id'] : (int)$order['buyer_id'];
                $otherLink = $isBuyer ? "student/my_sales.php" : "student/my_orders.php";
                $who = $isBuyer ? 'buyer' : 'seller';
                create_notification($otherId, 'order', "Order {$order['order_number']} ('{$order['product_title']}') was cancelled by the {$who}.", $otherLink, $db);
            }
            log_activity($actorId, "Cancelled order #{$order['order_number']}", $db);
        } elseif ($targetStatus === 'disputed') {
            $db->prepare("UPDATE orders SET order_status = 'disputed' WHERE id = ?")->execute([$orderId]);

            $otherId = $isBuyer ? (int)$order['seller_id'] : (int)$order['buyer_id'];
            $otherLink = $isBuyer ? "student/my_sales.php" : "student/my_orders.php";
            $noteSnippet = $reasonNote !== '' ? " Reason: {$reasonNote}" : '';
            create_notification($otherId, 'order', "A dispute was raised on Order {$order['order_number']}.{$noteSnippet}", $otherLink, $db);

            // Notify all active admins
            $admStmt = $db->query("SELECT id FROM users WHERE role = 'admin' AND is_blocked = 0");
            foreach ($admStmt->fetchAll(PDO::FETCH_COLUMN) as $adminId) {
                create_notification((int)$adminId, 'order', "Dispute raised on Order {$order['order_number']}.{$noteSnippet}", "admin/orders.php?order_status=disputed", $db);
            }

            log_activity($actorId, "Raised dispute on order #{$order['order_number']}" . ($reasonNote ? ": {$reasonNote}" : ''), $db);
        }

        if ($startedTx) {
            $db->commit();
        }
        return ['success' => true, 'code' => 200, 'status' => $targetStatus];
    } catch (Exception $e) {
        if ($startedTx && $db->inTransaction()) {
            $db->rollBack();
        }
        return ['success' => false, 'code' => 500, 'message' => safe_error_message($e, 'Order update failed')];
    }
}
