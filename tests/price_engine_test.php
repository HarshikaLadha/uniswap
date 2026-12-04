<?php
/**
 * UniSwap - Automated Unit Tests for Algorithmic Price Transparency Engine
 * Tests depreciation rates, age curves, condition multipliers, trust factors,
 * historical market blending, deal quality ratings, and price mismatch detection.
 */

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('Forbidden: CLI execution only.');
}

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/price_engine.php';

class PriceEngineTestRunner {
    private PDO $db;
    private int $passCount = 0;
    private int $failCount = 0;
    private array $testResults = [];

    public function __construct() {
        $this->db = get_db();
    }

    private function assert(string $testName, bool $condition, string $detail = ''): void {
        if ($condition) {
            $this->passCount++;
            $this->testResults[] = ['status' => 'PASS', 'name' => $testName, 'detail' => $detail];
            echo "  [\033[32mPASS\033[0m] {$testName}\n";
        } else {
            $this->failCount++;
            $this->testResults[] = ['status' => 'FAIL', 'name' => $testName, 'detail' => $detail];
            echo "  [\033[31mFAIL\033[0m] {$testName} - {$detail}\n";
        }
    }

    public function runAll(): bool {
        echo "========================================================\n";
        echo " UniSwap Price Transparency Engine - Unit Test Suite\n";
        echo " Running at: " . date('Y-m-d H:i:s') . "\n";
        echo "========================================================\n\n";

        $this->testDepreciationRate();
        $this->testOwnershipAge();
        $this->testConditionMultipliers();
        $this->testTrustFactor();
        $this->testFairPriceRange();
        $this->testComparableSoldItemsBlending();
        $this->testDealQualityEvaluation();
        $this->testPriceMismatchDetection();

        echo "\n--------------------------------------------------------\n";
        echo sprintf(" Results: %d Total | \033[32m%d Passed\033[0m | \033[31m%d Failed\033[0m\n", 
            $this->passCount + $this->failCount, $this->passCount, $this->failCount);
        echo "--------------------------------------------------------\n";

        return $this->failCount === 0;
    }

    /**
     * Test Case 1: Category Depreciation Rate Application
     */
    private function testDepreciationRate(): void {
        // Fetch category with known depreciation rate (clothing = 0.30)
        $stmt = $this->db->prepare("SELECT id, depreciation_rate_per_year, name FROM categories WHERE slug = 'clothing' LIMIT 1");
        $stmt->execute();
        $cat = $stmt->fetch();
        $catId = (int)$cat['id'];
        $rate = (float)$cat['depreciation_rate_per_year'];

        $currentYear = (int)date('Y');
        $purchaseYear = $currentYear - 1; // 1 year old
        $originalPrice = 1000.0;

        // Condition 'new' (multiplier 0.95), verified proof (trust 1.0)
        $res = PriceEngine::suggest($catId, $purchaseYear, 'new', $originalPrice, true, 'UniqueUnitTestClothing', null, $this->db);

        $expectedBase = $originalPrice * (1.0 - $rate) * 0.95;
        $expectedRounded = round($expectedBase);

        $this->assert(
            "Test 1: Depreciation Rate Application (Category: {$cat['name']}, Rate: {$rate})",
            abs($res['recommended_price'] - $expectedRounded) <= 1.0,
            "Expected ~{$expectedRounded}, got {$res['recommended_price']}"
        );
    }

    /**
     * Test Case 2: Ownership Age Scaling
     */
    private function testOwnershipAge(): void {
        // Fetch category with known depreciation rate (appliances = 0.20)
        $stmt = $this->db->prepare("SELECT id, depreciation_rate_per_year, name FROM categories WHERE slug = 'appliances' LIMIT 1");
        $stmt->execute();
        $cat = $stmt->fetch();
        $catId = (int)$cat['id'];
        $rate = (float)$cat['depreciation_rate_per_year'];

        $currentYear = (int)date('Y');
        $ageYears = 3;
        $purchaseYear = $currentYear - $ageYears;
        $originalPrice = 5000.0;

        $res = PriceEngine::suggest($catId, $purchaseYear, 'good', $originalPrice, true, 'UniqueUnitTestApplianceAge', null, $this->db);

        $expectedFactor = pow(1.0 - $rate, $ageYears);
        $expectedBase = round($originalPrice * $expectedFactor * 0.70); // good = 0.70

        $this->assert(
            "Test 2: Ownership Age Scaling (Category: {$cat['name']}, Age: {$ageYears} yrs, Compound: " . round($expectedFactor, 4) . ")",
            $res['age_years'] === $ageYears && abs($res['recommended_price'] - $expectedBase) <= 2.0,
            "Expected ~{$expectedBase}, got {$res['recommended_price']} (reported age: {$res['age_years']})"
        );
    }

