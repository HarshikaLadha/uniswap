<?php
/**
 * UniSwap - Admin User Management & CSV Export
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/functions.php';

require_admin();
$currentUser = current_user();
$db = get_db();

// Handle CSV Export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $stmt = $db->query("
        SELECT id, full_name, email, phone, role, university_id_no, course, year, hostel_or_area,
               city, email_verified, verification_status, is_blocked, created_at
        FROM users
        ORDER BY id ASC
    ");
    $users = $stmt->fetchAll();

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=uniswap_students_' . date('Ymd_His') . '.csv');

    $output = fopen('php://output', 'w');
    fputcsv($output, ['User ID', 'Full Name', 'Email', 'Phone', 'Role', 'University ID No', 'Course', 'Year', 'Hostel/Area', 'City', 'Email Verified', 'Verification Status', 'Blocked', 'Registered At']);

    foreach ($users as $u) {
        fputcsv($output, [
            $u['id'],
            csv_safe_cell($u['full_name']),
            csv_safe_cell($u['email']),
            csv_safe_cell($u['phone']),
            csv_safe_cell($u['role']),
            csv_safe_cell($u['university_id_no']),
            csv_safe_cell($u['course']),
            csv_safe_cell($u['year']),
            csv_safe_cell($u['hostel_or_area']),
            csv_safe_cell($u['city']),
            $u['email_verified'] ? 'Yes' : 'No',
            csv_safe_cell($u['verification_status']),
            $u['is_blocked'] ? 'Yes' : 'No',
            $u['created_at']
        ]);
    }
    fclose($output);
    log_activity($currentUser['id'], "Admin exported users CSV", $db);
    exit;
}

// Handle Block/Unblock toggle
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'toggle_block') {
    require_csrf();
    $targetId = (int)($_POST['user_id'] ?? 0);
    $blockVal = (int)($_POST['block_val'] ?? 0);

    if ($targetId > 0 && $targetId !== (int)$currentUser['id']) {
        $db->prepare("UPDATE users SET is_blocked = ? WHERE id = ?")->execute([$blockVal, $targetId]);
        log_activity($currentUser['id'], ($blockVal ? 'Blocked' : 'Unblocked') . " User #{$targetId}", $db);
        $_SESSION['flash_success'] = 'User account status updated.';
        header("Location: " . BASE_URL . "/admin/users.php");
        exit;
    }
}

// Search and Filtering
$search   = trim($_GET['search'] ?? '');
$status   = trim($_GET['status'] ?? 'all');
$role     = trim($_GET['role'] ?? 'all');

$where = ["1=1"];
$params = [];

if (!empty($search)) {
    $where[] = "(full_name LIKE ? OR email LIKE ? OR university_id_no LIKE ?)";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
}

if ($status !== 'all') {
    $where[] = "verification_status = ?";
    $params[] = $status;
}

if ($role !== 'all') {
    $where[] = "role = ?";
    $params[] = $role;
}

$whereSql = implode(' AND ', $where);
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;
$offset = ($page - 1) * $perPage;

$countStmt = $db->prepare("SELECT COUNT(*) FROM users u WHERE {$whereSql}");
$countStmt->execute($params);
$totalRows = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $perPage));

$stmt = $db->prepare("
    SELECT u.*,
           (SELECT COUNT(*) FROM products p WHERE p.seller_id = u.id AND p.status != 'removed') AS listings_count,
           (SELECT COUNT(*) FROM orders o WHERE o.buyer_id = u.id OR o.seller_id = u.id) AS orders_count
    FROM users u
    WHERE {$whereSql}
    ORDER BY u.id DESC
    LIMIT {$perPage} OFFSET {$offset}
");
$stmt->execute($params);
$usersList = $stmt->fetchAll();

// Optional detailed view of a specific user's listings & orders
$viewUserId = (int)($_GET['view_user'] ?? 0);
$inspectedUser = null;
$inspectedListings = [];
$inspectedOrders = [];
if ($viewUserId > 0) {
    $iuStmt = $db->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
    $iuStmt->execute([$viewUserId]);
    $inspectedUser = $iuStmt->fetch();
    if ($inspectedUser) {
        $ilStmt = $db->prepare("
            SELECT p.*, c.name AS category_name
            FROM products p
            JOIN categories c ON p.category_id = c.id
            WHERE p.seller_id = ?
            ORDER BY p.id DESC LIMIT 25
        ");
        $ilStmt->execute([$viewUserId]);
        $inspectedListings = $ilStmt->fetchAll();

        $ioStmt = $db->prepare("
            SELECT o.*, p.title AS product_title,
                   CASE WHEN o.buyer_id = ? THEN 'Buyer' ELSE 'Seller' END AS user_role_in_order
            FROM orders o
            JOIN products p ON o.product_id = p.id
            WHERE o.buyer_id = ? OR o.seller_id = ?
            ORDER BY o.id DESC LIMIT 25
        ");
        $ioStmt->execute([$viewUserId, $viewUserId, $viewUserId]);
        $inspectedOrders = $ioStmt->fetchAll();
    }
}

$pageTitle = 'Manage Users';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container-xl py-4">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h3 class="fw-bold text-dark mb-0">User Account Management</h3>
            <p class="text-secondary small mb-0">Inspect campus credentials, toggle suspensions, and export rosters</p>
        </div>
        <div class="d-flex gap-2">
            <a href="<?= url('admin/users.php?export=csv') ?>" class="btn btn-success btn-sm px-3 shadow-sm">
                <i class="bi bi-file-earmark-spreadsheet me-1"></i> Export Users (CSV)
            </a>
            <a href="<?= url('admin/dashboard.php') ?>" class="btn btn-outline-secondary btn-sm">
                Dashboard
            </a>
        </div>
    </div>

    <!-- Filter Card -->
    <div class="card card-uniswap border-0 shadow-sm p-3 mb-4">
        <form method="GET" action="<?= url('admin/users.php') ?>" class="row g-2 align-items-center">
            <div class="col-md-5">
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-light"><i class="bi bi-search"></i></span>
                    <input type="text" name="search" class="form-control" placeholder="Search by name, email, roll number..." value="<?= e($search) ?>">
                </div>
            </div>
            <div class="col-md-3">
                <select name="status" class="form-select form-select-sm">
                    <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>All Verification States</option>
                    <option value="verified" <?= $status === 'verified' ? 'selected' : '' ?>>Verified Students</option>
                    <option value="pending" <?= $status === 'pending' ? 'selected' : '' ?>>Pending Review</option>
                    <option value="unverified" <?= $status === 'unverified' ? 'selected' : '' ?>>Unverified</option>
                    <option value="rejected" <?= $status === 'rejected' ? 'selected' : '' ?>>Rejected</option>
                </select>
            </div>
            <div class="col-md-2">
                <select name="role" class="form-select form-select-sm">
                    <option value="all" <?= $role === 'all' ? 'selected' : '' ?>>All Roles</option>
                    <option value="student" <?= $role === 'student' ? 'selected' : '' ?>>Students</option>
                    <option value="admin" <?= $role === 'admin' ? 'selected' : '' ?>>Admins</option>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm w-100">Filter</button>
                <a href="<?= url('admin/users.php') ?>" class="btn btn-light border btn-sm">Reset</a>
            </div>
        </form>
    </div>

    <!-- Users Table -->
    <div class="card card-uniswap border-0 shadow-sm p-4 mb-4">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th>ID</th>
                        <th>Student Name & Email</th>
                        <th>University ID</th>
                        <th>Program & Year</th>
                        <th>Listings / Orders</th>
                        <th>Verification Status</th>
                        <th>Account</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($usersList as $u): ?>
                        <tr>
                            <td>#<?= $u['id'] ?></td>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <img src="<?= $u['avatar'] ? asset($u['avatar']) : asset('assets/img/avatars/user1.png') ?>" class="rounded-circle border" width="34" height="34" style="object-fit:cover;" alt="<?= e($u['full_name']) ?>" loading="lazy">
                                    <div>
                                        <div class="fw-semibold text-dark"><?= e($u['full_name']) ?></div>
                                        <div class="text-muted" style="font-size:0.75rem;"><?= e($u['email']) ?></div>
                                    </div>
                                </div>
                            </td>
                            <td><code><?= e($u['university_id_no']) ?></code></td>
                            <td>
                                <?= e($u['course']) ?> (<?= e($u['year']) ?>)
                                <div class="text-muted" style="font-size:0.7rem;"><?= ucfirst(e($u['role'])) ?></div>
                            </td>
                            <td>
                                <span class="badge bg-primary-subtle text-primary border"><?= (int)$u['listings_count'] ?> listings</span>
                                <span class="badge bg-info-subtle text-info-emphasis border"><?= (int)$u['orders_count'] ?> orders</span>
                            </td>
                            <td>
                                <?php if ($u['verification_status'] === 'verified'): ?>
                                    <span class="badge bg-success-subtle text-success border border-success-subtle"><i class="bi bi-patch-check-fill"></i> Verified</span>
                                <?php elseif ($u['verification_status'] === 'pending'): ?>
                                    <span class="badge bg-warning-subtle text-warning-emphasis border"><i class="bi bi-clock-history"></i> Pending</span>
                                <?php elseif ($u['verification_status'] === 'rejected'): ?>
                                    <span class="badge bg-danger-subtle text-danger border">Rejected</span>
                                <?php else: ?>
                                    <span class="badge bg-light text-muted border">Unverified</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($u['is_blocked']): ?>
                                    <span class="badge bg-danger">Blocked</span>
                                <?php else: ?>
                                    <span class="badge bg-success">Active</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <div class="btn-group btn-group-sm">
                                    <a href="<?= url('admin/users.php?view_user=' . $u['id']) ?>#userDetailPanel" class="btn btn-light border py-1 text-primary" title="Inspect Listings & Orders">
                                        <i class="bi bi-list-ul"></i>
                                    </a>
                                    <a href="<?= url('student/profile.php?id=' . $u['id']) ?>" class="btn btn-light border py-1" title="View Public Profile">
                                        <i class="bi bi-eye"></i>
                                    </a>

                                    <?php if ((int)$u['id'] !== (int)$currentUser['id']): ?>
                                        <form method="POST" action="<?= url('admin/users.php') ?>" class="d-inline" data-confirm="Change suspension status for this user?">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="toggle_block">
                                            <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                            <input type="hidden" name="block_val" value="<?= $u['is_blocked'] ? '0' : '1' ?>">
                                            <button type="submit" class="btn btn-light border py-1 <?= $u['is_blocked'] ? 'text-success' : 'text-danger' ?>" title="<?= $u['is_blocked'] ? 'Unblock User' : 'Block / Suspend' ?>">
                                                <i class="bi bi-<?= $u['is_blocked'] ? 'unlock' : 'slash-circle' ?>"></i>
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

    <?php if ($inspectedUser): ?>
        <div id="userDetailPanel" class="card card-uniswap border-0 shadow-sm p-4">
            <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                <div>
                    <h5 class="fw-bold text-dark mb-0">Account Activity: <?= e($inspectedUser['full_name']) ?></h5>
                    <div class="small text-muted"><?= e($inspectedUser['email']) ?> • Verification: <strong><?= ucfirst(e($inspectedUser['verification_status'])) ?></strong></div>
                </div>
                <a href="<?= url('admin/users.php') ?>" class="btn btn-sm btn-outline-secondary">Close Panel</a>
            </div>
            <div class="row g-4">
                <div class="col-lg-6">
                    <h6 class="fw-bold text-dark mb-2">User's Listings (<?= count($inspectedListings) ?>)</h6>
                    <?php if (!empty($inspectedListings)): ?>
                        <div class="list-group list-group-flush small">
                            <?php foreach ($inspectedListings as $il): ?>
                                <a href="<?= url('products/view.php?id=' . $il['id']) ?>" class="list-group-item list-group-item-action px-0 d-flex justify-content-between align-items-center">
                                    <span class="text-truncate me-2"><?= e($il['title']) ?> <small class="text-muted">(<?= e($il['category_name']) ?>)</small></span>
                                    <span><strong><?= format_price($il['price']) ?></strong> • <span class="badge bg-light text-dark border"><?= e($il['status']) ?></span></span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p class="small text-muted mb-0">No listings created by this user.</p>
                    <?php endif; ?>
                </div>
                <div class="col-lg-6">
                    <h6 class="fw-bold text-dark mb-2">User's Orders (<?= count($inspectedOrders) ?>)</h6>
                    <?php if (!empty($inspectedOrders)): ?>
                        <div class="list-group list-group-flush small">
                            <?php foreach ($inspectedOrders as $io): ?>
                                <a href="<?= url('orders/invoice.php?order_id=' . $io['id']) ?>" target="_blank" class="list-group-item list-group-item-action px-0 d-flex justify-content-between align-items-center">
                                    <span class="text-truncate me-2"><code><?= e($io['order_number']) ?></code> (<?= e($io['user_role_in_order']) ?>) — <?= e($io['product_title']) ?></span>
                                    <span><strong><?= format_price($io['amount']) ?></strong> • <span class="badge bg-light text-dark border"><?= e($io['order_status']) ?></span></span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p class="small text-muted mb-0">No orders associated with this user.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
