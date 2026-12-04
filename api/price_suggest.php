<?php
/**
 * UniSwap API - Live Price Suggestion & Valuation Endpoint
 * Returns algorithmic depreciation range, condition factors, and market deal classification
 */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/price_engine.php';

$categoryId    = (int)($_REQUEST['category_id'] ?? 0);
$purchaseYear  = (int)($_REQUEST['purchase_year'] ?? date('Y'));
$condition     = trim($_REQUEST['condition'] ?? 'good');
$originalPrice = (float)($_REQUEST['claimed_original_price'] ?? 0);
$isVerified    = !empty($_REQUEST['is_verified_proof']) && $_REQUEST['is_verified_proof'] !== 'false';
$title         = trim($_REQUEST['title'] ?? '');
$productId     = !empty($_REQUEST['product_id']) ? (int)$_REQUEST['product_id'] : null;
$askingPrice   = isset($_REQUEST['price']) ? (float)$_REQUEST['price'] : 0.0;

if ($categoryId <= 0 || $originalPrice <= 0) {
    echo json_encode([
        'success' => false,
        'message' => 'Please provide valid category and original purchase price to calculate suggestions.'
    ]);
    exit;
}

try {
    $suggestion = PriceEngine::suggest(
        $categoryId,
        $purchaseYear,
        $condition,
        $originalPrice,
        $isVerified,
        $title,
        $productId
    );

    // Deal evaluation if user entered an asking price
    $dealEvaluation = null;
    if ($askingPrice > 0) {
        $dealEvaluation = PriceEngine::evaluateDeal($askingPrice, $suggestion['min_price'], $suggestion['max_price']);
    }

    // Price mismatch check if product ID exists or against historical verified records
    $mismatch = ['mismatch' => false, 'message' => ''];
    if ($productId) {
        $mismatch = PriceEngine::checkPriceMismatch($originalPrice, $productId);
    }

    echo json_encode([
        'success' => true,
        'data'    => array_merge($suggestion, [
            'deal_evaluation'  => $dealEvaluation,
            'mismatch_warning' => $mismatch
        ])
    ]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => safe_error_message($e, 'Error computing price suggestion')
    ]);
}
