<?php
/**
 * UniSwap - Marketplace Browse & Live Search
 * Dynamic filtering, fulltext search, deal rating badges, and no-reload AJAX pagination
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/functions.php';

$db = get_db();

// Fetch categories with active product counts
$catStmt = $db->query("
    SELECT c.*, COUNT(p.id) AS product_count
    FROM categories c
    LEFT JOIN products p ON c.id = p.category_id AND p.status = 'available'
    GROUP BY c.id
    ORDER BY c.name ASC
");
$categories = $catStmt->fetchAll();

$initialQuery    = trim($_GET['q'] ?? '');
$initialCategory = trim($_GET['category'] ?? 'all');
$initialFilter   = trim($_GET['filter'] ?? '');

$pageTitle = 'Browse Campus Marketplace';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container py-4">
    <!-- Top Filter Bar -->
    <div class="row align-items-center mb-4 g-3">
        <div class="col-lg-8">
            <h3 class="fw-bold text-dark mb-1">Campus Marketplace</h3>
            <p class="text-secondary small mb-0">Browse second-hand essentials listed by verified students across JECRC University</p>
        </div>
        <div class="col-lg-4 text-lg-end">
            <a href="<?= url('products/create.php') ?>" class="btn btn-primary px-3 shadow-sm">
                <i class="bi bi-plus-circle-fill me-1"></i> Post a Listing
            </a>
        </div>
    </div>

    <div class="row g-4">
        <!-- Sidebar Filters -->
        <div class="col-lg-3">
            <div class="card card-uniswap border-0 shadow-sm p-3 mb-4">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h6 class="fw-bold mb-0 text-dark"><i class="bi bi-funnel me-1 text-primary"></i> Filter Items</h6>
                    <button type="button" class="btn btn-link btn-sm p-0 text-danger text-decoration-none small" id="resetFiltersBtn">Reset</button>
                </div>

                <!-- Text Search -->
                <div class="mb-3">
                    <label for="filterKeyword" class="form-label small fw-semibold">Keyword</label>
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-light"><i class="bi bi-search"></i></span>
                        <input type="text" id="filterKeyword" class="form-control" placeholder="Search title or tags..." value="<?= e($initialQuery) ?>">
                    </div>
                </div>

                <!-- Category Filter -->
                <div class="mb-3">
                    <label for="filterCategory" class="form-label small fw-semibold">Category</label>
                    <select id="filterCategory" class="form-select form-select-sm">
                        <option value="all" <?= $initialCategory === 'all' ? 'selected' : '' ?>>All Categories</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= e($cat['slug']) ?>" <?= $initialCategory === $cat['slug'] ? 'selected' : '' ?>>
                                <?= e($cat['name']) ?> (<?= (int)$cat['product_count'] ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Price Range -->
                <div class="mb-3">
                    <label for="filterMinPrice" class="form-label small fw-semibold">Price Range (₹)</label>
                    <div class="row g-2">
                        <div class="col-6">
                            <input type="number" id="filterMinPrice" class="form-control form-control-sm" placeholder="Min ₹" min="0" aria-label="Minimum price">
                        </div>
                        <div class="col-6">
                            <input type="number" id="filterMaxPrice" class="form-control form-control-sm" placeholder="Max ₹" min="0" aria-label="Maximum price">
                        </div>
                    </div>
                </div>

                <!-- Condition Filter -->
                <div class="mb-3">
                    <div class="form-label small fw-semibold">Item Condition</div>
                    <div class="d-flex flex-column gap-1 small">
                        <div class="form-check">
                            <input class="form-check-input condition-checkbox" type="checkbox" value="new" id="condNew">
                            <label class="form-check-label" for="condNew">Brand New</label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input condition-checkbox" type="checkbox" value="like_new" id="condLikeNew">
                            <label class="form-check-label" for="condLikeNew">Like New</label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input condition-checkbox" type="checkbox" value="good" id="condGood">
                            <label class="form-check-label" for="condGood">Good Condition</label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input condition-checkbox" type="checkbox" value="fair" id="condFair">
                            <label class="form-check-label" for="condFair">Fair</label>
                        </div>
                    </div>
                </div>

                <!-- Trust Flags -->
                <div class="mb-2 border-top pt-3">
                    <div class="form-label small fw-semibold">Trust & Verification</div>
                    <div class="form-check small mb-2">
                        <input class="form-check-input" type="checkbox" id="filterVerifiedSeller" <?= $initialFilter === 'verified_seller' ? 'checked' : '' ?>>
                        <label class="form-check-label d-flex align-items-center gap-1" for="filterVerifiedSeller">
                            <i class="bi bi-patch-check-fill text-primary"></i> Verified Sellers Only
                        </label>
                    </div>
                    <div class="form-check small">
                        <input class="form-check-input" type="checkbox" id="filterHasProof" <?= $initialFilter === 'has_proof' ? 'checked' : '' ?>>
                        <label class="form-check-label d-flex align-items-center gap-1" for="filterHasProof">
                            <i class="bi bi-file-earmark-check-fill text-success"></i> Has Verified Bill / Proof
                        </label>
                    </div>
                </div>
            </div>
        </div>

        <!-- Product Grid & Results Area -->
        <div class="col-lg-9">
            <!-- Top Controls Strip -->
            <div class="card card-uniswap border-0 shadow-sm p-3 mb-4">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div class="small text-secondary fw-semibold">
                        <span id="resultsCount">Loading campus items...</span>
                    </div>

                    <div class="d-flex align-items-center gap-2">
                        <label for="sortSelect" class="small text-muted mb-0 me-1">Sort by:</label>
                        <select id="sortSelect" class="form-select form-select-sm" style="width: auto;">
                            <option value="newest">Newest Listings</option>
                            <option value="price_asc">Price: Low to High</option>
                            <option value="price_desc">Price: High to Low</option>
                            <option value="views">Most Popular</option>
                        </select>
                    </div>
                </div>
            </div>

            <!-- Loading Skeleton Grid (shown during fetch) -->
            <div id="loadingSkeletons" class="row g-4 d-none">
                <?php for ($i = 0; $i < 6; $i++): ?>
                    <div class="col-md-4 col-sm-6">
                        <div class="skeleton-card">
                            <div class="skeleton-box skeleton-img"></div>
                            <div class="skeleton-box skeleton-text"></div>
                            <div class="skeleton-box skeleton-text short"></div>
                        </div>
                    </div>
                <?php endfor; ?>
            </div>

            <!-- Real Product Cards Grid -->
            <div id="productsGrid" class="row g-4"></div>

            <!-- Empty State Container -->
            <div id="emptyState" class="text-center py-5 d-none">
                <div class="mb-3 text-muted">
                    <i class="bi bi-search" style="font-size: 3.5rem;"></i>
                </div>
                <h5 class="fw-bold text-dark">No campus listings found</h5>
                <p class="text-secondary small mx-auto mb-3" style="max-width: 420px;">
                    Try clearing or widening your filter parameters, or be the first student to list this item!
                </p>
                <button type="button" class="btn btn-outline-primary btn-sm" id="emptyClearBtn">Clear All Filters</button>
            </div>

            <!-- AJAX Pagination Controls -->
            <div id="paginationContainer" class="d-flex justify-content-center mt-5 mb-3"></div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const keywordInput   = document.getElementById('filterKeyword');
    const categorySelect = document.getElementById('filterCategory');
    const minPriceInput  = document.getElementById('filterMinPrice');
    const maxPriceInput  = document.getElementById('filterMaxPrice');
    const condCheckboxes = document.querySelectorAll('.condition-checkbox');
    const verifiedSellerCheck = document.getElementById('filterVerifiedSeller');
    const hasProofCheck  = document.getElementById('filterHasProof');
    const sortSelect     = document.getElementById('sortSelect');
    const resetBtn       = document.getElementById('resetFiltersBtn');
    const emptyClearBtn  = document.getElementById('emptyClearBtn');

    const productsGrid        = document.getElementById('productsGrid');
    const loadingSkeletons    = document.getElementById('loadingSkeletons');
    const emptyState          = document.getElementById('emptyState');
    const resultsCount        = document.getElementById('resultsCount');
    const paginationContainer = document.getElementById('paginationContainer');

    let currentPage = 1;
    let debounceTimer;

    function getSelectedConditions() {
        return Array.from(condCheckboxes)
            .filter(cb => cb.checked)
            .map(cb => cb.value)
            .join(',');
    }

    async function loadProducts(page = 1) {
        currentPage = page;
        loadingSkeletons.classList.remove('d-none');
        productsGrid.classList.add('d-none');
        emptyState.classList.add('d-none');

        const params = new URLSearchParams({
            q: keywordInput.value.trim(),
            category: categorySelect.value,
            min_price: minPriceInput.value,
            max_price: maxPriceInput.value,
            condition: getSelectedConditions(),
            verified_seller: verifiedSellerCheck.checked ? 'true' : 'false',
            has_proof: hasProofCheck.checked ? 'true' : 'false',
            sort: sortSelect.value,
            page: currentPage
        });

        const res = await UniSwap.fetch(`${window.UNISWAP_BASE_URL}/api/search.php?${params.toString()}`);
        loadingSkeletons.classList.add('d-none');

        if (res.success && res.data) {
            const data = res.data;
            resultsCount.textContent = `Showing ${data.items.length} of ${data.total} campus listings`;

            if (data.items.length === 0) {
                emptyState.classList.remove('d-none');
                paginationContainer.innerHTML = '';
                return;
            }

            productsGrid.innerHTML = data.items.map(item => renderProductCard(item)).join('');
            productsGrid.classList.remove('d-none');
            renderPagination(data.page, data.total_pages);
        } else {
            resultsCount.textContent = 'Error loading listings.';
        }
    }

    function renderProductCard(item) {
        const esc = window.UniSwap ? UniSwap.escapeHtml : (s => String(s ?? ''));
        const deal = item.deal_badge || { bs_badge: 'bg-primary', icon: 'bi-tag-fill', label: 'Fair Price' };
        const productId = Number(item.id);
        return `
            <div class="col-md-4 col-sm-6">
                <div class="product-card">
                    <div class="product-img-wrapper">
                        <img src="${esc(item.image)}" class="product-img" alt="${esc(item.title)}" loading="lazy">
                        <button type="button" class="wishlist-btn wishlist-toggle-btn ${item.is_wishlisted ? 'active' : ''}" data-product-id="${productId}" title="Save to Wishlist" aria-label="Save ${esc(item.title)} to wishlist">
                            <i class="bi ${item.is_wishlisted ? 'bi-heart-fill text-danger' : 'bi-heart'}"></i>
                        </button>
                        <div class="product-deal-tag">
                            <span class="${esc(deal.bs_badge)} text-white fw-bold px-2 py-1 rounded-pill" style="font-size:0.65rem;">
                                <i class="bi ${esc(deal.icon)}"></i> ${esc(deal.label)}
                            </span>
                        </div>
                    </div>
                    <div class="product-content">
                        <div class="d-flex justify-content-between align-items-baseline mb-1">
                            <div class="product-price">${esc(item.formatted_price)}</div>
                            <div class="product-orig-price">${esc(item.formatted_orig_price)}</div>
                        </div>
                        <h6 class="fw-semibold text-dark mb-1 text-truncate">
                            <a href="${window.UNISWAP_BASE_URL}/products/view.php?id=${productId}" class="text-dark text-decoration-none">${esc(item.title)}</a>
                        </h6>
                        <div class="d-flex align-items-center gap-1 small text-muted mb-2">
                            <span>${esc(item.seller_name)}</span>
                            ${item.seller_verified ? '<i class="bi bi-patch-check-fill text-primary" title="Verified Student"></i>' : ''}
                            <span class="ms-auto d-flex align-items-center gap-1">
                                <span class="text-warning fw-semibold" style="font-size:0.75rem;" title="Seller Rating">
                                    <i class="bi bi-star-fill"></i> ${item.seller_reviews_count > 0 ? `${Number(item.seller_rating).toFixed(1)} (${Number(item.seller_reviews_count)})` : 'New'}
                                </span>
                                ${item.has_proof ? '<span class="badge bg-success-subtle text-success border" style="font-size:0.65rem;">Proof</span>' : ''}
                            </span>
                        </div>
                        <div class="d-flex justify-content-between align-items-center mt-auto pt-2 border-top small text-muted" style="font-size:0.75rem;">
                            <span><i class="bi bi-geo-alt"></i> ${esc(item.campus_location)}</span>
                            <span>${esc(item.time_ago)}</span>
                        </div>
                    </div>
                </div>
            </div>
        `;
    }

    function renderPagination(current, total) {
        if (total <= 1) {
            paginationContainer.innerHTML = '';
            return;
        }

        let html = '<ul class="pagination pagination-sm shadow-sm" style="border-radius:12px;">';

        // Prev
        html += `<li class="page-item ${current === 1 ? 'disabled' : ''}">
            <button class="page-link" data-page="${current - 1}">&laquo; Prev</button>
        </li>`;

        for (let p = 1; p <= total; p++) {
            if (p === 1 || p === total || (p >= current - 1 && p <= current + 1)) {
                html += `<li class="page-item ${p === current ? 'active' : ''}">
                    <button class="page-link" data-page="${p}">${p}</button>
                </li>`;
            } else if (p === current - 2 || p === current + 2) {
                html += `<li class="page-item disabled"><span class="page-link">...</span></li>`;
            }
        }

        // Next
        html += `<li class="page-item ${current === total ? 'disabled' : ''}">
            <button class="page-link" data-page="${current + 1}">Next &raquo;</button>
        </li>`;

        html += '</ul>';
        paginationContainer.innerHTML = html;
    }

    paginationContainer.addEventListener('click', (e) => {
        const btn = e.target.closest('.page-link');
        if (btn && btn.dataset.page) {
            e.preventDefault();
            const p = parseInt(btn.dataset.page);
            if (p > 0 && p !== currentPage) {
                loadProducts(p);
                window.scrollTo({ top: 120, behavior: 'smooth' });
            }
        }
    });

    function triggerDebouncedSearch() {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(() => loadProducts(1), 250);
    }

    keywordInput.addEventListener('input', triggerDebouncedSearch);
    categorySelect.addEventListener('change', () => loadProducts(1));
    minPriceInput.addEventListener('input', triggerDebouncedSearch);
    maxPriceInput.addEventListener('input', triggerDebouncedSearch);
    sortSelect.addEventListener('change', () => loadProducts(1));
    verifiedSellerCheck.addEventListener('change', () => loadProducts(1));
    hasProofCheck.addEventListener('change', () => loadProducts(1));
    condCheckboxes.forEach(cb => cb.addEventListener('change', () => loadProducts(1)));

    function resetFilters() {
        keywordInput.value = '';
        categorySelect.value = 'all';
        minPriceInput.value = '';
        maxPriceInput.value = '';
        verifiedSellerCheck.checked = false;
        hasProofCheck.checked = false;
        condCheckboxes.forEach(cb => cb.checked = cb.value === 'good');
        sortSelect.value = 'newest';
        loadProducts(1);
    }

    resetBtn.addEventListener('click', resetFilters);
    emptyClearBtn.addEventListener('click', resetFilters);

    // Initial load
    loadProducts(1);
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
