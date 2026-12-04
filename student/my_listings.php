<?php
/**
 * UniSwap - My Campus Listings
 * Manage, edit, mark sold/reserved, and relist items with historical ownership carry-over
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/functions.php';

require_login();
$currentUser = current_user();
$db = get_db();
$userId = (int)$currentUser['id'];

$tab = $_GET['status'] ?? 'all';

// Handle Status Updates (mark sold, reserved, available)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    require_csrf();
    $productId = (int)($_POST['product_id'] ?? 0);
    $newStatus = $_POST['new_status'] ?? '';

    if ($productId && in_array($newStatus, ['available', 'reserved', 'sold'], true)) {
        $upd = $db->prepare("UPDATE products SET status = ?, updated_at = ? WHERE id = ? AND seller_id = ?");
        $upd->execute([$newStatus, date('Y-m-d H:i:s'), $productId, $userId]);
        $_SESSION['flash_success'] = "Listing status changed to " . ucfirst($newStatus) . ".";
        header("Location: " . BASE_URL . "/student/my_listings.php?status=" . urlencode($tab));
        exit;
    }
}

// Fetch listings
$sql = "
    SELECT p.*,
           c.name AS category_name,
           (SELECT image_path FROM product_images WHERE product_id = p.id ORDER BY is_primary DESC, id ASC LIMIT 1) AS image_path
    FROM products p
    JOIN categories c ON p.category_id = c.id
    WHERE p.seller_id = ? AND p.status != 'removed'
";

if (in_array($tab, ['available', 'reserved', 'sold'], true)) {
    $sql .= " AND p.status = '{$tab}'";
}

$sql .= " ORDER BY p.id DESC";
$stmt = $db->prepare($sql);
$stmt->execute([$userId]);
$listings = $stmt->fetchAll();

$pageTitle = 'My Listings';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container py-4">
    <!-- Header -->
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h3 class="fw-bold text-dark mb-1">My Campus Listings</h3>
            <p class="text-secondary small mb-0">Track and manage gear you have posted on UniSwap</p>
        </div>
        <a href="<?= url('products/create.php') ?>" class="btn btn-primary btn-sm px-3 shadow-sm">
            <i class="bi bi-plus-circle me-1"></i> Post New Listing
        </a>
    </div>

    <!-- Status Tabs -->
    <ul class="nav nav-pills mb-4 gap-2">
        <li class="nav-item">
            <a class="nav-link <?= $tab === 'all' ? 'active' : 'bg-light border text-dark' ?> small" href="<?= url('student/my_listings.php?status=all') ?>">All Items</a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $tab === 'available' ? 'active' : 'bg-light border text-dark' ?> small" href="<?= url('student/my_listings.php?status=available') ?>">Available for Sale</a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $tab === 'reserved' ? 'active' : 'bg-light border text-dark' ?> small" href="<?= url('student/my_listings.php?status=reserved') ?>">Reserved</a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $tab === 'sold' ? 'active' : 'bg-light border text-dark' ?> small" href="<?= url('student/my_listings.php?status=sold') ?>">Sold</a>
        </li>
    </ul>

    <!-- Listings Table Card -->
    <div class="card card-uniswap border-0 shadow-sm p-4">
        <?php if (!empty($listings)): ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light small">
                        <tr>
                            <th>Item Details</th>
                            <th>Category</th>
                            <th>Asking Price</th>
                            <th>Original Price</th>
                            <th>Status</th>
                            <th>Views</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($listings as $item): ?>
                            <tr>
                                <td>
                                    <div class="d-flex align-items-center gap-3">
                                        <img src="<?= asset($item['image_path'] ?: 'assets/img/demo/cycle_1.jpg') ?>" class="rounded-3 border" width="54" height="54" style="object-fit:cover;" alt="<?= e($item['title']) ?>" loading="lazy">
                                        <div>
                                            <h6 class="fw-bold text-dark mb-0 text-truncate" style="max-width:260px;">
                                                <a href="<?= url('products/view.php?id=' . $item['id']) ?>" class="text-dark text-decoration-none">
                                                    <?= e($item['title']) ?>
                                                </a>
                                            </h6>
                                            <div class="small text-muted mt-1">
                                                <i class="bi bi-geo-alt"></i> <?= e($item['campus_location']) ?> • <?= time_ago($item['created_at']) ?>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td class="small"><?= e($item['category_name']) ?></td>
                                <td class="fw-bold text-primary fs-6"><?= format_price($item['price']) ?></td>
                                <td class="small text-muted"><?= format_price($item['claimed_original_price']) ?></td>
                                <td>
                                    <span class="badge <?= $item['status'] === 'available' ? 'bg-success' : ($item['status'] === 'reserved' ? 'bg-warning text-dark' : 'bg-secondary') ?> text-capitalize">
                                        <?= e($item['status']) ?>
                                    </span>
                                </td>
                                <td class="small text-muted"><?= (int)$item['views'] ?></td>
                                <td class="text-end">
                                    <div class="btn-group btn-group-sm">
                                        <a href="<?= url('products/view.php?id=' . $item['id']) ?>" class="btn btn-light border" title="View Listing"><i class="bi bi-eye"></i></a>
                                        <a href="<?= url('products/edit.php?id=' . $item['id']) ?>" class="btn btn-light border" title="Edit Listing"><i class="bi bi-pencil"></i></a>

                                        <!-- Quick Status Dropdown -->
                                        <button type="button" class="btn btn-light border dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" aria-expanded="false">
                                            <span class="visually-hidden">Toggle Status</span>
                                        </button>
                                        <ul class="dropdown-menu dropdown-menu-end shadow-sm small">
                                            <?php if ($item['status'] !== 'available'): ?>
                                                <li>
                                                    <form method="POST" action="<?= url('student/my_listings.php') ?>">
                                                        <?= csrf_field() ?>
                                                        <input type="hidden" name="product_id" value="<?= $item['id'] ?>">
                                                        <input type="hidden" name="action" value="update_status">
                                                        <input type="hidden" name="new_status" value="available">
                                                        <button type="submit" class="dropdown-item text-success"><i class="bi bi-check2 me-1"></i> Mark as Available</button>
                                                    </form>
                                                </li>
                                            <?php endif; ?>

                                            <?php if ($item['status'] !== 'reserved'): ?>
                                                <li>
                                                    <form method="POST" action="<?= url('student/my_listings.php') ?>">
                                                        <?= csrf_field() ?>
                                                        <input type="hidden" name="product_id" value="<?= $item['id'] ?>">
                                                        <input type="hidden" name="action" value="update_status">
                                                        <input type="hidden" name="new_status" value="reserved">
                                                        <button type="submit" class="dropdown-item text-warning"><i class="bi bi-hourglass me-1"></i> Mark as Reserved</button>
                                                    </form>
                                                </li>
                                            <?php endif; ?>

                                            <?php if ($item['status'] !== 'sold'): ?>
                                                <li>
                                                    <form method="POST" action="<?= url('student/my_listings.php') ?>">
                                                        <?= csrf_field() ?>
                                                        <input type="hidden" name="product_id" value="<?= $item['id'] ?>">
                                                        <input type="hidden" name="action" value="update_status">
                                                        <input type="hidden" name="new_status" value="sold">
                                                        <button type="submit" class="dropdown-item text-secondary"><i class="bi bi-bag-check me-1"></i> Mark as Sold</button>
                                                    </form>
                                                </li>
                                            <?php endif; ?>

                                            <li><hr class="dropdown-divider"></li>
                                            <li>
                                                <form method="POST" action="<?= url('products/delete.php') ?>" data-confirm="Permanently remove this listing?">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="product_id" value="<?= $item['id'] ?>">
                                                    <button type="submit" class="dropdown-item text-danger"><i class="bi bi-trash3 me-1"></i> Delete Listing</button>
                                                </form>
                                            </li>
                                        </ul>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="text-center py-5">
                <i class="bi bi-tag text-muted" style="font-size: 3.5rem;"></i>
                <h5 class="fw-bold text-dark mt-3">No listings in this category</h5>
                <p class="text-secondary small mb-3">You don't have any items under this status tab.</p>
                <a href="<?= url('products/create.php') ?>" class="btn btn-primary btn-sm">
                    Post a Listing Now
                </a>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
