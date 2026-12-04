<?php
/**
 * UniSwap - Admin Student ID Verification Review Queue
 * Inspect uploaded ID cards, approve or reject with audit notes, and dispatch student notifications
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/functions.php';

require_admin();
$currentUser = current_user();
$db = get_db();

// Handle Approval / Rejection
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    require_csrf();
    $verifId   = (int)($_POST['verification_id'] ?? 0);
    $action    = $_POST['action']; // 'approve' or 'reject'
    $adminNote = trim($_POST['admin_note'] ?? '');

    $vStmt = $db->prepare("SELECT * FROM student_verifications WHERE id = ? LIMIT 1");
    $vStmt->execute([$verifId]);
    $verif = $vStmt->fetch();

    if ($verif) {
        $now = date('Y-m-d H:i:s');
        $newStatus = ($action === 'approve') ? 'verified' : 'rejected';
        $note = $adminNote ?: (($action === 'approve') ? 'Identity verified against university enrollment records.' : 'Incomplete or unreadable ID card photo. Please upload a clearer image.');

        // Update student_verifications
        $upd = $db->prepare("
            UPDATE student_verifications
            SET status = ?, admin_note = ?, reviewed_by = ?, reviewed_at = ?
            WHERE id = ?
        ");
        $upd->execute([$newStatus, $note, $currentUser['id'], $now, $verifId]);

        // Update user status
        $db->prepare("UPDATE users SET verification_status = ? WHERE id = ?")->execute([$newStatus, $verif['user_id']]);

        // Dispatch student notification
        $notifMsg = ($action === 'approve')
            ? 'Congratulations! Your JECRC Student ID card has been verified. Marketplace listing and checkout are now active.'
            : "Your student ID submission was rejected. Reason: {$note}";

        create_notification(
            (int)$verif['user_id'],
            'system',
            $notifMsg,
            'student/verification.php',
            $db
        );

        log_activity($currentUser['id'], "Processed ID verification #{$verifId} -> {$newStatus}", $db);

        $_SESSION['flash_success'] = "Student verification marked as " . ucfirst($newStatus) . ".";
        header("Location: " . BASE_URL . "/admin/verifications.php");
        exit;
    }
}

$tab = $_GET['tab'] ?? 'pending';

$sql = "
    SELECT v.*,
           u.full_name AS student_name, u.email AS student_email, u.phone AS student_phone,
           u.university_id_no, u.course, u.year, u.hostel_or_area,
           reviewer.full_name AS reviewer_name
    FROM student_verifications v
    JOIN users u ON v.user_id = u.id
    LEFT JOIN users reviewer ON v.reviewed_by = reviewer.id
";

if ($tab === 'pending') {
    $sql .= " WHERE v.status = 'pending'";
} elseif ($tab === 'verified') {
    $sql .= " WHERE v.status = 'verified'";
} elseif ($tab === 'rejected') {
    $sql .= " WHERE v.status = 'rejected'";
}

$sql .= " ORDER BY v.id DESC";

$verifs = $db->query($sql)->fetchAll();

$pageTitle = 'Student ID Verifications Queue';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container-xl py-4">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h3 class="fw-bold text-dark mb-0">Student ID Verification Queue</h3>
            <p class="text-secondary small mb-0">Validate student ID cards against JECRC University enrollment records</p>
        </div>
        <a href="<?= url('admin/dashboard.php') ?>" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-speedometer2 me-1"></i> Admin Dashboard
        </a>
    </div>

    <!-- Filter Tabs -->
    <ul class="nav nav-pills mb-4 gap-2">
        <li class="nav-item">
            <a class="nav-link <?= $tab === 'pending' ? 'active' : 'bg-light border text-dark' ?> small" href="<?= url('admin/verifications.php?tab=pending') ?>">
                Pending Review
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $tab === 'verified' ? 'active' : 'bg-light border text-dark' ?> small" href="<?= url('admin/verifications.php?tab=verified') ?>">
                Approved Verifications
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $tab === 'rejected' ? 'active' : 'bg-light border text-dark' ?> small" href="<?= url('admin/verifications.php?tab=rejected') ?>">
                Rejected
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $tab === 'all' ? 'active' : 'bg-light border text-dark' ?> small" href="<?= url('admin/verifications.php?tab=all') ?>">
                All Submissions
            </a>
        </li>
    </ul>

    <!-- Queue Table -->
    <div class="card card-uniswap border-0 shadow-sm p-4">
        <?php if (!empty($verifs)): ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light">
                        <tr>
                            <th>Student Info</th>
                            <th>Roll / ID Number</th>
                            <th>Program & Year</th>
                            <th>ID Card Document</th>
                            <th>Status</th>
                            <th>Submitted Date</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($verifs as $v): ?>
                            <tr>
                                <td>
                                    <div class="fw-semibold text-dark"><?= e($v['student_name']) ?></div>
                                    <div class="text-muted" style="font-size:0.75rem;"><?= e($v['university_email'] ?: $v['student_email']) ?></div>
                                </td>
                                <td><code><?= e($v['university_id_no']) ?></code></td>
                                <td><?= e($v['course']) ?> (<?= e($v['year']) ?>)</td>
                                <td>
                                    <!-- Secure authorized link -->
                                    <a href="<?= url('serve_file.php?type=id_card&id=' . $v['id']) ?>" target="_blank" class="btn btn-sm btn-light border py-1 px-2 d-inline-flex align-items-center gap-1">
                                        <i class="bi bi-file-earmark-image text-primary"></i> View Document
                                    </a>
                                </td>
                                <td>
                                    <?php if ($v['status'] === 'verified'): ?>
                                        <span class="badge bg-success">Verified</span>
                                    <?php elseif ($v['status'] === 'pending'): ?>
                                        <span class="badge bg-warning text-dark">Pending</span>
                                    <?php else: ?>
                                        <span class="badge bg-danger">Rejected</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= date('M j, Y g:i A', strtotime($v['created_at'])) ?></td>
                                <td class="text-end">
                                    <?php if ($v['status'] === 'pending'): ?>
                                        <button type="button" class="btn btn-sm btn-success py-1 px-2 me-1 review-btn"
                                                data-id="<?= $v['id'] ?>"
                                                data-name="<?= e($v['student_name']) ?>"
                                                data-action="approve"
                                                data-bs-toggle="modal" data-bs-target="#verifModal">
                                            <i class="bi bi-check-lg"></i> Approve
                                        </button>
                                        <button type="button" class="btn btn-sm btn-danger py-1 px-2 review-btn"
                                                data-id="<?= $v['id'] ?>"
                                                data-name="<?= e($v['student_name']) ?>"
                                                data-action="reject"
                                                data-bs-toggle="modal" data-bs-target="#verifModal">
                                            <i class="bi bi-x-lg"></i> Reject
                                        </button>
                                    <?php else: ?>
                                        <span class="text-muted" style="font-size:0.75rem;">
                                            Reviewed by <?= e($v['reviewer_name'] ?? 'Admin') ?>
                                        </span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="text-center py-5 text-muted small">
                <i class="bi bi-check2-circle fs-1 text-success mb-2 d-block"></i>
                No verification submissions found under this status.
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Modal for Verification Decision -->
<div class="modal fade" id="verifModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius:16px;">
            <div class="modal-header border-bottom-0 pt-4 px-4">
                <h5 class="modal-title fw-bold" id="verifModalTitle">Review Verification</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body px-4">
                <form method="POST" action="<?= url('admin/verifications.php') ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="verification_id" id="modalVerifId">
                    <input type="hidden" name="action" id="modalAction">

                    <p class="small text-secondary mb-3" id="modalDesc"></p>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Audit / Admin Note</label>
                        <textarea name="admin_note" id="modalNote" class="form-control form-control-sm" rows="3" placeholder="Optional notes for record or rejection explanation to student..."></textarea>
                    </div>

                    <div class="d-flex justify-content-end gap-2 pt-2">
                        <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary btn-sm px-4" id="modalSubmitBtn">Confirm</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const modalId = document.getElementById('modalVerifId');
    const modalAction = document.getElementById('modalAction');
    const modalTitle = document.getElementById('verifModalTitle');
    const modalDesc = document.getElementById('modalDesc');
    const modalSubmitBtn = document.getElementById('modalSubmitBtn');

    document.querySelectorAll('.review-btn').forEach(btn => {
        btn.addEventListener('click', function () {
            const id = this.dataset.id;
            const name = this.dataset.name;
            const action = this.dataset.action;

            modalId.value = id;
            modalAction.value = action;

            const safeName = window.UniSwap ? UniSwap.escapeHtml(name) : name;
            if (action === 'approve') {
                modalTitle.textContent = 'Approve Student Verification';
                modalDesc.innerHTML = `Are you sure you want to verify student identity for <strong>${safeName}</strong>? This unlocks full listing and purchasing capabilities.`;
                modalSubmitBtn.className = 'btn btn-success btn-sm px-4';
                modalSubmitBtn.textContent = 'Approve Student';
            } else {
                modalTitle.textContent = 'Reject Student Verification';
                modalDesc.innerHTML = `Specify the reason for rejecting <strong>${safeName}</strong>'s uploaded student ID card.`;
                modalSubmitBtn.className = 'btn btn-danger btn-sm px-4';
                modalSubmitBtn.textContent = 'Reject Submission';
            }
        });
    });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
