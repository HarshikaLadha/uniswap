<?php
/**
 * UniSwap API - Live Search & Filter Endpoint
 * Debounced search, multi-attribute filtering, deal valuation, and pagination
 */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/price_engine.php';

$db = get_db();
$currentUser = current_user();

$q            = trim($_GET['q'] ?? '');
$categorySlug = trim($_GET['category'] ?? '');
$minPrice     = isset($_GET['min_price']) && is_numeric($_GET['min_price']) ? (float)$_GET['min_price'] : 0.0;
$maxPrice     = isset($_GET['max_price']) && is_numeric($_GET['max_price']) ? (float)$_GET['max_price'] : 100000.0;
$conditions   = !empty($_GET['condition']) ? (is_array($_GET['condition']) ? $_GET['condition'] : explode(',', $_GET['condition'])) : [];
$verifiedOnly = !empty($_GET['verified_seller']) && $_GET['verified_seller'] !== 'false';
$hasProofOnly = !empty($_GET['has_proof']) && $_GET['has_proof'] !== 'false';
$sort         = trim($_GET['sort'] ?? 'newest');
$page         = max(1, (int)($_GET['page'] ?? 1));
$perPage      = 12;
$offset       = ($page - 1) * $perPage;

$whereClauses = ["p.status = 'available'"];
$params       = [];

// 1. Fulltext / Text Search
if (!empty($q)) {
    // Attempt FULLTEXT match or fallback to LIKE
    $whereClauses[] = "(MATCH(p.title, p.description) AGAINST(? IN BOOLEAN MODE) OR p.title LIKE ? OR c.name LIKE ?)";
    $params[] = $q . '*';
    $params[] = '%' . $q . '%';
    $params[] = '%' . $q . '%';
}

// 2. Category Filter
if (!empty($categorySlug) && $categorySlug !== 'all') {
    $whereClauses[] = "c.slug = ?";
    $params[] = $categorySlug;
}

// 3. Price Filter
if ($minPrice > 0) {
    $whereClauses[] = "p.price >= ?";
    $params[] = $minPrice;
}
if ($maxPrice > 0 && $maxPrice < 100000) {
    $whereClauses[] = "p.price <= ?";
    $params[] = $maxPrice;
}

// 4. Condition Filter
if (!empty($conditions)) {
    $validConds = array_intersect($conditions, ['new', 'like_new', 'good', 'fair', 'poor']);
    if (!empty($validConds)) {
        $inPlaceholders = implode(',', array_fill(0, count($validConds), '?'));
        $whereClauses[] = "p.condition IN ({$inPlaceholders})";
        foreach ($validConds as $vc) {
            $params[] = $vc;
        }
    }
}

// 5. Verified Seller Filter
if ($verifiedOnly) {
    $whereClauses[] = "u.verification_status = 'verified'";
}

// 6. Has Purchase Proof Filter
if ($hasProofOnly) {
    $whereClauses[] = "EXISTS (SELECT 1 FROM purchase_proofs WHERE product_id = p.id)";
}

$whereSql = "WHERE " . implode(' AND ', $whereClauses);

// 7. Sorting
$orderSql = match($sort) {
    'price_asc'  => 'ORDER BY p.price ASC',
    'price_desc' => 'ORDER BY p.price DESC',
    'views'      => 'ORDER BY p.views DESC',
    default      => 'ORDER BY p.id DESC'
};

try {
    // Count total matches
    $countSql = "
        SELECT COUNT(p.id)
        FROM products p
        JOIN categories c ON p.category_id = c.id
        JOIN users u ON p.seller_id = u.id
        {$whereSql}
    ";
    $countStmt = $db->prepare($countSql);
    $countStmt->execute($params);
    $totalRecords = (int)$countStmt->fetchColumn();

    // Fetch paginated results
    $querySql = "
        SELECT p.id, p.title, p.price, p.claimed_original_price, p.original_price_status,
               p.purchase_year, p.condition, p.campus_location, p.views, p.created_at,
               c.id AS category_id, c.name AS category_name, c.slug AS category_slug, c.depreciation_rate_per_year,
               u.id AS seller_id, u.full_name AS seller_name, u.verification_status AS seller_verification_status,
               (SELECT COALESCE(ROUND(AVG(r.rating), 1), 0) FROM reviews r WHERE r.reviewee_id = u.id) AS seller_rating,
               (SELECT COUNT(*) FROM reviews r WHERE r.reviewee_id = u.id) AS seller_reviews_count,
               (SELECT image_path FROM product_images WHERE product_id = p.id ORDER BY is_primary DESC, id ASC LIMIT 1) AS image_path,
               (SELECT thumbnail_path FROM product_images WHERE product_id = p.id ORDER BY is_primary DESC, id ASC LIMIT 1) AS thumbnail_path,
               EXISTS (SELECT 1 FROM purchase_proofs WHERE product_id = p.id) AS has_proof
        FROM products p
        JOIN categories c ON p.category_id = c.id
        JOIN users u ON p.seller_id = u.id
        {$whereSql}
        {$orderSql}
        LIMIT {$perPage} OFFSET {$offset}
    ";

    $stmt = $db->prepare($querySql);
    $stmt->execute($params);
    $items = $stmt->fetchAll();

    // Pre-fetch user's wishlist IDs
    $userWishlistIds = [];
    if ($currentUser) {
        $wStmt = $db->prepare("SELECT product_id FROM wishlists WHERE user_id = ?");
        $wStmt->execute([$currentUser['id']]);
        $userWishlistIds = $wStmt->fetchAll(PDO::FETCH_COLUMN);
    }

    $formattedItems = [];
    foreach ($items as $item) {
        // Quick calculate deal badge
        $suggest = PriceEngine::suggest(
            (int)$item['category_id'],
            (int)$item['purchase_year'],
            $item['condition'],
            (float)$item['claimed_original_price'],
            (bool)$item['has_proof'],
            $item['title'],
            (int)$item['id'],
            $db
        );

        $deal = PriceEngine::evaluateDeal((float)$item['price'], $suggest['min_price'], $suggest['max_price']);

        $formattedItems[] = [
            'id'                     => (int)$item['id'],
            'title'                  => $item['title'],
            'price'                  => (float)$item['price'],
            'formatted_price'        => format_price($item['price']),
            'claimed_original_price' => (float)$item['claimed_original_price'],
            'formatted_orig_price'   => format_price($item['claimed_original_price']),
            'condition'              => $item['condition'],
            'condition_label'        => ucwords(str_replace('_', ' ', $item['condition'])),
            'campus_location'        => $item['campus_location'],
            'image'                  => asset($item['thumbnail_path'] ?: ($item['image_path'] ?: 'assets/img/demo/cycle_1.jpg')),
            'category_name'          => $item['category_name'],
            'seller_name'            => $item['seller_name'],
            'seller_verified'        => $item['seller_verification_status'] === 'verified',
            'seller_rating'          => (float)$item['seller_rating'],
            'seller_reviews_count'   => (int)$item['seller_reviews_count'],
            'has_proof'              => (bool)$item['has_proof'],
            'is_wishlisted'          => in_array($item['id'], $userWishlistIds),
            'deal_badge'             => $deal,
            'time_ago'               => time_ago($item['created_at'])
        ];
    }

    $totalPages = ceil($totalRecords / $perPage);

    echo json_encode([
        'success' => true,
        'data'    => [
            'items'        => $formattedItems,
            'total'        => $totalRecords,
            'page'         => $page,
            'total_pages'  => $totalPages,
            'has_more'     => $page < $totalPages
        ]
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => safe_error_message($e, 'Search query failed')
    ]);
}
