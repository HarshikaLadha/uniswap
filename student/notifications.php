<?php
/**
 * UniSwap - Student In-App Notifications Center
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/functions.php';

require_login();
$currentUser = current_user();
$db = get_db();

// Handle Mark All Read via CSRF-protected POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'mark_all_read') {
    require_csrf();
    $db->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?")->execute([$currentUser['id']]);
    $_SESSION['flash_success'] = 'All notifications marked as read.';
    header("Location: " . BASE_URL . "/student/notifications.php");
    exit;
}

$stmt = $db->prepare("SELECT * FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 50");
$stmt->execute([$currentUser['id']]);
$notifications = $stmt->fetchAll();

$pageTitle = 'Notifications';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container py-4">
    <div class="row justify-content-center">
        <div class="col-lg-8">
            <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
                <div>
                    <h3 class="fw-bold text-dark mb-0">Notifications</h3>
                    <p class="text-secondary small mb-0">Platform updates, order milestones, and chat alerts</p>
                </div>
                <?php if (!empty($notifications)): ?>
                    <form method="POST" action="<?= url('student/notifications.php') ?>" class="d-inline">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="mark_all_read">
                        <button type="submit" class="btn btn-outline-secondary btn-sm">
                            <i class="bi bi-check2-all me-1"></i> Mark All as Read
                        </button>
                    </form>
                <?php endif; ?>
            </div>

            <div class="card card-uniswap border-0 shadow-sm overflow-hidden">
                <?php if (!empty($notifications)): ?>
                    <div class="list-group list-group-flush">
                        <?php foreach ($notifications as $n): ?>
                            <?php
                            $icon = match($n['type']) {
                                'order'      => 'bi-box2-fill text-success',
                                'chat'       => 'bi-chat-dots-fill text-primary',
                                'review'     => 'bi-star-fill text-warning',
                                'price_drop' => 'bi-arrow-down-circle-fill text-danger',
                                default      => 'bi-bell-fill text-info'
                            };
                            ?>
                            <div class="list-group-item p-3 d-flex align-items-start gap-3 <?= !$n['is_read'] ? 'bg-light' : '' ?>">
                                <div class="fs-4 flex-shrink-0 mt-1">
                                    <i class="bi <?= $icon ?>"></i>
                                </div>
                                <div class="flex-grow-1">
                                    <div class="d-flex justify-content-between align-items-baseline mb-1">
                                        <div class="fw-semibold text-dark <?= !$n['is_read'] ? 'fw-bold' : '' ?>">
                                            <?= e($n['message']) ?>
                                        </div>
                                        <small class="text-muted" style="font-size:0.75rem;">
                                            <?= time_ago($n['created_at']) ?>
                                        </small>
                                    </div>
                                    <?php if ($n['link']): ?>
                                        <?php $nHref = preg_match('#^https?://#i', $n['link']) ? $n['link'] : url($n['link']); ?>
                                        <a href="<?= e($nHref) ?>" class="small text-primary text-decoration-none fw-semibold">
                                            View Details <i class="bi bi-arrow-right"></i>
                                        </a>
                                    <?php endif; ?>
                                </div>
                                <?php if (!$n['is_read']): ?>
                                    <span class="p-1 bg-primary rounded-circle d-inline-block mt-2"></span>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="text-center py-5">
                        <i class="bi bi-bell-slash text-muted" style="font-size: 3rem;"></i>
                        <h6 class="fw-bold text-dark mt-3">No notifications right now</h6>
                        <p class="text-secondary small mb-0">You are all caught up!</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
