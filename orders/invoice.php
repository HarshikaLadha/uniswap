<?php
/**
 * UniSwap - Printable Formal Campus Invoice / Handover Receipt
 * Formatted for A4 printing and digital archiving for academic and transaction records
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

require_login();
$currentUser = current_user();
$db = get_db();

$orderId     = (int)($_GET['order_id'] ?? 0);
$orderNumber = trim($_GET['order_number'] ?? '');
if (!$orderId && $orderNumber === '') {
    die('Invoice ID is required.');
}

$whereCol = $orderId ? 'o.id = ?' : 'o.order_number = ?';
$whereVal = $orderId ?: $orderNumber;

$stmt = $db->prepare("
    SELECT o.*,
           p.title AS product_title, p.condition AS product_condition, p.purchase_year,
           c.name AS category_name,
           seller.full_name AS seller_name, seller.university_id_no AS seller_uni_id,
           seller.course AS seller_course, seller.year AS seller_year,
           seller.hostel_or_area AS seller_hostel, seller.phone AS seller_phone, seller.email AS seller_email,
           buyer.full_name AS buyer_name, buyer.university_id_no AS buyer_uni_id,
           buyer.course AS buyer_course, buyer.year AS buyer_year,
           buyer.hostel_or_area AS buyer_hostel, buyer.phone AS buyer_phone, buyer.email AS buyer_email
    FROM orders o
    JOIN products p ON o.product_id = p.id
    JOIN categories c ON p.category_id = c.id
    JOIN users seller ON o.seller_id = seller.id
    JOIN users buyer ON o.buyer_id = buyer.id
    WHERE {$whereCol} AND (o.buyer_id = ? OR o.seller_id = ? OR ? = 'admin')
    LIMIT 1
");
$stmt->execute([$whereVal, $currentUser['id'], $currentUser['id'], $currentUser['role']]);
$order = $stmt->fetch();

if (!$order) {
    http_response_code(404);
    die('Invoice record not found or access restricted.');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Invoice #<?= e($order['order_number']) ?> • UniSwap</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        body {
            background-color: #f1f5f9;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            color: #1e293b;
        }
        .invoice-card {
            background: #ffffff;
            max-width: 820px;
            margin: 40px auto;
            padding: 45px;
            border-radius: 12px;
            box-shadow: 0 4px 6px -1px rgba(0,0,0,0.07);
        }
        .stamp-box {
            border: 2px dashed #10b981;
            padding: 8px 16px;
            display: inline-block;
            border-radius: 8px;
            color: #047857;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 1px;
            font-size: 0.85rem;
        }
        @media print {
            body { background: #ffffff; }
            .no-print { display: none !important; }
            .invoice-card { box-shadow: none; margin: 0; padding: 20px; max-width: 100%; }
        }
    </style>
</head>
<body>

<div class="container">
    <!-- Print Action Bar -->
    <div class="text-center my-3 no-print">
        <button onclick="window.print();" class="btn btn-primary px-4 shadow-sm me-2">
            <i class="bi bi-printer-fill me-1"></i> Print Invoice / Save as PDF
        </button>
        <button onclick="window.close();" class="btn btn-outline-secondary px-3">
            Close Window
        </button>
    </div>

    <div class="invoice-card">
        <!-- Header -->
        <div class="d-flex justify-content-between align-items-start border-bottom pb-4 mb-4">
            <div>
                <div class="d-flex align-items-center gap-2 mb-1">
                    <span class="fs-2 fw-extrabold text-primary" style="letter-spacing:-0.5px;">UniSwap</span>
                    <span class="badge bg-light text-muted border">CAMPUS MARKETPLACE</span>
                </div>
                <div class="small text-muted">JECRC University, Jaipur</div>
                <div class="small text-muted">Vidhani, Ramchandrapura Industrial Area, Jaipur 303905</div>
            </div>
            <div class="text-end">
                <h4 class="fw-bold text-dark mb-1">HANDOVER INVOICE</h4>
                <div class="small text-muted">Order ID: <strong><?= e($order['order_number']) ?></strong></div>
                <div class="small text-muted">Invoice Ref: <strong>#INV-<?= str_pad($order['id'], 5, '0', STR_PAD_LEFT) ?></strong></div>
                <div class="small text-muted">Order Date: <?= date('M j, Y', strtotime($order['created_at'])) ?></div>
                <div class="mt-2">
                    <div class="stamp-box">
                        <i class="bi bi-patch-check-fill me-1"></i> <?= strtoupper($order['order_status']) ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Participants -->
        <div class="row g-4 mb-4">
            <div class="col-6">
                <div class="small text-muted fw-bold text-uppercase mb-2">Buyer (Student)</div>
                <div class="fw-bold text-dark"><?= e($order['buyer_name']) ?></div>
                <div class="small text-muted">Roll/ID: <?= e($order['buyer_uni_id']) ?></div>
                <div class="small text-muted"><?= e($order['buyer_course']) ?> (<?= e($order['buyer_year']) ?>)</div>
                <div class="small text-muted"><?= e($order['buyer_hostel']) ?></div>
                <div class="small text-muted"><?= e($order['buyer_email']) ?> • <?= e($order['buyer_phone']) ?></div>
            </div>

            <div class="col-6 text-end">
                <div class="small text-muted fw-bold text-uppercase mb-2">Seller (Student)</div>
                <div class="fw-bold text-dark"><?= e($order['seller_name']) ?></div>
                <div class="small text-muted">Roll/ID: <?= e($order['seller_uni_id']) ?></div>
                <div class="small text-muted"><?= e($order['seller_course']) ?> (<?= e($order['seller_year']) ?>)</div>
                <div class="small text-muted"><?= e($order['seller_hostel']) ?></div>
                <div class="small text-muted"><?= e($order['seller_email']) ?> • <?= e($order['seller_phone']) ?></div>
            </div>
        </div>

        <!-- Item Table -->
        <table class="table table-bordered mb-4">
            <thead class="table-light small">
                <tr>
                    <th>Item Description</th>
                    <th>Category</th>
                    <th>Condition</th>
                    <th>Qty</th>
                    <th class="text-end">Amount</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>
                        <strong><?= e($order['product_title']) ?></strong>
                        <div class="small text-muted">Original Purchase: Year <?= e($order['purchase_year']) ?></div>
                    </td>
                    <td class="small"><?= e($order['category_name']) ?></td>
                    <td class="small text-capitalize"><?= str_replace('_', ' ', $order['product_condition']) ?></td>
                    <td>1</td>
                    <td class="text-end fw-bold"><?= format_price($order['amount']) ?></td>
                </tr>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="4" class="text-end small">Subtotal:</td>
                    <td class="text-end fw-semibold"><?= format_price($order['amount']) ?></td>
                </tr>
                <tr>
                    <td colspan="4" class="text-end small">Platform Commission:</td>
                    <td class="text-end text-success fw-semibold">FREE (₹0.00)</td>
                </tr>
                <tr class="table-light">
                    <td colspan="4" class="text-end fw-bold">Total Transacted:</td>
                    <td class="text-end fw-extrabold text-primary fs-5"><?= format_price($order['amount']) ?></td>
                </tr>
            </tfoot>
        </table>

        <!-- Handover & Payment Details -->
        <div class="row g-3 p-3 bg-light rounded-3 mb-4 small">
            <div class="col-sm-6">
                <div><strong>Payment Method:</strong> <?= strtoupper(str_replace('_', ' ', $order['payment_method'])) ?></div>
                <div><strong>Payment Status:</strong> <?= strtoupper($order['payment_status']) ?></div>
                <?php if ($order['utr_number']): ?>
                    <div><strong>UPI UTR Ref:</strong> <?= e($order['utr_number']) ?></div>
                <?php endif; ?>
            </div>
            <div class="col-sm-6">
                <div><strong>Campus Meetup Location:</strong> <?= e($order['meetup_location']) ?></div>
                <div><strong>Scheduled Time:</strong> <?= e($order['meetup_time']) ?></div>
                <div><strong>Completed Timestamp:</strong> <?= $order['completed_at'] ? date('M j, Y g:i A', strtotime($order['completed_at'])) : 'Pending Handover' ?></div>
            </div>
        </div>

        <!-- Footer / Academic Notice -->
        <div class="border-top pt-3 text-center small text-muted">
            <p class="mb-1">
                This document serves as formal proof of peer-to-peer ownership transfer under the UniSwap student marketplace framework.
            </p>
            <p class="mb-0">
                UniSwap • BCA Final Semester Project • JECRC University, Jaipur
            </p>
        </div>
    </div>
</div>

</body>
</html>
