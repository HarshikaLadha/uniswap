<?php
/**
 * UniSwap - Admin System Activity Log
 * Displays audit trail of administrative and user actions
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

require_admin();
$db = get_db();

$search = trim($_GET['search'] ?? '');
$role   = trim($_GET['role'] ?? 'all');

$where  = ["1=1"];
$params = [];

if ($search !== '') {
    $where[]  = "(a.action LIKE ? OR u.full_name LIKE ? OR u.email LIKE ?)";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
}

if (in_array($role, ['admin', 'student'], true)) {
    $where[]  = "u.role = ?";
    $params[] = $role;
}

$whereSql = implode(' AND ', $where);
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 25;
$offset = ($page - 1) * $perPage;

$cntStmt = $db->prepare("
    SELECT COUNT(*)
    FROM activity_log a
    LEFT JOIN users u ON a.user_id = u.id
    WHERE {$whereSql}
");
$cntStmt->execute($params);
$totalRows = (int)$cntStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $perPage));

$stmt = $db->prepare("
    SELECT a.*, u.full_name, u.email, u.role
    FROM activity_log a
    LEFT JOIN users u ON a.user_id = u.id
    WHERE {$whereSql}
    ORDER BY a.id DESC
    LIMIT {$perPage} OFFSET {$offset}
");
$stmt->execute($params);
$logs = $stmt->fetchAll();

$pageTitle = 'Activity Log - Admin';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container-xl py-4">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <div class="d-flex align-items-center gap-2">
                <a href="<?= url('admin/dashboard.php') ?>" class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-arrow-left"></i> Console
                </a>
                <h3 class="fw-bold text-dark mb-0">Platform Activity Log</h3>
            </div>
            <p class="text-secondary small mb-0">Audit trail of administrative actions and key user events</p>
        </div>
    </div>

    <div class="card card-uniswap border-0 shadow-sm p-3 mb-4">
        <form method="GET" action="<?= url('admin/activity_log.php') ?>" class="row g-2 align-items-center">
            <div class="col-md-6">
                <input type="text" name="search" class="form-control form-control-sm" placeholder="Filter by action, user name, or email..." value="<?= e($search) ?>">
            </div>
            <div class="col-md-3">
                <select name="role" class="form-select form-select-sm">
                    <option value="all" <?= $role === 'all' ? 'selected' : '' ?>>All Roles</option>
                    <option value="admin" <?= $role === 'admin' ? 'selected' : '' ?>>Admin Actions</option>
                    <option value="student" <?= $role === 'student' ? 'selected' : '' ?>>Student Actions</option>
                </select>
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm w-100">Filter</button>
                <a href="<?= url('admin/activity_log.php') ?>" class="btn btn-outline-secondary btn-sm">Reset</a>
            </div>
        </form>
    </div>

    <div class="card card-uniswap border-0 shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th>ID</th>
                        <th>User</th>
                        <th>Role</th>
                        <th>Action</th>
                        <th>IP</th>
                        <th>Timestamp</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($logs)): ?>
                        <tr>
                            <td colspan="6" class="text-center py-4 text-muted">No activity logs matching your filter.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($logs as $log): ?>
                            <tr>
                                <td>#<?= (int)$log['id'] ?></td>
                                <td>
                                    <div class="fw-semibold text-dark"><?= e($log['full_name'] ?: 'Guest / System') ?></div>
                                    <div class="text-muted" style="font-size:0.72rem;"><?= e($log['email'] ?: '') ?></div>
                                </td>
                                <td>
                                    <span class="badge <?= $log['role'] === 'admin' ? 'bg-danger' : 'bg-light text-dark border' ?> text-capitalize">
                                        <?= e($log['role'] ?: 'guest') ?>
                                    </span>
                                </td>
                                <td class="text-dark"><?= e($log['action']) ?></td>
                                <td><code><?= e($log['ip'] ?: '-') ?></code></td>
                                <td class="text-muted"><?= date('M d, Y H:i:s', strtotime($log['created_at'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?= render_pagination($page, $totalPages, $_GET) ?>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
