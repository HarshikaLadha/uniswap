<?php
/**
 * UniSwap - Master Header & Sticky Navigation
 * Dynamic auth states, verification badges, notification bell, and category menu
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/functions.php';

$currentUser = current_user();
$unreadNotifs = $currentUser ? get_unread_notifications_count((int)$currentUser['id']) : 0;
$unreadMessages = $currentUser ? get_unread_messages_count((int)$currentUser['id']) : 0;

// Fetch categories for navbar dropdown
$db = get_db();
$categoriesStmt = $db->query("SELECT id, name, slug, icon FROM categories ORDER BY name ASC");
$navCategories = $categoriesStmt->fetchAll();

// Dynamic title
$pageTitle = isset($pageTitle) ? $pageTitle . ' • UniSwap' : 'UniSwap • JECRC University Second-Hand Marketplace';
$pageDescription = $pageDescription ?? 'Buy and sell pre-loved campus essentials safely between verified students at JECRC University, Jaipur.';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= csrf_token() ?>">
    <meta name="description" content="<?= e($pageDescription) ?>">
    <title><?= e($pageTitle) ?></title>
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Crect width='64' height='64' rx='16' fill='%234338ca'/%3E%3Ctext x='50%25' y='54%25' dominant-baseline='middle' text-anchor='middle' fill='%23ffffff' font-family='Arial,sans-serif' font-size='32' font-weight='bold'%3EU%3C/text%3E%3C/svg%3E">

    <!-- Google Fonts & Icon sets -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <!-- UniSwap Custom Design System -->
    <link rel="stylesheet" href="<?= asset('assets/css/main.css') ?>">
    <link rel="stylesheet" href="<?= asset('assets/css/components.css') ?>">

    <script>
        window.UNISWAP_BASE_URL = '<?= BASE_URL ?>';
    </script>
</head>
<body>

<!-- Sticky Header -->
<header class="sticky-top navbar-uniswap">
    <nav class="navbar navbar-expand-lg navbar-light py-0">
        <div class="container-xl">
            <!-- Brand Logo -->
            <a class="navbar-brand brand-logo" href="<?= url('index.php') ?>">
                <div class="brand-icon-box">
                    <i class="bi bi-arrow-left-right"></i>
                </div>
                <div>
                    <div>Uni<span class="text-teal" style="color:var(--accent-600);">Swap</span></div>
                    <div style="font-size: 0.65rem; font-weight: 600; color: #64748b; letter-spacing: 0.5px; margin-top: -4px;">JECRC CAMPUS</div>
                </div>
            </a>

            <!-- Mobile Toggle -->
            <button class="navbar-toggler border-0 shadow-none" type="button" data-bs-toggle="collapse" data-bs-target="#uniswapNavbar" aria-controls="uniswapNavbar" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>

            <!-- Navbar Body -->
            <div class="collapse navbar-collapse" id="uniswapNavbar">
                <!-- Search Bar -->
                <form class="d-flex my-2 my-lg-0 mx-lg-3 nav-search-form" action="<?= url('products/browse.php') ?>" method="GET">
                    <i class="bi bi-search nav-search-icon"></i>
                    <input class="form-control nav-search-input" type="search" name="q" placeholder="Search textbooks, cycles, coolers, monitors..." value="<?= e($_GET['q'] ?? '') ?>" aria-label="Search">
                </form>

                <!-- Navigation Links -->
                <ul class="navbar-nav me-auto mb-2 mb-lg-0 align-items-lg-center">
                    <li class="nav-item">
                        <a class="nav-link <?= (basename($_SERVER['PHP_SELF']) === 'browse.php' && empty($_GET['category'])) ? 'active' : '' ?>" href="<?= url('products/browse.php') ?>">
                            <i class="bi bi-grid-3x3-gap me-1"></i> Browse
                        </a>
                    </li>

                    <!-- Categories Dropdown -->
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" id="categoriesDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                            Categories
                        </a>
                        <ul class="dropdown-menu border-0 shadow-lg py-2" aria-labelledby="categoriesDropdown" style="border-radius:12px; min-width: 240px;">
                            <?php foreach ($navCategories as $cat): ?>
                                <li>
                                    <a class="dropdown-item d-flex align-items-center gap-2 py-2" href="<?= url('products/browse.php?category=' . urlencode($cat['slug'])) ?>">
                                        <i class="bi <?= e($cat['icon']) ?> text-primary"></i>
                                        <span><?= e($cat['name']) ?></span>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </li>

                    <li class="nav-item">
                        <a class="nav-link" href="<?= url('index.php#how-it-works') ?>">How It Works</a>
                    </li>
                </ul>

                <!-- Right Actions / Auth states -->
                <div class="d-flex align-items-center gap-2 mt-3 mt-lg-0">
                    <?php if ($currentUser): ?>
                        <!-- Post Listing Button -->
                        <a href="<?= url('products/create.php') ?>" class="btn btn-accent btn-sm d-flex align-items-center gap-1 shadow-sm">
                            <i class="bi bi-plus-circle-fill"></i> Sell Item
                        </a>

                        <!-- Chat Inbox -->
                        <a href="<?= url('chat/inbox.php') ?>" class="btn btn-light btn-sm position-relative text-secondary p-2 rounded-circle" title="Chat Messages" aria-label="Chat Messages" style="width:38px; height:38px; display:flex; align-items:center; justify-content:center;">
                            <i class="bi bi-chat-dots-fill fs-5" aria-hidden="true"></i>
                            <span id="nav-chat-badge" class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger <?= $unreadMessages > 0 ? '' : 'd-none' ?>" style="font-size:0.65rem;">
                                <?= $unreadMessages > 9 ? '9+' : $unreadMessages ?>
                            </span>
                        </a>

                        <!-- Notification Bell Dropdown -->
                        <div class="dropdown">
                            <button class="btn btn-light btn-sm position-relative text-secondary p-2 rounded-circle" type="button" id="notifDropdown" data-bs-toggle="dropdown" aria-expanded="false" title="Notifications" aria-label="Notifications" style="width:38px; height:38px; display:flex; align-items:center; justify-content:center;">
                                <i class="bi bi-bell-fill fs-5" aria-hidden="true"></i>
                                <span id="nav-notif-badge" class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger <?= $unreadNotifs > 0 ? '' : 'd-none' ?>" style="font-size:0.65rem;">
                                    <?= $unreadNotifs > 9 ? '9+' : $unreadNotifs ?>
                                </span>
                            </button>
                            <div class="dropdown-menu dropdown-menu-end border-0 shadow-lg p-0 mt-2" aria-labelledby="notifDropdown" style="border-radius:14px; width:340px; max-width:92vw;">
                                <div class="px-3 py-2 border-bottom d-flex justify-content-between align-items-center bg-light" style="border-radius:14px 14px 0 0;">
                                    <span class="fw-bold small text-dark">Notifications</span>
                                    <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none small" id="markAllNotifsBtn">Mark all read</button>
                                </div>
                                <div id="navNotifList" style="max-height:320px; overflow-y:auto;">
                                    <div class="p-3 text-center text-muted small">Loading...</div>
                                </div>
                                <div class="border-top text-center py-2">
                                    <a href="<?= url('student/notifications.php') ?>" class="small fw-semibold text-primary text-decoration-none">
                                        View all notifications <i class="bi bi-arrow-right"></i>
                                    </a>
                                </div>
                            </div>
                        </div>

                        <!-- User Profile Menu -->
                        <div class="dropdown">
                            <button class="btn btn-light btn-sm d-flex align-items-center gap-2 p-1 pe-2 rounded-pill border" type="button" id="userMenuDropdown" data-bs-toggle="dropdown" aria-expanded="false">
                                <img src="<?= $currentUser['avatar'] ? asset($currentUser['avatar']) : asset('assets/img/avatars/user1.png') ?>" alt="<?= e($currentUser['full_name']) ?>" class="rounded-circle" width="30" height="30" style="object-fit:cover;">
                                <span class="fw-semibold small d-none d-md-inline"><?= e(explode(' ', $currentUser['full_name'])[0]) ?></span>
                                <i class="bi bi-chevron-down small text-muted"></i>
                            </button>
                            <ul class="dropdown-menu dropdown-menu-end border-0 shadow-lg py-2 mt-2" aria-labelledby="userMenuDropdown" style="border-radius:14px; min-width:240px;">
                                <li class="px-3 py-2 border-bottom mb-1">
                                    <div class="fw-bold text-dark"><?= e($currentUser['full_name']) ?></div>
                                    <div class="text-muted small text-truncate"><?= e($currentUser['email']) ?></div>
                                    <div class="mt-2">
                                        <?php if ($currentUser['role'] === 'admin'): ?>
                                            <span class="badge bg-danger">Administrator</span>
                                        <?php elseif ($currentUser['verification_status'] === 'verified'): ?>
                                            <span class="badge-verified-student"><i class="bi bi-patch-check-fill"></i> Verified Student</span>
                                        <?php elseif ($currentUser['verification_status'] === 'pending'): ?>
                                            <span class="badge-unverified"><i class="bi bi-clock-history"></i> Verification Pending</span>
                                        <?php else: ?>
                                            <span class="badge-unverified"><i class="bi bi-exclamation-circle"></i> Unverified Student</span>
                                        <?php endif; ?>
                                    </div>
                                </li>

                                <?php if ($currentUser['role'] === 'admin'): ?>
                                    <li><a class="dropdown-item py-2 fw-semibold text-danger" href="<?= url('admin/dashboard.php') ?>"><i class="bi bi-shield-lock-fill me-2"></i> Admin Panel</a></li>
                                    <li><hr class="dropdown-divider"></li>
                                <?php endif; ?>

                                <li><a class="dropdown-item py-2" href="<?= url('student/dashboard.php') ?>"><i class="bi bi-speedometer2 me-2 text-primary"></i> Dashboard</a></li>
                                <li><a class="dropdown-item py-2" href="<?= url('student/my_listings.php') ?>"><i class="bi bi-tag-fill me-2 text-secondary"></i> My Listings</a></li>
                                <li><a class="dropdown-item py-2" href="<?= url('student/my_orders.php') ?>"><i class="bi bi-bag-check-fill me-2 text-secondary"></i> My Purchases</a></li>
                                <li><a class="dropdown-item py-2" href="<?= url('student/my_sales.php') ?>"><i class="bi bi-currency-rupee me-2 text-secondary"></i> My Sales</a></li>
                                <li><a class="dropdown-item py-2" href="<?= url('student/wishlist.php') ?>"><i class="bi bi-heart-fill me-2 text-danger"></i> Wishlist</a></li>
                                <li><a class="dropdown-item py-2" href="<?= url('student/verification.php') ?>"><i class="bi bi-person-badge-fill me-2 text-info"></i> ID Verification</a></li>
                                <li><a class="dropdown-item py-2" href="<?= url('student/profile.php') ?>"><i class="bi bi-gear-fill me-2 text-muted"></i> Profile Settings</a></li>
                                <li><hr class="dropdown-divider"></li>
                                <li><a class="dropdown-item py-2 text-danger" href="<?= url('auth/logout.php') ?>"><i class="bi bi-box-arrow-right me-2"></i> Log Out</a></li>
                            </ul>
                        </div>
                    <?php else: ?>
                        <!-- Guest State -->
                        <a href="<?= url('auth/login.php') ?>" class="btn btn-outline-primary btn-sm px-3">Log In</a>
                        <a href="<?= url('auth/register.php') ?>" class="btn btn-primary btn-sm px-3 shadow-sm">Register</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </nav>
</header>

<!-- Flash Alerts / Notification Area -->
<div class="container-xl mt-3">
    <?php
    $flashes = get_flashes();
    if (!empty($_SESSION['flash_warning'])) {
        $flashes[] = ['type' => 'warning', 'message' => $_SESSION['flash_warning']];
        unset($_SESSION['flash_warning']);
    }
    if (!empty($_SESSION['flash_success'])) {
        $flashes[] = ['type' => 'success', 'message' => $_SESSION['flash_success']];
        unset($_SESSION['flash_success']);
    }
    if (!empty($_SESSION['flash_error'])) {
        $flashes[] = ['type' => 'danger', 'message' => $_SESSION['flash_error']];
        unset($_SESSION['flash_error']);
    }
    foreach ($flashes as $flash):
        $alertClass = match($flash['type']) {
            'success' => 'alert-success',
            'danger'  => 'alert-danger',
            'warning' => 'alert-warning',
            default   => 'alert-info'
        };
        $iconClass = match($flash['type']) {
            'success' => 'bi-check-circle-fill',
            'danger'  => 'bi-exclamation-octagon-fill',
            'warning' => 'bi-exclamation-triangle-fill',
            default   => 'bi-info-circle-fill'
        };
    ?>
        <div class="alert <?= $alertClass ?> alert-dismissible fade show d-flex align-items-center gap-2 shadow-sm border-0 mb-3" role="alert" style="border-radius:10px;">
            <i class="bi <?= $iconClass ?> fs-5"></i>
            <div><?= e($flash['message']) ?></div>
            <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endforeach; ?>
</div>

<main>