    /**
     * Test Case 3: Condition Multipliers (new, like_new, good, fair, poor)
     */
    private function testConditionMultipliers(): void {
        $stmt = $this->db->query("SELECT id FROM categories LIMIT 1");
        $catId = (int)$stmt->fetchColumn();

        $currentYear = (int)date('Y');
        $originalPrice = 1000.0;

        $conditions = [
            'new'      => 0.95,
            'like_new' => 0.85,
            'good'     => 0.70,
            'fair'     => 0.55,
            'poor'     => 0.40
        ];

        $allMatch = true;
        $mismatchDetail = '';

        foreach ($conditions as $cond => $multiplier) {
            $res = PriceEngine::suggest($catId, $currentYear, $cond, $originalPrice, true, 'UniqueUnitTestCond', null, $this->db);
            $expected = round($originalPrice * 1.0 * $multiplier); // age 0 => factor 1.0
            if (abs($res['recommended_price'] - $expected) > 1.0 || abs($res['condition_multiplier'] - $multiplier) > 0.001) {
                $allMatch = false;
                $mismatchDetail .= "{$cond}: exp {$expected}, got {$res['recommended_price']}; ";
            }
        }

        $this->assert(
            "Test 3: Condition Multipliers (new 0.95, like_new 0.85, good 0.70, fair 0.55, poor 0.40)",
            $allMatch,
            $mismatchDetail ?: 'All 5 condition multipliers passed exact expected values'
        );
    }

    /**
     * Test Case 4: Trust Factor Penalty for Unverified Original Price
     */
    private function testTrustFactor(): void {
        $stmt = $this->db->query("SELECT id FROM categories LIMIT 1");
        $catId = (int)$stmt->fetchColumn();
        $currentYear = (int)date('Y');
        $originalPrice = 2000.0;

        $resVerified   = PriceEngine::suggest($catId, $currentYear, 'good', $originalPrice, true, 'UniqueUnitTestTrust', null, $this->db);
        $resUnverified = PriceEngine::suggest($catId, $currentYear, 'good', $originalPrice, false, 'UniqueUnitTestTrust', null, $this->db);

        $ratio = $resUnverified['recommended_price'] / $resVerified['recommended_price'];

        $this->assert(
            "Test 4: Proof Trust Factor (1.0 Verified vs 0.80 Unverified)",
            $resVerified['trust_factor'] === 1.0 &&
            $resUnverified['trust_factor'] === 0.80 &&
            abs($ratio - 0.80) <= 0.02,
            "Verified: {$resVerified['recommended_price']}, Unverified: {$resUnverified['recommended_price']}, Ratio: " . round($ratio, 4)
        );
    }

    /**
     * Test Case 5: Fair Price Range Calculation (+/- 12%)
     */
    private function testFairPriceRange(): void {
        $stmt = $this->db->query("SELECT id FROM categories LIMIT 1");
        $catId = (int)$stmt->fetchColumn();
        $currentYear = (int)date('Y');

        $res = PriceEngine::suggest($catId, $currentYear, 'new', 1000.0, true, 'UniqueUnitTestRange', null, $this->db);
        $target = $res['recommended_price'];
        $expectedMin = round($target * 0.88);
        $expectedMax = round($target * 1.12);

        $minDiff = abs($res['min_price'] - $expectedMin);
        $maxDiff = abs($res['max_price'] - $expectedMax);

        $this->assert(
            "Test 5: Fair Price Range (+/- 12% around recommended target)",
            $minDiff <= 1.0 && $maxDiff <= 1.0,
            "Target: {$target}, Range: [{$res['min_price']}, {$res['max_price']}], Expected: [{$expectedMin}, {$expectedMax}]"
        );
    }

