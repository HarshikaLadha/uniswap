<?php
/**
 * UniSwap - Custom 404 Not Found Page
 */

http_response_code(404);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

$pageTitle = '404 - Page Not Found · UniSwap';
require_once __DIR__ . '/includes/header.php';
?>

<div class="container-xl py-5 text-center my-md-5">
    <div class="row justify-content-center">
        <div class="col-lg-6 col-md-8">
            <div class="brand-icon-box mx-auto mb-4" style="width: 100px; height: 100px; font-size: 3rem; background: #fee2e2; color: #dc2626;">
                <i class="bi bi-compass"></i>
            </div>
            
            <h1 class="display-3 fw-extrabold text-dark mb-2">404</h1>
            <h3 class="fw-bold text-dark mb-3">Item or Page Not Found</h3>
            <p class="text-secondary mb-4 lead">
                The product, user, or page you are looking for might have been sold, removed by its owner, or had its link updated.
            </p>

            <form action="<?= url('products/browse.php') ?>" method="GET" class="mb-4">
                <div class="input-group input-group-lg shadow-sm">
                    <span class="input-group-text bg-white border-end-0"><i class="bi bi-search text-muted"></i></span>
                    <input type="text" name="q" class="form-control border-start-0 ps-0" placeholder="Search textbooks, calculators, laptops...">
                    <button class="btn btn-primary px-4 fw-semibold" type="submit">Search</button>
                </div>
            </form>

            <div class="d-flex justify-content-center gap-3 flex-wrap">
                <a href="<?= url('') ?>" class="btn btn-primary px-4 py-2">
                    <i class="bi bi-house-door me-1"></i> Return Home
                </a>
                <a href="<?= url('products/browse.php') ?>" class="btn btn-outline-secondary px-4 py-2">
                    <i class="bi bi-grid me-1"></i> Browse Marketplace
                </a>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
