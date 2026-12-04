<?php
/**
 * UniSwap - Checkout & Multi-Channel Campus Payment Gateway
 * Supports: Razorpay Escrow, Seller Direct UPI QR (with UTR submission), and Cash on Meetup
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/functions.php';

require_verified_student();
$currentUser = current_user();
$db = get_db();

$productId = (int)($_GET['product_id'] ?? $_POST['product_id'] ?? 0);
if (!$productId) {
    header("Location: " . BASE_URL . "/products/browse.php");
    exit;
}

// Fetch product & seller details
$stmt = $db->prepare("
    SELECT p.*,
           c.name AS category_name,
           u.id AS seller_id, u.full_name AS seller_name, u.email AS seller_email,
           u.phone AS seller_phone, u.avatar AS seller_avatar, u.course AS seller_course,
           u.verification_status AS seller_verification, u.upi_id AS seller_upi_id,
           (SELECT image_path FROM product_images WHERE product_id = p.id ORDER BY is_primary DESC, id ASC LIMIT 1) AS image_path
    FROM products p
    JOIN categories c ON p.category_id = c.id
    JOIN users u ON p.seller_id = u.id
    WHERE p.id = ? AND p.status = 'available'
    LIMIT 1
");
$stmt->execute([$productId]);
$product = $stmt->fetch();

if (!$product) {
    $_SESSION['flash_warning'] = 'This item is no longer available for purchase or has already been reserved.';
    header("Location: " . BASE_URL . "/products/browse.php");
    exit;
}

if ((int)$product['seller_id'] === (int)$currentUser['id']) {
    $_SESSION['flash_warning'] = 'You cannot purchase your own listed item.';
    header("Location: " . BASE_URL . "/products/view.php?id=" . $productId);
    exit;
}

$sellerUpi = trim($product['seller_upi_id'] ?? '');
$hasSellerUpi = ($sellerUpi !== '');
$upiOrderRef = 'USW-' . $productId . '-' . strtoupper(substr(md5($currentUser['id'] . '-' . $productId), 0, 6));
$error = '';

// Handle Direct UPI QR or Cash on Meetup submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['payment_method'])) {
    require_csrf();

    $paymentMethod  = $_POST['payment_method']; // 'upi_qr' or 'cash_on_meetup'
    $meetupLocation = trim($_POST['meetup_location'] ?? 'Central Cafeteria');
    $meetupTime     = trim($_POST['meetup_time'] ?? 'Today at 5:00 PM');
    $utrNumber      = trim($_POST['utr_number'] ?? '');

    if (!in_array($paymentMethod, ['upi_qr', 'cash_on_meetup'], true)) {
        $error = 'Invalid payment method selected.';
    } elseif ($paymentMethod === 'upi_qr' && !$hasSellerUpi) {
        $error = 'Seller has not configured a UPI ID. Please select Razorpay Escrow or Cash on Meetup.';
    } elseif ($paymentMethod === 'upi_qr' && (empty($utrNumber) || strlen($utrNumber) < 6)) {
        $error = 'Please enter a valid UPI Transaction / UTR reference number.';
    } elseif (empty($meetupLocation) || empty($meetupTime)) {
        $error = 'Meetup location and time are required.';
    } else {
        try {
            $db->beginTransaction();

            // Atomic row lock to prevent concurrent reservations on the same product
            $lockStmt = $db->prepare("SELECT id, seller_id, title, price, status FROM products WHERE id = ? FOR UPDATE");
            $lockStmt->execute([$productId]);
            $lockedProduct = $lockStmt->fetch();

            if (!$lockedProduct || $lockedProduct['status'] !== 'available') {
                $db->rollBack();
                $error = 'This item has already been reserved or sold to another student.';
            } elseif ((int)$lockedProduct['seller_id'] === (int)$currentUser['id']) {
                $db->rollBack();
                $error = 'You cannot purchase your own listed item.';
            } else {
                $orderNumber = 'ORD-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
                $serverPrice = (float)$lockedProduct['price'];
                $now = date('Y-m-d H:i:s');

                // Insert Order
                $insOrder = $db->prepare("
                    INSERT INTO orders (
                        order_number, product_id, buyer_id, seller_id, amount,
                        payment_method, payment_status, order_status,
                        meetup_location, meetup_time, utr_number, created_at
                    ) VALUES (
                        ?, ?, ?, ?, ?,
                        ?, 'pending', 'placed',
                        ?, ?, ?, ?
                    )
                ");
                $insOrder->execute([
                    $orderNumber,
                    $productId,
                    $currentUser['id'],
                    $lockedProduct['seller_id'],
                    $serverPrice,
                    $paymentMethod,
                    $meetupLocation,
                    $meetupTime,
                    $utrNumber ?: null,
                    $now
                ]);
                $orderId = (int)$db->lastInsertId();

                // Insert Payment
                $insPay = $db->prepare("
                    INSERT INTO payments (order_id, gateway, amount, status, raw_response, created_at)
                    VALUES (?, ?, ?, 'PENDING_CONFIRMATION', ?, ?)
                ");
                $rawPayload = json_encode([
                    'method' => $paymentMethod,
                    'utr'    => $utrNumber,
                    'time'   => $now
                ]);
                $insPay->execute([$orderId, $paymentMethod, $serverPrice, $rawPayload, $now]);

                // Reserve Product atomically
                $resUpd = $db->prepare("UPDATE products SET status = 'reserved', updated_at = ? WHERE id = ? AND status = 'available'");
                $resUpd->execute([$now, $productId]);

                // Notify Seller
                create_notification(
                    (int)$lockedProduct['seller_id'],
                    'order',
                    "New reservation {$orderNumber} for '{$lockedProduct['title']}' via {$paymentMethod}. Check your sales tracker.",
                    "student/my_sales.php",
                    $db
                );

                // Notify Buyer
                create_notification(
                    (int)$currentUser['id'],
                    'order',
                    "Order {$orderNumber} placed! Meet the seller at {$meetupLocation} for item inspection.",
                    "orders/payment_success.php?order_id={$orderId}",
                    $db
                );

                $db->commit();
                log_activity($currentUser['id'], "Placed order #{$orderId} via {$paymentMethod}", $db);

                header("Location: " . BASE_URL . "/orders/payment_success.php?order_id=" . $orderId);
                exit;
            }
        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            $error = safe_error_message($e, 'Failed to place order');
        }
    }
}

$pageTitle = 'Checkout: ' . $product['title'];
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container py-5">
    <div class="row g-4">
        <!-- Left: Meetup & Payment Options -->
        <div class="col-lg-8">
            <div class="card card-uniswap border-0 shadow-sm p-4 p-md-5 mb-4">
                <div class="d-flex align-items-center gap-3 mb-4">
                    <div class="brand-icon-box" style="width:48px; height:48px; font-size:1.4rem;">
                        <i class="bi bi-bag-check-fill"></i>
                    </div>
                    <div>
                        <h3 class="fw-bold text-dark mb-0">Campus Checkout</h3>
                        <p class="text-secondary small mb-0">Select your preferred meetup spot and choose from 3 secure payment options</p>
                    </div>
                </div>

                <?php if ($error): ?>
                    <div class="alert alert-danger d-flex align-items-center gap-2 border-0 shadow-sm mb-4">
                        <i class="bi bi-exclamation-triangle-fill fs-5"></i>
                        <div><?= e($error) ?></div>
                    </div>
                <?php endif; ?>

                <!-- Step 1: Meetup Details -->
                <div class="p-3 rounded-3 mb-4" style="background:#f8fafc; border: 1.5px solid #e2e8f0;">
                    <h6 class="fw-bold text-dark mb-3 d-flex align-items-center gap-2">
                        <span class="badge bg-primary rounded-circle" style="width:24px; height:24px; display:inline-flex; align-items:center; justify-content:center;">1</span>
                        Campus Handover Details
                    </h6>

                    <div class="row g-3">
                        <div class="col-md-7">
                            <label class="form-label small fw-semibold">Designated Meetup Zone *</label>
                            <select id="checkoutMeetupLoc" class="form-select form-select-sm" required>
                                <option value="Central University Cafeteria & Food Court" selected>Central University Cafeteria & Food Court</option>
                                <option value="Central Library Plaza & Front Steps">Central Library Plaza & Front Steps</option>
                                <option value="Boys Hostel Block B Front Lawn">Boys Hostel Block B Front Lawn</option>
                                <option value="Girls Hostel Block A Reception Gate">Girls Hostel Block A Reception Gate</option>
                                <option value="Academic Block 3 Foyer">Academic Block 3 Foyer</option>
                                <option value="Custom Spot: <?= e($product['campus_location']) ?>">Seller Spot: <?= e($product['campus_location']) ?></option>
                            </select>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label small fw-semibold">Preferred Handover Time *</label>
                            <input type="text" id="checkoutMeetupTime" class="form-control form-control-sm" value="Today at 5:00 PM" placeholder="e.g. Tomorrow at 11:30 AM" required>
                        </div>
                    </div>
                </div>

                <!-- Step 2: Payment Methods Nav Tabs -->
                <div class="mb-3">
                    <h6 class="fw-bold text-dark mb-3 d-flex align-items-center gap-2">
                        <span class="badge bg-primary rounded-circle" style="width:24px; height:24px; display:inline-flex; align-items:center; justify-content:center;">2</span>
                        Choose Payment Method
                    </h6>

                    <ul class="nav nav-pills nav-fill gap-2 p-1 bg-light rounded-3 mb-4" id="paymentTabs" role="tablist" style="border: 1px solid #e2e8f0;">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active py-2 fw-semibold" id="tab-razorpay" data-bs-toggle="pill" data-bs-target="#content-razorpay" type="button" role="tab">
                                <i class="bi bi-shield-lock-fill text-primary me-1"></i> Razorpay Escrow
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link py-2 fw-semibold" id="tab-upi" data-bs-toggle="pill" data-bs-target="#content-upi" type="button" role="tab">
                                <i class="bi bi-qr-code text-teal me-1" style="color:var(--accent-600);"></i> Seller UPI QR
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link py-2 fw-semibold" id="tab-cash" data-bs-toggle="pill" data-bs-target="#content-cash" type="button" role="tab">
                                <i class="bi bi-cash-stack text-success me-1"></i> Cash on Meetup
                            </button>
                        </li>
                    </ul>

                    <div class="tab-content" id="paymentTabsContent">
                        <!-- Tab 1: Razorpay Escrow -->
                        <div class="tab-pane fade show active p-3 rounded-3 border bg-white" id="content-razorpay" role="tabpanel">
                            <div class="d-flex align-items-start gap-3 mb-3">
                                <i class="bi bi-shield-shaded fs-1 text-primary"></i>
                                <div>
                                    <h6 class="fw-bold text-dark mb-1">Campus Escrow Protection</h6>
                                    <p class="small text-secondary mb-0">
                                        Your payment is securely authorized and held in campus escrow. The seller is only paid after you inspect and accept the item in person and click <strong>"Confirm Receipt"</strong>.
                                    </p>
                                </div>
                            </div>

                            <div class="p-3 rounded-3 bg-light border mb-4 small text-secondary">
                                <div class="fw-semibold text-dark mb-1"><i class="bi bi-info-circle text-primary me-1"></i> Razorpay Test Gateway:</div>
                                Supports UPI (GPay/PhonePe), Credit/Debit Cards, NetBanking, and Wallets in sandbox simulation mode.
                            </div>

                            <button type="button" class="btn btn-primary w-100 py-3 fs-5 shadow-sm" id="payRazorpayBtn">
                                <i class="bi bi-lock-fill me-1"></i> Pay <?= format_price($product['price']) ?> via Razorpay Escrow
                            </button>
                        </div>

                        <!-- Tab 2: Seller UPI QR -->
                        <div class="tab-pane fade p-3 rounded-3 border bg-white" id="content-upi" role="tabpanel">
                            <?php if (!$hasSellerUpi): ?>
                                <div class="alert alert-warning border-0 mb-0 text-center py-4">
                                    <i class="bi bi-exclamation-circle fs-2 text-warning d-block mb-2"></i>
                                    <h6 class="fw-bold text-dark">Seller UPI ID Not Configured</h6>
                                    <p class="small text-secondary mb-0">
                                        <?= e($product['seller_name']) ?> has not added a UPI ID in their profile yet. Direct UPI QR is disabled for this item — please use <strong>Razorpay Escrow</strong> or <strong>Cash on Meetup</strong>.
                                    </p>
                                </div>
                            <?php else: ?>
                                <div class="text-center mb-3">
                                    <h6 class="fw-bold text-dark mb-1">Scan & Pay Directly to Seller</h6>
                                    <p class="small text-secondary mb-0">
                                        Seller VPA: <strong class="text-primary"><?= e($sellerUpi) ?></strong> (<?= e($product['seller_name']) ?>)
                                    </p>
                                </div>

                                <!-- Generated QR Code Container -->
                                <div class="text-center p-3 bg-light rounded-3 border mx-auto mb-3" style="max-width: 280px;">
                                    <div id="upiQrcode" class="d-flex justify-content-center p-2 bg-white rounded border"></div>
                                    <div class="small fw-bold text-dark mt-2"><?= format_price($product['price']) ?> • Ref: <?= e($upiOrderRef) ?></div>
                                    <div class="text-muted mb-2" style="font-size:0.7rem;">Scan via PhonePe, Google Pay, or Paytm</div>
                                    <a id="upiIntentLink" href="#" class="btn btn-outline-primary btn-sm py-1 px-2" style="font-size:0.75rem;">
                                        <i class="bi bi-upc-scan me-1"></i> Open in UPI App
                                    </a>
                                </div>

                                <form method="POST" action="<?= url('orders/checkout.php') ?>" id="upiForm">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="product_id" value="<?= $product['id'] ?>">
                                    <input type="hidden" name="payment_method" value="upi_qr">
                                    <input type="hidden" name="meetup_location" id="upiMeetupLoc">
                                    <input type="hidden" name="meetup_time" id="upiMeetupTime">

                                    <div class="mb-3">
                                        <label class="form-label small fw-semibold">12-Digit UPI Transaction / UTR Number *</label>
                                        <input type="text" name="utr_number" class="form-control" placeholder="e.g. 429188472911" maxlength="20" minlength="6" required>
                                        <div class="form-text small" style="font-size:0.75rem;">Found in your UPI app payment receipt after completing transfer. Seller will verify receipt on their sales tracker.</div>
                                    </div>

                                    <button type="submit" class="btn btn-accent w-100 py-3 fs-5 shadow-sm">
                                        <i class="bi bi-check2-circle me-1"></i> Submit UTR & Reserve Item
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>

                        <!-- Tab 3: Cash on Meetup -->
                        <div class="tab-pane fade p-3 rounded-3 border bg-white" id="content-cash" role="tabpanel">
                            <div class="d-flex align-items-start gap-3 mb-3">
                                <i class="bi bi-cash-stack fs-1 text-success"></i>
                                <div>
                                    <h6 class="fw-bold text-dark mb-1">Pay Cash in Person</h6>
                                    <p class="small text-secondary mb-0">
                                        Reserve the item immediately on UniSwap. You will meet <?= e($product['seller_name']) ?> at the selected campus spot, inspect the item thoroughly, and hand over cash in person.
                                    </p>
                                </div>
                            </div>

                            <form method="POST" action="<?= url('orders/checkout.php') ?>" id="cashForm">
                                <?= csrf_field() ?>
                                <input type="hidden" name="product_id" value="<?= $product['id'] ?>">
                                <input type="hidden" name="payment_method" value="cash_on_meetup">
                                <input type="hidden" name="meetup_location" id="cashMeetupLoc">
                                <input type="hidden" name="meetup_time" id="cashMeetupTime">

                                <div class="alert alert-warning border-0 small mb-4">
                                    <i class="bi bi-shield-exclamation me-1"></i>
                                    Please keep exact change ready (<?= format_price($product['price']) ?>). Both buyer and seller will confirm handover in their dashboard.
                                </div>

                                <button type="submit" class="btn btn-success w-100 py-3 fs-5 shadow-sm">
                                    <i class="bi bi-hand-thumbs-up-fill me-1"></i> Confirm Reservation & Pay Cash
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Right: Order Summary Sidebar -->
        <div class="col-lg-4">
            <div class="sticky-top" style="top: 85px;">
                <div class="card card-uniswap border-0 shadow-sm p-4 mb-3">
                    <h5 class="fw-bold text-dark mb-3">Order Summary</h5>

                    <!-- Item Snapshot -->
                    <div class="d-flex gap-3 mb-3 border-bottom pb-3">
                        <img src="<?= asset($product['image_path'] ?: 'assets/img/demo/cycle_1.jpg') ?>" class="rounded-3 border" width="72" height="72" style="object-fit:cover;" alt="Item photo">
                        <div>
                            <h6 class="fw-bold text-dark mb-1 text-truncate" style="max-width:200px;"><?= e($product['title']) ?></h6>
                            <div class="small text-muted mb-1"><?= e($product['category_name']) ?></div>
                            <span class="badge bg-light text-dark border small text-capitalize"><?= str_replace('_', ' ', $product['condition']) ?></span>
                        </div>
                    </div>

                    <!-- Price Breakdown -->
                    <div class="d-flex justify-content-between align-items-center mb-2 small text-secondary">
                        <span>Item Price:</span>
                        <span class="fw-semibold text-dark"><?= format_price($product['price']) ?></span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center mb-2 small text-secondary">
                        <span>Campus Platform Fee:</span>
                        <span class="text-success fw-bold">FREE (₹0)</span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center mb-3 small text-secondary">
                        <span>Escrow Handling:</span>
                        <span class="text-success fw-bold">FREE (₹0)</span>
                    </div>

                    <div class="d-flex justify-content-between align-items-center border-top pt-3 mb-4">
                        <span class="fw-bold text-dark fs-5">Total Payable:</span>
                        <span class="fs-4 fw-extrabold text-primary"><?= format_price($product['price']) ?></span>
                    </div>

                    <!-- Seller Bio -->
                    <div class="p-3 bg-light rounded-3 small">
                        <div class="text-muted mb-1" style="font-size:0.7rem;">SELLER INFORMATION</div>
                        <div class="fw-bold text-dark"><?= e($product['seller_name']) ?></div>
                        <div class="text-muted"><?= e($product['seller_course']) ?> • JECRC Student</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Razorpay Checkout Script and QR Generator -->
<script src="https://checkout.razorpay.com/v1/checkout.js"></script>
<script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const locInput = document.getElementById('checkoutMeetupLoc');
    const timeInput = document.getElementById('checkoutMeetupTime');

    const upiLoc = document.getElementById('upiMeetupLoc');
    const upiTime = document.getElementById('upiMeetupTime');
    const cashLoc = document.getElementById('cashMeetupLoc');
    const cashTime = document.getElementById('cashMeetupTime');

    function syncMeetupInputs() {
        if (upiLoc) upiLoc.value = locInput.value;
        if (upiTime) upiTime.value = timeInput.value;
        if (cashLoc) cashLoc.value = locInput.value;
        if (cashTime) cashTime.value = timeInput.value;
    }
    syncMeetupInputs();
    locInput.addEventListener('change', syncMeetupInputs);
    timeInput.addEventListener('input', syncMeetupInputs);

    <?php if ($hasSellerUpi): ?>
    // Generate Client-Side UPI QR Code & Intent Link
    const upiUri = `upi://pay?pa=<?= urlencode($sellerUpi) ?>&pn=<?= urlencode($product['seller_name']) ?>&am=<?= number_format((float)$product['price'], 2, '.', '') ?>&cu=INR&tn=<?= urlencode($upiOrderRef) ?>`;
    const qrContainer = document.getElementById('upiQrcode');
    const upiIntentLink = document.getElementById('upiIntentLink');
    if (upiIntentLink) {
        upiIntentLink.href = upiUri;
    }
    if (qrContainer && window.QRCode) {
        new QRCode(qrContainer, {
            text: upiUri,
            width: 180,
            height: 180,
            colorDark: "#1e1b4b",
            colorLight: "#ffffff",
            correctLevel: QRCode.CorrectLevel.M
        });
    }
    <?php endif; ?>

    async function releaseCancelledOrFailedOrder(internalOrderId, actionType) {
        await UniSwap.fetch(`${window.UNISWAP_BASE_URL}/api/razorpay_verify.php`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({
                action: actionType,
                internal_order_id: internalOrderId
            })
        });
    }

    // Razorpay Online Payment Flow
    const payBtn = document.getElementById('payRazorpayBtn');
    payBtn.addEventListener('click', async function () {
        payBtn.disabled = true;
        payBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span> Initializing Gateway...';

        const res = await UniSwap.fetch(`${window.UNISWAP_BASE_URL}/api/razorpay_order.php`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({
                product_id: <?= $product['id'] ?>,
                meetup_location: locInput.value,
                meetup_time: timeInput.value
            })
        });

        if (!res.success) {
            payBtn.disabled = false;
            payBtn.innerHTML = '<i class="bi bi-lock-fill me-1"></i> Pay <?= format_price($product['price']) ?> via Razorpay Escrow';
            UniSwap.toast(res.message || 'Payment initiation failed.', 'danger');
            return;
        }

        const orderData = res;

        const resetPayBtn = () => {
            payBtn.disabled = false;
            payBtn.innerHTML = '<i class="bi bi-lock-fill me-1"></i> Pay <?= format_price($product['price']) ?> via Razorpay Escrow';
        };

        // In local demo test mode (placeholder Razorpay key), run interactive Test Card / UPI Checkout modal with genuine server HMAC verification
        if (orderData.is_demo_key) {
            UniSwap.confirm(
                'Razorpay Test Mode (Escrow)',
                `Authorize test payment of <?= format_price($product['price']) ?> for order #${orderData.order_number} (Test Card / UPI)?`,
                async function () {
                    const verifyRes = await UniSwap.fetch(`${window.UNISWAP_BASE_URL}/api/razorpay_verify.php`, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                        body: new URLSearchParams({
                            internal_order_id: orderData.internal_order_id,
                            razorpay_order_id: orderData.order_id,
                            razorpay_payment_id: orderData.demo_payment_id,
                            razorpay_signature: orderData.demo_signature
                        })
                    });
                    if (verifyRes.success) {
                        window.location.href = verifyRes.redirect_url;
                    } else {
                        resetPayBtn();
                        UniSwap.toast(verifyRes.message || 'Payment verification failed.', 'danger');
                    }
                }
            );
            const confirmModalEl = document.getElementById('uniswap-confirm-modal');
            if (confirmModalEl) {
                const onHide = async () => {
                    confirmModalEl.removeEventListener('hidden.bs.modal', onHide);
                    // Only release if user clicked Cancel / closed without confirming
                    if (!confirmModalEl.dataset.confirmed) {
                        await releaseCancelledOrFailedOrder(orderData.internal_order_id, 'cancel');
                        resetPayBtn();
                    }
                    delete confirmModalEl.dataset.confirmed;
                };
                const confirmBtn = document.getElementById('confirm-modal-btn');
                if (confirmBtn) {
                    confirmBtn.addEventListener('click', () => {
                        confirmModalEl.dataset.confirmed = '1';
                    }, { once: true });
                }
                confirmModalEl.addEventListener('hidden.bs.modal', onHide);
            }
            return;
        }

        const options = {
            key: orderData.key_id,
            amount: orderData.amount,
            currency: orderData.currency,
            name: "UniSwap Campus Marketplace",
            description: orderData.product_title,
            order_id: orderData.order_id,
            prefill: {
                name: orderData.customer.name,
                email: orderData.customer.email,
                contact: orderData.customer.phone
            },
            theme: { color: "#4f46e5" },
            handler: async function (response) {
                const verifyRes = await UniSwap.fetch(`${window.UNISWAP_BASE_URL}/api/razorpay_verify.php`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: new URLSearchParams({
                        internal_order_id: orderData.internal_order_id,
                        razorpay_order_id: response.razorpay_order_id,
                        razorpay_payment_id: response.razorpay_payment_id,
                        razorpay_signature: response.razorpay_signature
                    })
                });

                if (verifyRes.success) {
                    window.location.href = verifyRes.redirect_url;
                } else {
                    resetPayBtn();
                    UniSwap.toast(verifyRes.message || 'Payment verification failed.', 'danger');
                }
            },
            modal: {
                ondismiss: async function () {
                    await releaseCancelledOrFailedOrder(orderData.internal_order_id, 'cancel');
                    resetPayBtn();
                    UniSwap.toast('Payment cancelled. Item reservation released.', 'info');
                }
            }
        };

        try {
            const rzp = new Razorpay(options);
            rzp.on('payment.failed', async function (response) {
                await releaseCancelledOrFailedOrder(orderData.internal_order_id, 'failed');
                resetPayBtn();
                UniSwap.toast('Payment failed: ' + response.error.description, 'danger');
            });
            rzp.open();
        } catch (err) {
            await releaseCancelledOrFailedOrder(orderData.internal_order_id, 'failed');
            resetPayBtn();
            UniSwap.toast('Could not open Razorpay Checkout.', 'danger');
        }
    });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