    /**
     * Test Case 6: Comparable Sold Items Blending (0.60 Base + 0.40 Median)
     */
    private function testComparableSoldItemsBlending(): void {
        // Ensure clean test setup: create temporary category and 3 sold items
        $tempCatName = 'TestCatBlend_' . uniqid();
        $this->db->prepare("INSERT INTO categories (name, slug, depreciation_rate_per_year) VALUES (?, ?, 0.20)")
                 ->execute([$tempCatName, 'test-cat-blend-' . uniqid()]);
        $testCatId = (int)$this->db->lastInsertId();

        // Create 3 dummy products and sold history records with known prices: 400, 600, 800 (median = 600)
        $sellerId = (int)$this->db->query("SELECT id FROM users LIMIT 1")->fetchColumn();
        $prodIds = [];
        $soldPrices = [400.0, 600.0, 800.0];

        foreach ($soldPrices as $p) {
            $pStmt = $this->db->prepare("INSERT INTO products (seller_id, category_id, title, description, price, claimed_original_price, purchase_year, campus_location, status) VALUES (?, ?, 'BlendedItem Widget', 'Desc', ?, 1000, 2024, 'Campus', 'sold')");
            $pStmt->execute([$sellerId, $testCatId, $p]);
            $newPId = (int)$this->db->lastInsertId();
            $prodIds[] = $newPId;

            $this->db->prepare("INSERT INTO product_history (product_id, to_user_id, sale_price, source, recorded_at) VALUES (?, ?, ?, 'uniswap', NOW())")
                     ->execute([$newPId, $sellerId, $p]);
        }

        $currentYear = (int)date('Y');
        // Base price calculation for age 0, condition new (0.95), verified (1.0), orig 1000:
        // Base = 1000 * 0.95 = 950.
        // Blended = 0.60 * 950 + 0.40 * 600 (median) = 570 + 240 = 810.
        $res = PriceEngine::suggest($testCatId, $currentYear, 'new', 1000.0, true, 'BlendedItem Widget', null, $this->db);

        $expectedBlend = round(0.60 * 950 + 0.40 * 600);

        // Cleanup test data
        foreach ($prodIds as $pid) {
            $this->db->prepare("DELETE FROM product_history WHERE product_id = ?")->execute([$pid]);
            $this->db->prepare("DELETE FROM products WHERE id = ?")->execute([$pid]);
        }
        $this->db->prepare("DELETE FROM categories WHERE id = ?")->execute([$testCatId]);

        $this->assert(
            "Test 6: Comparable Items Blending (0.60 Base + 0.40 Median with 3+ items)",
            $res['comparables_count'] >= 3 && abs($res['recommended_price'] - $expectedBlend) <= 2.0,
            "Expected blended price ~{$expectedBlend}, got {$res['recommended_price']} with {$res['comparables_count']} comparables"
        );
    }

    /**
     * Test Case 7: Deal Quality Evaluation (evaluateDeal)
     */
    private function testDealQualityEvaluation(): void {
        $min = 880.0;
        $max = 1120.0;

        $dealUnder   = PriceEngine::evaluateDeal(750.0, $min, $max);
        $dealFair    = PriceEngine::evaluateDeal(1000.0, $min, $max);
        $dealOver    = PriceEngine::evaluateDeal(1350.0, $min, $max);

        $passUnder = ($dealUnder['tag'] === 'good_deal' || $dealUnder['tag'] === 'great_deal');
        $passFair  = ($dealFair['tag'] === 'fair_price');
        $passOver  = ($dealOver['tag'] === 'above_market');

        $this->assert(
            "Test 7: Deal Quality Evaluation (Good Deal < min, Fair Price [min, max], Above Market > max)",
            $passUnder && $passFair && $passOver,
            "Tags returned: under='{$dealUnder['tag']}', fair='{$dealFair['tag']}', over='{$dealOver['tag']}'"
        );
    }

    /**
     * Test Case 8: Price Mismatch Detection (>30% above highest verified history)
     */
    private function testPriceMismatchDetection(): void {
        $sellerId = (int)$this->db->query("SELECT id FROM users LIMIT 1")->fetchColumn();
        $catId = (int)$this->db->query("SELECT id FROM categories LIMIT 1")->fetchColumn();

        // Create a test product
        $pStmt = $this->db->prepare("INSERT INTO products (seller_id, category_id, title, description, price, claimed_original_price, purchase_year, campus_location, status) VALUES (?, ?, 'Mismatch Test Item', 'Desc', 1000, 1000, 2024, 'Campus', 'available')");
        $pStmt->execute([$sellerId, $catId]);
        $testPid = (int)$this->db->lastInsertId();

        // Insert verified historical sale of ₹1,000
        $this->db->prepare("INSERT INTO product_history (product_id, to_user_id, sale_price, source, recorded_at) VALUES (?, ?, 1000.0, 'uniswap', NOW())")
                 ->execute([$testPid, $sellerId]);

        // Scenario A: Claimed original price is ₹1,200 (+20% <= 30%) -> should NOT trigger mismatch
        $checkA = PriceEngine::checkPriceMismatch(1200.0, $testPid, $this->db);

        // Scenario B: Claimed original price is ₹1,400 (+40% > 30%) -> SHOULD trigger mismatch
        $checkB = PriceEngine::checkPriceMismatch(1400.0, $testPid, $this->db);

        // Cleanup
        $this->db->prepare("DELETE FROM product_history WHERE product_id = ?")->execute([$testPid]);
        $this->db->prepare("DELETE FROM products WHERE id = ?")->execute([$testPid]);

        $this->assert(
            "Test 8: Price Mismatch Detection (>30% threshold check)",
            $checkA['mismatch'] === false && $checkB['mismatch'] === true,
            "1200 (+20%): mismatch=" . ($checkA['mismatch'] ? 'true' : 'false') . "; 1400 (+40%): mismatch=" . ($checkB['mismatch'] ? 'true' : 'false')
        );
    }
}

// Run test suite
$runner = new PriceEngineTestRunner();
$allPassed = $runner->runAll();
exit($allPassed ? 0 : 1);
