<?php
/**
 * UniSwap - Admin Dispute & Content Reports Moderation
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/functions.php';

require_admin();
$currentUser = current_user();
$db = get_db();

// Handle Status Updates
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';
    $reportId = (int)($_POST['report_id'] ?? 0);
    $notes = trim($_POST['admin_notes'] ?? '');

    if ($reportId > 0 && in_array($action, ['resolve', 'dismiss', 'take_action'])) {
        $repStmt = $db->prepare("SELECT * FROM reports WHERE id = ?");
        $repStmt->execute([$reportId]);
        $report = $repStmt->fetch();

        if ($report) {
            $newStatus = ($action === 'dismiss') ? 'dismissed' : 'resolved';
            
            // Check if admin also requested product removal or user ban
            $extraAction = $_POST['extra_action'] ?? 'none';
            if ($action === 'take_action' || $extraAction !== 'none') {
                if ($extraAction === 'remove_product' && !empty($report['product_id'])) {
                    $db->prepare("UPDATE products SET status = 'removed' WHERE id = ?")->execute([$report['product_id']]);
                    log_activity($currentUser['id'], "Admin removed product #{$report['product_id']} via Report #{$reportId}", $db);
                    $notes .= " [Action: Product #{$report['product_id']} was removed]";
                } elseif ($extraAction === 'block_user' && !empty($report['user_id'])) {
                    $db->prepare("UPDATE users SET is_blocked = 1 WHERE id = ?")->execute([$report['user_id']]);
                    log_activity($currentUser['id'], "Admin blocked user #{$report['user_id']} via Report #{$reportId}", $db);
                    $notes .= " [Action: User #{$report['user_id']} was blocked]";
                }
            }

            $upd = $db->prepare("
                UPDATE reports
                SET status = ?, admin_notes = ?
                WHERE id = ?
            ");
            $upd->execute([$newStatus, $notes, $reportId]);

            // Notify reporter
            $notifMsg = "Your report regarding " . ($report['product_id'] ? "product #{$report['product_id']}" : "user #{$report['user_id']}") . " was marked as {$newStatus}.";
            add_notification($report['reporter_id'], 'report_update', $notifMsg, null, $db);

            log_activity($currentUser['id'], "Updated report #{$reportId} to {$newStatus}", $db);
            $_SESSION['flash_success'] = "Report #{$reportId} updated to " . ucfirst($newStatus) . ".";
            header("Location: " . BASE_URL . "/admin/reports.php");
            exit;
        }
    }
}

// Filter
$statusFilter = trim($_GET['status'] ?? 'all');
$where = ["1=1"];
$params = [];

if (in_array($statusFilter, ['open', 'resolved', 'dismissed'])) {
    $where[] = "r.status = ?";
    $params[] = $statusFilter;
}

$whereClause = implode(" AND ", $where);

$query = "
    SELECT r.*,
           rep.full_name AS reporter_name, rep.email AS reporter_email,
           p.title AS product_title, p.status AS product_status,
           u.full_name AS target_user_name, u.email AS target_user_email, u.is_blocked AS target_user_blocked
    FROM reports r
    JOIN users rep ON r.reporter_id = rep.id
    LEFT JOIN products p ON r.product_id = p.id
    LEFT JOIN users u ON r.user_id = u.id
    WHERE {$whereClause}
    ORDER BY (r.status = 'open') DESC, r.created_at DESC
";
$stmt = $db->prepare($query);
$stmt->execute($params);
$reports = $stmt->fetchAll();

// Counts for filter pills
$openCount = (int)$db->query("SELECT COUNT(*) FROM reports WHERE status = 'open'")->fetchColumn();
$resolvedCount = (int)$db->query("SELECT COUNT(*) FROM reports WHERE status = 'resolved'")->fetchColumn();
$dismissedCount = (int)$db->query("SELECT COUNT(*) FROM reports WHERE status = 'dismissed'")->fetchColumn();
$allCount = $openCount + $resolvedCount + $dismissedCount;

$pageTitle = 'Reports Moderation - Admin';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container-xl py-4">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <div class="d-flex align-items-center gap-2">
                <a href="<?= url('admin/dashboard.php') ?>" class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-arrow-left"></i> Console
                </a>
                <h3 class="fw-bold text-dark mb-0">Dispute & Content Reports</h3>
            </div>
            <p class="text-secondary small mb-0">Investigate user complaints regarding prohibited items, harassment, or scam listings</p>
        </div>

        <div class="btn-group" role="group">
            <a href="<?= url('admin/reports.php?status=all') ?>" class="btn btn-sm <?= $statusFilter === 'all' ? 'btn-primary' : 'btn-outline-secondary' ?>">
                All (<?= $allCount ?>)
            </a>
            <a href="<?= url('admin/reports.php?status=open') ?>" class="btn btn-sm <?= $statusFilter === 'open' ? 'btn-warning' : 'btn-outline-secondary' ?>">
                Open (<?= $openCount ?>)
            </a>
            <a href="<?= url('admin/reports.php?status=resolved') ?>" class="btn btn-sm <?= $statusFilter === 'resolved' ? 'btn-success' : 'btn-outline-secondary' ?>">
                Resolved (<?= $resolvedCount ?>)
            </a>
            <a href="<?= url('admin/reports.php?status=dismissed') ?>" class="btn btn-sm <?= $statusFilter === 'dismissed' ? 'btn-secondary' : 'btn-outline-secondary' ?>">
                Dismissed (<?= $dismissedCount ?>)
            </a>
        </div>
    </div>

    <div class="card card-uniswap border-0 shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th style="width: 70px;">ID</th>
                        <th>Reporter</th>
                        <th>Reported Entity</th>
                        <th>Reason & Details</th>
                        <th>Status</th>
                        <th>Admin Notes</th>
                        <th>Reported At</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($reports)): ?>
                        <tr>
                            <td colspan="8" class="text-center py-5 text-muted">
                                <i class="bi bi-shield-check fs-1 text-success d-block mb-2"></i>
                                No reports found in this view.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($reports as $r): ?>
                            <tr>
                                <td>
                                    <span class="badge bg-light text-dark border">#<?= (int)$r['id'] ?></span>
                                </td>
                                <td>
                                    <div class="fw-semibold text-dark"><?= e($r['reporter_name']) ?></div>
                                    <small class="text-muted"><?= e($r['reporter_email']) ?></small>
                                </td>
                                <td>
                                    <?php if ($r['product_id']): ?>
                                        <div class="d-flex align-items-center gap-1">
                                            <span class="badge bg-info-subtle text-info border border-info-subtle">Product</span>
                                            <a href="<?= url('products/view.php?id=' . (int)$r['product_id']) ?>" target="_blank" class="fw-semibold text-dark text-truncate d-inline-block" style="max-width: 180px;">
                                                <?= e($r['product_title'] ?: 'Product #' . $r['product_id']) ?>
                                            </a>
                                        </div>
                                        <?php if ($r['product_status'] === 'removed'): ?>
                                            <small class="badge bg-danger-subtle text-danger">Removed</small>
                                        <?php endif; ?>
                                    <?php elseif ($r['user_id']): ?>
                                        <div class="d-flex align-items-center gap-1">
                                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">User</span>
                                            <span class="fw-semibold text-dark"><?= e($r['target_user_name'] ?: 'User #' . $r['user_id']) ?></span>
                                        </div>
                                        <small class="text-muted d-block"><?= e($r['target_user_email']) ?></small>
                                        <?php if ($r['target_user_blocked']): ?>
                                            <small class="badge bg-danger">Blocked</small>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="text-muted">General Complaint</span>
                                    <?php endif; ?>
                                </td>
                                <td style="max-width: 250px;">
                                    <span class="badge bg-danger-subtle text-danger mb-1"><?= e($r['reason']) ?></span>
                                    <div class="small text-secondary text-truncate" title="<?= e($r['details']) ?>">
                                        <?= e($r['details'] ?: 'No additional details provided.') ?>
                                    </div>
                                </td>
                                <td>
                                    <?php if ($r['status'] === 'open'): ?>
                                        <span class="badge bg-warning text-dark"><i class="bi bi-clock-history me-1"></i> Open</span>
                                    <?php elseif ($r['status'] === 'resolved'): ?>
                                        <span class="badge bg-success"><i class="bi bi-check-circle me-1"></i> Resolved</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary"><i class="bi bi-x-circle me-1"></i> Dismissed</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <small class="text-secondary"><?= e($r['admin_notes'] ?: '—') ?></small>
                                </td>
                                <td>
                                    <small class="text-muted"><?= date('M d, Y H:i', strtotime($r['created_at'])) ?></small>
                                </td>
                                <td class="text-end">
                                    <button type="button" class="btn btn-sm btn-primary" onclick='openResolveModal(<?= json_encode($r) ?>)'>
                                        <i class="bi bi-sliders"></i> Review
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Review Report Modal -->
<div class="modal fade" id="resolveModal" tabindex="-1" aria-labelledby="resolveModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="<?= url('admin/reports.php') ?>" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="report_id" id="modal_report_id">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="resolveModalLabel">Review Report</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3 p-3 bg-light rounded">
                    <div class="small text-muted mb-1">Reason: <strong class="text-danger" id="modal_reason"></strong></div>
                    <div class="small text-secondary" id="modal_details"></div>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-semibold">Action Resolution</label>
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="radio" name="action" id="action_resolve" value="resolve" checked>
                        <label class="form-check-label" for="action_resolve">
                            <strong>Mark as Resolved</strong> (Report addressed and closed)
                        </label>
                    </div>
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="radio" name="action" id="action_dismiss" value="dismiss">
                        <label class="form-check-label" for="action_dismiss">
                            <strong>Dismiss Report</strong> (Invalid or no violation found)
                        </label>
                    </div>
                </div>

                <div class="mb-3" id="extra_action_box">
                    <label class="form-label fw-semibold">Enforcement Action (Optional)</label>
                    <select name="extra_action" id="modal_extra_action" class="form-select">
                        <option value="none">No automated action</option>
                        <option value="remove_product">Remove reported product listing</option>
                        <option value="block_user">Block reported user account</option>
                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-semibold">Administrative Note</label>
                    <textarea name="admin_notes" id="modal_admin_notes" rows="3" class="form-control" placeholder="Internal investigation notes and reason for resolution..."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                <button type="submit" class="btn btn-primary">Save Decision</button>
            </div>
        </form>
    </div>
</div>

<script>
function openResolveModal(rep) {
    document.getElementById('modal_report_id').value = rep.id;
    document.getElementById('modal_reason').textContent = rep.reason;
    document.getElementById('modal_details').textContent = rep.details || 'No additional details provided.';
    document.getElementById('modal_admin_notes').value = rep.admin_notes || '';

    const extraSelect = document.getElementById('modal_extra_action');
    extraSelect.innerHTML = '<option value="none">No automated enforcement</option>';
    if (rep.product_id) {
        extraSelect.innerHTML += '<option value="remove_product">Remove Product Listing #' + rep.product_id + '</option>';
    }
    if (rep.user_id) {
        extraSelect.innerHTML += '<option value="block_user">Block User #' + rep.user_id + '</option>';
    }

    if (rep.status === 'dismissed') {
        document.getElementById('action_dismiss').checked = true;
    } else {
        document.getElementById('action_resolve').checked = true;
    }

    new bootstrap.Modal(document.getElementById('resolveModal')).show();
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
