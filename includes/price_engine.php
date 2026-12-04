<?php
/**
 * UniSwap - Algorithmic Price Transparency & Suggestion Engine
 * Calculates depreciation, condition multipliers, history blending, and market fairness tags
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';

class PriceEngine {
    // Condition multipliers defined by project specification
    public const CONDITION_MULTIPLIERS = [
        'new'      => 0.95,
        'like_new' => 0.85,
        'good'     => 0.70,
        'fair'     => 0.55,
        'poor'     => 0.40
    ];

    /**
     * Calculate price recommendation and market valuation
     */
    public static function suggest(
        int $categoryId,
        int $purchaseYear,
        string $condition,
        float $originalPrice,
        bool $isVerifiedProof = false,
        string $title = '',
        ?int $productId = null,
        ?PDO $pdo = null
    ): array {
        $db = $pdo ?? get_db();
        $currentYear = (int)date('Y');
        $age = max(0, $currentYear - $purchaseYear);

        // Fetch category depreciation rate
        $stmtCat = $db->prepare("SELECT name, depreciation_rate_per_year FROM categories WHERE id = ? LIMIT 1");
        $stmtCat->execute([$categoryId]);
        $category = $stmtCat->fetch();

        $depreciationRate = $category ? (float)$category['depreciation_rate_per_year'] : 0.18;
        $categoryName = $category ? $category['name'] : 'Item';

        // Apply condition multiplier
        $conditionKey = strtolower(trim($condition));
        $conditionMultiplier = self::CONDITION_MULTIPLIERS[$conditionKey] ?? 0.70;

        // Trust factor: 1.0 if proof is verified by admin, else 0.8
        $trustFactor = $isVerifiedProof ? 1.0 : 0.80;
        $effectiveOriginal = $originalPrice * $trustFactor;

        // Base Depreciation Formula: base = original * (1 - rate)^age * condition_multiplier
        $depreciationFactor = pow(max(0.1, 1 - $depreciationRate), $age);
        $basePrice = $effectiveOriginal * $depreciationFactor * $conditionMultiplier;

        // Query historical sold items in same category for campus market blending
        $comparablePrices = self::getComparableSoldPrices($db, $categoryId, $title, $productId);
        $hasComparables = count($comparablePrices) >= 3;
        $medianSold = 0.0;

        if ($hasComparables) {
            $medianSold = self::calculateMedian($comparablePrices);
            // Blend: final = 0.6 * base + 0.4 * median_sold
            $finalRecommended = (0.60 * $basePrice) + (0.40 * $medianSold);
            $blendNote = sprintf(
                "Blended with median campus sale price of %s across %d comparable items.",
                '₹' . number_format($medianSold, 0),
                count($comparablePrices)
            );
        } else {
            $finalRecommended = $basePrice;
            $blendNote = "Calculated using category annual depreciation rate (" . ($depreciationRate * 100) . "%) and physical condition.";
        }

        // Avoid sub-zero or unrealistic values
        $finalRecommended = max(50, round($finalRecommended));
        $minRange = max(50, round($finalRecommended * 0.88));
        $maxRange = max($minRange + 50, round($finalRecommended * 1.12));

        // Format user-friendly explanation
        $conditionLabels = [
            'new'      => 'Brand New',
            'like_new' => 'Like New',
            'good'     => 'Good Condition',
            'fair'     => 'Fair Condition',
            'poor'     => 'Heavily Used'
        ];
        $condLabel = $conditionLabels[$conditionKey] ?? 'Standard Condition';

        $explanation = sprintf(
            "Based on %d year(s) of ownership in %s (%d%%/yr depreciation) and '%s' multiplier (%d%%). %s%s",
            $age,
            $categoryName,
            round($depreciationRate * 100),
            $condLabel,
            round($conditionMultiplier * 100),
            (!$isVerifiedProof ? " Includes a 20% adjustment for unverified claimed price. " : " Full original invoice trust applied. "),
            $blendNote
        );

        return [
            'recommended_price'     => $finalRecommended,
            'min_price'             => $minRange,
            'max_price'             => $maxRange,
            'explanation'           => $explanation,
            'depreciation_rate'     => $depreciationRate,
            'age_years'             => $age,
            'condition_multiplier'  => $conditionMultiplier,
            'trust_factor'          => $trustFactor,
            'comparables_count'     => count($comparablePrices),
            'median_sold'           => $medianSold
        ];
    }

    /**
     * Determine market deal badge based on listed price vs suggested range
     */
    public static function evaluateDeal(float $listedPrice, float $minRange, float $maxRange): array {
        if ($listedPrice < $minRange) {
            return [
                'tag'         => 'good_deal',
                'label'       => 'Good Deal',
                'badge_class' => 'bg-emerald-600 text-white',
                'bs_badge'    => 'bg-success',
                'icon'        => 'bi-tag-fill'
            ];
        } elseif ($listedPrice <= $maxRange) {
            return [
                'tag'         => 'fair_price',
                'label'       => 'Fair Price',
                'badge_class' => 'bg-indigo-600 text-white',
                'bs_badge'    => 'bg-primary',
                'icon'        => 'bi-check-circle-fill'
            ];
        } else {
            return [
                'tag'         => 'above_market',
                'label'       => 'Above Market',
                'badge_class' => 'bg-amber-600 text-white',
                'bs_badge'    => 'bg-warning text-dark',
                'icon'        => 'bi-exclamation-triangle-fill'
            ];
        }
    }

    /**
     * Check for Price Mismatch Warning:
     * When claimed original price is > 30% above the highest verified record in product history
     */
    public static function checkPriceMismatch(
        float $claimedOriginalPrice,
        int $productId,
        ?PDO $pdo = null
    ): array {
        $db = $pdo ?? get_db();

        $stmt = $db->prepare("
            SELECT MAX(sale_price) as max_verified
            FROM product_history
            WHERE product_id = ? AND (source = 'uniswap' OR proof_id IS NOT NULL)
        ");
        $stmt->execute([$productId]);
        $row = $stmt->fetch();

        $maxVerified = $row && $row['max_verified'] ? (float)$row['max_verified'] : null;

        if ($maxVerified !== null && $maxVerified > 0) {
            $threshold = $maxVerified * 1.30;
            if ($claimedOriginalPrice > $threshold) {
                return [
                    'mismatch'      => true,
                    'highest_price' => $maxVerified,
                    'message'       => sprintf(
                        'Price Mismatch Warning: Claimed original price (₹%s) exceeds the highest verified historical price (₹%s) by more than 30%%.',
                        number_format($claimedOriginalPrice, 0),
                        number_format($maxVerified, 0)
                    )
                ];
            }
        }

        return ['mismatch' => false, 'highest_price' => $maxVerified, 'message' => ''];
    }

    /**
     * Retrieve comparable sold prices from database
     */
    private static function getComparableSoldPrices(PDO $db, int $categoryId, string $title, ?int $excludeProductId): array {
        try {
            $words = array_filter(explode(' ', preg_replace('/[^a-zA-Z0-9]/', ' ', $title)));
            $keyword = !empty($words) ? array_shift($words) : '';

            $sql = "
                SELECT h.sale_price
                FROM product_history h
                JOIN products p ON h.product_id = p.id
                WHERE p.category_id = ?
            ";
            $params = [$categoryId];

            if ($excludeProductId) {
                $sql .= " AND p.id != ?";
                $params[] = $excludeProductId;
            }

            if (strlen($keyword) >= 3) {
                $sql .= " AND p.title LIKE ?";
                $params[] = '%' . $keyword . '%';
            }

            $sql .= " ORDER BY h.recorded_at DESC LIMIT 20";

            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            $prices = $stmt->fetchAll(PDO::FETCH_COLUMN);

            return array_map('floatval', $prices);
        } catch (Exception $e) {
            return [];
        }
    }

    /**
     * Calculate median value of an array of numbers
     */
    private static function calculateMedian(array $numbers): float {
        sort($numbers);
        $count = count($numbers);
        if ($count === 0) {
            return 0.0;
        }

        $mid = floor($count / 2);
        if ($count % 2 === 0) {
            return ($numbers[$mid - 1] + $numbers[$mid]) / 2.0;
        }

        return (float)$numbers[$mid];
    }
}
