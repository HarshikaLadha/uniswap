<?php
/**
 * UniSwap - Admin Product Moderation & Purchase Proof Verification
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/price_engine.php';

require_admin();
$currentUser = current_user();
$db = get_db();

// Handle Actions (Remove listing, restore listing, verify proof)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    require_csrf();
    $action    = $_POST['action'];
    $productId = (int)($_POST['product_id'] ?? 0);

    if ($action === 'remove_listing' && $productId > 0) {
        $db->prepare("UPDATE products SET status = 'removed', updated_at = ? WHERE id = ?")->execute([date('Y-m-d H:i:s'), $productId]);
        log_activity($currentUser['id'], "Admin removed product #{$productId}", $db);
        $_SESSION['flash_success'] = "Listing #{$productId} marked as removed.";
        header("Location: " . BASE_URL . "/admin/products.php");
        exit;
    } elseif ($action === 'restore_listing' && $productId > 0) {
        $db->prepare("UPDATE products SET status = 'available', updated_at = ? WHERE id = ?")->execute([date('Y-m-d H:i:s'), $productId]);
        log_activity($currentUser['id'], "Admin restored product #{$productId}", $db);
        $_SESSION['flash_success'] = "Listing #{$productId} restored to available status.";
        header("Location: " . BASE_URL . "/admin/products.php");
        exit;
    } elseif ($action === 'verify_proof' && $productId > 0) {
        $proofId = (int)($_POST['proof_id'] ?? 0);
        $approve = !empty($_POST['approve']);
        $adminNote = trim($_POST['admin_note'] ?? '');

        if ($proofId > 0) {
            $now = date('Y-m-d H:i:s');
            $db->prepare("
                UPDATE purchase_proofs
                SET verified_by_admin = ?, admin_note = ?, reviewed_by = ?, reviewed_at = ?
                WHERE id = ? AND product_id = ?
            ")->execute([$approve ? 1 : 0, $adminNote, $currentUser['id'], $now, $proofId, $productId]);

            // Update product original_price_status
            $origStatus = $approve ? 'verified' : 'unverified';
            $db->prepare("UPDATE products SET original_price_status = ? WHERE id = ?")->execute([$origStatus, $productId]);

            // Fetch product and seller to dispatch notification
            $pStmt = $db->prepare("SELECT seller_id, title FROM products WHERE id = ?");
            $pStmt->execute([$productId]);
            $prod = $pStmt->fetch();

            if ($prod) {
                $statusText = $approve ? 'verified' : 'rejected';
                $noteText = $adminNote ? " Note: {$adminNote}" : "";
                $notifMsg = "Your purchase proof for '{$prod['title']}' was {$statusText} by campus administration.{$noteText}";
                add_notification($prod['seller_id'], 'proof_reviewed', $notifMsg, 'products/view.php?id=' . $productId, $db);
            }

            log_activity($currentUser['id'], "Admin " . ($approve ? 'verified' : 'rejected') . " proof #{$proofId} for product #{$productId}", $db);
            $_SESSION['flash_success'] = "Purchase proof marked as " . ($approve ? 'Verified' : 'Rejected') . " and seller notified.";
            header("Location: " . BASE_URL . "/admin/products.php");
            exit;
        }
    }
}

$search   = trim($_GET['search'] ?? '');
$status   = trim($_GET['status'] ?? 'all');
$category = trim($_GET['category'] ?? 'all');

$where = ["1=1"];
$params = [];

if (!empty($search)) {
    $where[] = "(p.title LIKE ? OR u.full_name LIKE ?)";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
}

if ($status !== 'all') {
    $where[] = "p.status = ?";
    $params[] = $status;
}

if ($category !== 'all') {
    $where[] = "c.slug = ?";
    $params[] = $category;
}

$whereSql = implode(' AND ', $where);
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;
$offset = ($page - 1) * $perPage;

$countStmt = $db->prepare("
    SELECT COUNT(*)
    FROM products p
    JOIN categories c ON p.category_id = c.id
    JOIN users u ON p.seller_id = u.id
    WHERE {$whereSql}
");
$countStmt->execute($params);
$totalRows = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $perPage));

$stmt = $db->prepare("
    SELECT p.*,
           c.name AS category_name, c.slug AS category_slug,
           u.full_name AS seller_name, u.email AS seller_email,
           (SELECT image_path FROM product_images WHERE product_id = p.id ORDER BY is_primary DESC, id ASC LIMIT 1) AS image_path,
           proof.id AS proof_id, proof.file_path AS proof_file, proof.proof_type, proof.verified_by_admin AS proof_verified
    FROM products p
    JOIN categories c ON p.category_id = c.id
    JOIN users u ON p.seller_id = u.id
    LEFT JOIN purchase_proofs proof ON proof.product_id = p.id
    WHERE {$whereSql}
    ORDER BY p.id DESC
    LIMIT {$perPage} OFFSET {$offset}
");
$stmt->execute($params);
$products = $stmt->fetchAll();

$flaggedCount = 0;
$historyStmt = $db->prepare("
    SELECT h.sale_price, h.source, h.recorded_at,
           seller.full_name AS from_name, buyer.full_name AS to_name
    FROM product_history h
    LEFT JOIN users seller ON h.from_user_id = seller.id
    LEFT JOIN users buyer ON h.to_user_id = buyer.id
    WHERE h.product_id = ?
    ORDER BY h.recorded_at DESC
");
foreach ($products as &$prodItem) {
    $prodItem['mismatch'] = PriceEngine::checkPriceMismatch((float)$prodItem['claimed_original_price'], (int)$prodItem['id'], $db);
    if ($prodItem['mismatch']['mismatch']) {
        $flaggedCount++;
    }
    $historyStmt->execute([(int)$prodItem['id']]);
    $prodItem['history'] = $historyStmt->fetchAll();
}
unset($prodItem);

// Categories for filter
$categories = $db->query("SELECT id, name, slug FROM categories ORDER BY name ASC")->fetchAll();

$pageTitle = 'Product Moderation';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container-xl py-4">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h3 class="fw-bold text-dark mb-0">Campus Listings Moderation</h3>
            <p class="text-secondary small mb-0">Inspect product descriptions, manage inappropriate items, and verify purchase proofs</p>
        </div>
        <a href="<?= url('admin/dashboard.php') ?>" class="btn btn-outline-secondary btn-sm">
            Dashboard
        </a>
    </div>

    <?php if ($flaggedCount > 0): ?>
        <div class="alert alert-danger d-flex align-items-center gap-3 mb-4 shadow-sm border-danger">
            <i class="bi bi-flag-fill fs-3 text-danger"></i>
            <div>
                <strong><?= $flaggedCount ?> listing(s) flagged for Price Mismatch!</strong>
                <div class="small">The seller's claimed original price exceeds the item's highest verified historical campus transaction by more than 30%.</div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Filter Card -->
    <div class="card card-uniswap border-0 shadow-sm p-3 mb-4">
        <form method="GET" action="<?= url('admin/products.php') ?>" class="row g-2 align-items-center">
            <div class="col-md-5">
                <input type="text" name="search" class="form-control form-control-sm" placeholder="Search by title or seller..." value="<?= e($search) ?>">
            </div>
            <div class="col-md-3">
                <select name="status" class="form-select form-select-sm">
                    <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>All Statuses</option>
                    <option value="available" <?= $status === 'available' ? 'selected' : '' ?>>Available</option>
                    <option value="reserved" <?= $status === 'reserved' ? 'selected' : '' ?>>Reserved</option>
                    <option value="sold" <?= $status === 'sold' ? 'selected' : '' ?>>Sold</option>
                    <option value="removed" <?= $status === 'removed' ? 'selected' : '' ?>>Removed</option>
                </select>
            </div>
            <div class="col-md-2">
                <select name="category" class="form-select form-select-sm">
                    <option value="all">All Categories</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= e($cat['slug']) ?>" <?= $category === $cat['slug'] ? 'selected' : '' ?>><?= e($cat['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm w-100">Filter</button>
                <a href="<?= url('admin/products.php') ?>" class="btn btn-light border btn-sm">Reset</a>
            </div>
        </form>
    </div>

    <!-- Listings Table -->
    <div class="card card-uniswap border-0 shadow-sm p-4">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th>Item Details</th>
                        <th>Category</th>
                        <th>Seller</th>
                        <th>Asking Price</th>
                        <th>Original Claim</th>
                        <th>Purchase Proof</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($products as $p): ?>
                        <tr>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <img src="<?= asset($p['image_path'] ?: 'assets/img/demo/cycle_1.jpg') ?>" class="rounded-2 border" width="44" height="44" style="object-fit:cover;" alt="<?= e($p['title']) ?>" loading="lazy">
                                    <div>
                                        <a href="<?= url('products/view.php?id=' . $p['id']) ?>" class="fw-semibold text-dark text-decoration-none text-truncate d-block" style="max-width:220px;">
                                            <?= e($p['title']) ?>
                                        </a>
                                        <span class="text-muted" style="font-size:0.75rem;">Yr <?= e($p['purchase_year']) ?> • <?= e($p['campus_location']) ?></span>
                                    </div>
                                </div>
                            </td>
                            <td><?= e($p['category_name']) ?></td>
                            <td>
                                <div class="fw-semibold text-dark"><?= e($p['seller_name']) ?></div>
                                <div class="text-muted" style="font-size:0.75rem;"><?= e($p['seller_email']) ?></div>
                            </td>
                            <td class="fw-bold text-primary fs-6"><?= format_price($p['price']) ?></td>
                            <td>
                                <div><?= format_price($p['claimed_original_price']) ?></div>
                                <span class="badge <?= $p['original_price_status'] === 'verified' ? 'bg-success' : 'bg-light text-muted border' ?>" style="font-size:0.65rem;">
                                    <?= ucfirst($p['original_price_status']) ?>
                                </span>
                                <?php if ($p['mismatch']['mismatch']): ?>
                                    <div class="mt-1">
                                        <span class="badge bg-danger text-white d-inline-flex align-items-center gap-1 shadow-sm" style="font-size:0.65rem;" title="<?= e($p['mismatch']['message']) ?>">
                                            <i class="bi bi-flag-fill"></i> Flagged: Mismatch (&gt;30%)
                                        </span>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($p['proof_id']): ?>
                                    <div class="d-flex align-items-center gap-1">
                                        <a href="<?= url('serve_file.php?type=proof&id=' . $p['proof_id']) ?>" target="_blank" class="btn btn-sm btn-light border py-1 px-2" title="View Document">
                                            <i class="bi bi-file-earmark-pdf text-danger"></i> <?= ucfirst($p['proof_type']) ?>
                                        </a>
                                        <button type="button" class="btn btn-sm <?= $p['proof_verified'] ? 'btn-success' : 'btn-outline-primary' ?> py-1 px-2"
                                                onclick='openProofModal(<?= (int)$p['id'] ?>, <?= (int)$p['proof_id'] ?>, <?= json_encode($p['title']) ?>, <?= json_encode($p['seller_name']) ?>, <?= json_encode($p['proof_type']) ?>, <?= (int)$p['proof_verified'] ?>, <?= json_encode(url('serve_file.php?type=proof&id=' . $p['proof_id'])) ?>)'
                                                title="Audit & Verify Purchase Document">
                                            <i class="bi bi-<?= $p['proof_verified'] ? 'patch-check-fill' : 'file-earmark-check' ?>"></i> Review
                                        </button>
                                    </div>
                                <?php else: ?>
                                    <span class="text-muted" style="font-size:0.75rem;">None</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge <?= $p['status'] === 'available' ? 'bg-success' : ($p['status'] === 'reserved' ? 'bg-warning text-dark' : ($p['status'] === 'sold' ? 'bg-secondary' : 'bg-danger')) ?> text-capitalize">
                                    <?= e($p['status']) ?>
                                </span>
                            </td>
                            <td class="text-end">
                                <div class="btn-group btn-group-sm">
                                    <button type="button" class="btn btn-light border py-1 text-info" title="View Product History"
                                            onclick='openHistoryModal(<?= json_encode($p['title']) ?>, <?= json_encode($p['history']) ?>)'>
                                        <i class="bi bi-clock-history"></i>
                                    </button>
                                    <a href="<?= url('products/view.php?id=' . $p['id']) ?>" class="btn btn-light border py-1" title="View Listing">
                                        <i class="bi bi-eye"></i>
                                    </a>
                                    <a href="<?= url('products/edit.php?id=' . $p['id']) ?>" class="btn btn-light border py-1" title="Edit Listing">
                                        <i class="bi bi-pencil"></i>
                                    </a>
                                    <?php if ($p['status'] !== 'removed'): ?>
                                        <form method="POST" action="<?= url('admin/products.php') ?>" class="d-inline" data-confirm="Remove listing #<?= (int)$p['id'] ?> from marketplace?">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="remove_listing">
                                            <input type="hidden" name="product_id" value="<?= $p['id'] ?>">
                                            <button type="submit" class="btn btn-light border py-1 text-danger" title="Remove Listing">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <form method="POST" action="<?= url('admin/products.php') ?>" class="d-inline">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="restore_listing">
                                            <input type="hidden" name="product_id" value="<?= $p['id'] ?>">
                                            <button type="submit" class="btn btn-light border py-1 text-success" title="Restore Listing">
                                                <i class="bi bi-arrow-counterclockwise"></i>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= render_pagination($page, $totalPages, $_GET) ?>
    </div>
</div>

<!-- Modal: Purchase Proof Audit & Verification -->
<div class="modal fade" id="proofAuditModal" tabindex="-1" aria-labelledby="proofAuditModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="<?= url('admin/products.php') ?>" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="verify_proof">
            <input type="hidden" name="product_id" id="modal_product_id">
            <input type="hidden" name="proof_id" id="modal_proof_id">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="proofAuditModalLabel">Audit Purchase Document</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3 p-3 bg-light rounded">
                    <div class="fw-bold text-dark" id="modal_product_title"></div>
                    <small class="text-secondary d-block">Seller: <span id="modal_seller_name" class="fw-semibold text-dark"></span></small>
                    <small class="text-secondary d-block">Document Type: <span id="modal_proof_type" class="badge bg-secondary-subtle text-secondary border"></span></small>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-semibold">View Uploaded File</label>
                    <div>
                        <a href="#" id="modal_file_link" target="_blank" class="btn btn-outline-primary btn-sm">
                            <i class="bi bi-box-arrow-up-right me-1"></i> Open Document in Secure Viewer
                        </a>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-semibold">Verification Decision</label>
                    <select name="approve" id="modal_decision_select" class="form-select">
                        <option value="1">Approve & Verify (Grants "Verified price" badge & 100% trust)</option>
                        <option value="0">Reject Proof (Sets status to Unverified)</option>
                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-semibold">Administrative Note</label>
                    <textarea name="admin_note" rows="2" class="form-control" placeholder="e.g. Valid store invoice confirmed, or blurry document..."></textarea>
                    <small class="text-muted">This note will be communicated to the student seller.</small>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Proof Decision</button>
            </div>
        </form>
    </div>
</div>

<script>
function openProofModal(prodId, proofId, prodTitle, sellerName, proofType, isVerified, fileUrl) {
    document.getElementById('modal_product_id').value = prodId;
    document.getElementById('modal_proof_id').value = proofId;
    document.getElementById('modal_product_title').textContent = prodTitle;
    document.getElementById('modal_seller_name').textContent = sellerName;
    document.getElementById('modal_proof_type').textContent = proofType.toUpperCase();
    document.getElementById('modal_file_link').href = fileUrl;
    document.getElementById('modal_decision_select').value = isVerified ? "1" : "1";
    new bootstrap.Modal(document.getElementById('proofAuditModal')).show();
}

function openHistoryModal(title, rows) {
    const esc = window.UniSwap ? UniSwap.escapeHtml : (s => String(s ?? ''));
    document.getElementById('historyModalTitle').textContent = title;
    const body = document.getElementById('historyModalBody');
    if (!rows || rows.length === 0) {
        body.innerHTML = '<div class="text-muted small py-3 text-center">No ownership or sale history recorded for this listing yet.</div>';
    } else {
        body.innerHTML = '<div class="list-group list-group-flush small">' + rows.map(r => `
            <div class="list-group-item px-0">
                <div class="d-flex justify-content-between">
                    <strong>₹${Number(r.sale_price).toLocaleString('en-IN')}</strong>
                    <span class="badge bg-light text-dark border">${esc(r.source)}</span>
                </div>
                <div class="text-muted">From: ${esc(r.from_name || 'External')} → To: ${esc(r.to_name || 'Unknown')}</div>
                <div class="text-muted" style="font-size:0.7rem;">${esc(r.recorded_at)}</div>
            </div>
        `).join('') + '</div>';
    }
    new bootstrap.Modal(document.getElementById('productHistoryModal')).show();
}
</script>

<!-- Modal: Product History -->
<div class="modal fade" id="productHistoryModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">History: <span id="historyModalTitle"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="historyModalBody"></div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
