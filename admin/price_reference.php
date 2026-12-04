<?php
/**
 * UniSwap - Admin Price Engine Reference & Simulator
 * Interactive parameters calculator, depreciation matrices, and evaluation guidelines
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/price_engine.php';

require_admin();
$currentUser = current_user();
$db = get_db();

// Handle inline category rate updates
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_rate') {
    require_csrf();
    $catId = (int)($_POST['category_id'] ?? 0);
    $ratePercent = (float)($_POST['rate_percent'] ?? 15);
    $depreciationRate = round($ratePercent / 100, 4);

    if ($catId > 0 && $depreciationRate > 0) {
        $db->prepare("UPDATE categories SET depreciation_rate_per_year = ? WHERE id = ?")
           ->execute([$depreciationRate, $catId]);
        log_activity($currentUser['id'], "Updated category #{$catId} depreciation rate to {$ratePercent}%", $db);
        $_SESSION['flash_success'] = "Depreciation rate updated to {$ratePercent}%.";
        header("Location: " . BASE_URL . "/admin/price_reference.php");
        exit;
    }
}

// Fetch categories
$categories = $db->query("SELECT * FROM categories ORDER BY name ASC")->fetchAll();

$pageTitle = 'Price Engine Parameters - Admin';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container-xl py-4">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <div class="d-flex align-items-center gap-2">
                <a href="<?= url('admin/dashboard.php') ?>" class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-arrow-left"></i> Console
                </a>
                <h3 class="fw-bold text-dark mb-0">Algorithmic Valuation Engine Parameters</h3>
            </div>
            <p class="text-secondary small mb-0">Mathematical models, physical condition multipliers, proof trust factors, and simulation console</p>
        </div>

        <a href="#simulator" class="btn btn-primary btn-sm">
            <i class="bi bi-cpu me-1"></i> Jump to Live Simulator
        </a>
    </div>

    <?php if ($flashSuccess = flash_success()): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i> <?= e($flashSuccess) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Algorithmic Overview Cards -->
    <div class="card card-uniswap border-0 shadow-sm p-4 mb-4" style="background: linear-gradient(135deg, #f8fafc 0%, #eef2ff 100%);">
        <div class="row align-items-center">
            <div class="col-lg-8">
                <span class="badge bg-primary mb-2">Core Proprietary Model</span>
                <h4 class="fw-bold text-dark mb-2">UniSwap Multi-Cycle Fair Value Formula</h4>
                <p class="text-secondary mb-3">
                    UniSwap eliminates exploitative scalping on campus by computing an objectively fair market value based on compound depreciation, physical wear factor, verified original invoices, and historical campus transactions.
                </p>
                <div class="p-3 bg-white rounded border font-monospace text-dark small mb-3">
                    <strong>P<sub>base</sub></strong> = (P<sub>orig</sub> &times; T<sub>trust</sub>) &times; (1 - r)<sup>age</sup> &times; C<sub>condition</sub><br>
                    <strong>P<sub>final</sub></strong> = (0.60 &times; P<sub>base</sub>) + (0.40 &times; M<sub>campus_median</sub>) <span class="text-muted">[if &ge; 3 comparable sales exist]</span>
                </div>
            </div>
            <div class="col-lg-4 text-center">
                <div class="p-3 bg-white rounded shadow-sm">
                    <i class="bi bi-shield-check fs-1 text-teal" style="color:var(--accent-600);"></i>
                    <h6 class="fw-bold text-dark mt-2 mb-1">Peer Fair Price Guarantee</h6>
                    <small class="text-muted">Prevents student price gouging while rewarding verified original purchase proofs.</small>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4 mb-4">
        <!-- Category Depreciation Table -->
        <div class="col-lg-7">
            <div class="card card-uniswap border-0 shadow-sm p-4 h-100">
                <h5 class="fw-bold text-dark mb-3"><i class="bi bi-graph-down text-primary me-2"></i> Category Annual Depreciation Rates (r)</h5>
                <p class="text-muted small">Higher rates represent faster obsolescence (e.g., Electronics vs Textbooks & Furniture).</p>
                
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>Category</th>
                                <th>Current Rate</th>
                                <th>Expected Lifetime</th>
                                <th class="text-end">Update Rate</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($categories as $cat): ?>
                                <tr>
                                    <td>
                                        <i class="bi <?= e($cat['icon']) ?> me-2 text-primary"></i>
                                        <strong><?= e($cat['name']) ?></strong>
                                    </td>
                                    <td>
                                        <span class="badge bg-light text-primary border border-primary-subtle">
                                            <?= number_format((float)$cat['depreciation_rate_per_year'] * 100, 1) ?>% / yr
                                        </span>
                                    </td>
                                    <td>
                                        <small class="text-secondary">
                                            <?php
                                            $rate = (float)$cat['depreciation_rate_per_year'];
                                            $halfLife = $rate > 0 ? round(log(0.5) / log(1 - $rate), 1) : 5;
                                            echo "~{$halfLife} yrs half-life";
                                            ?>
                                        </small>
                                    </td>
                                    <td class="text-end">
                                        <form method="POST" action="<?= url('admin/price_reference.php') ?>" class="d-inline-flex align-items-center gap-1 justify-content-end">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="update_rate">
                                            <input type="hidden" name="category_id" value="<?= (int)$cat['id'] ?>">
                                            <input type="number" step="0.5" min="1" max="90" name="rate_percent" class="form-control form-control-sm text-end" style="width: 70px;" value="<?= (float)$cat['depreciation_rate_per_year'] * 100 ?>">
                                            <button type="submit" class="btn btn-outline-primary btn-sm px-2" title="Save Rate">
                                                <i class="bi bi-check-lg"></i>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Factor Multipliers Reference -->
        <div class="col-lg-5">
            <div class="card card-uniswap border-0 shadow-sm p-4 mb-4">
                <h5 class="fw-bold text-dark mb-3"><i class="bi bi-sliders text-teal me-2" style="color:var(--accent-600);"></i> Physical Condition Weights</h5>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Condition</th>
                                <th>Multiplier (C)</th>
                                <th>Description</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td><span class="badge bg-success">Brand New</span></td>
                                <td class="fw-bold text-primary">0.95 (95%)</td>
                                <td><small class="text-muted">Unopened, unused or pristine</small></td>
                            </tr>
                            <tr>
                                <td><span class="badge bg-info">Like New</span></td>
                                <td class="fw-bold text-primary">0.85 (85%)</td>
                                <td><small class="text-muted">Minimal to no signs of wear</small></td>
                            </tr>
                            <tr>
                                <td><span class="badge bg-primary">Good</span></td>
                                <td class="fw-bold text-primary">0.70 (70%)</td>
                                <td><small class="text-muted">Standard functional wear</small></td>
                            </tr>
                            <tr>
                                <td><span class="badge bg-warning text-dark">Fair</span></td>
                                <td class="fw-bold text-primary">0.55 (55%)</td>
                                <td><small class="text-muted">Cosmetic flaws, fully usable</small></td>
                            </tr>
                            <tr>
                                <td><span class="badge bg-secondary">Heavily Used</span></td>
                                <td class="fw-bold text-primary">0.40 (40%)</td>
                                <td><small class="text-muted">Notable wear or missing pieces</small></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="card card-uniswap border-0 shadow-sm p-4">
                <h5 class="fw-bold text-dark mb-2"><i class="bi bi-patch-check-fill text-success me-2"></i> Proof Trust Factor (T<sub>trust</sub>)</h5>
                <ul class="list-unstyled mb-0 small">
                    <li class="mb-2 d-flex align-items-start gap-2">
                        <i class="bi bi-check-circle-fill text-success fs-5"></i>
                        <div>
                            <strong>Verified Bill/Invoice = 1.00 (100% Trust)</strong><br>
                            <span class="text-muted">When verified by Admin or university invoice check, full original purchase value is credited.</span>
                        </div>
                    </li>
                    <li class="d-flex align-items-start gap-2">
                        <i class="bi bi-exclamation-circle text-warning fs-5"></i>
                        <div>
                            <strong>Unverified Declaration = 0.80 (20% Discount Factor)</strong><br>
                            <span class="text-muted">Protects buyers against unverified seller declarations of retail purchase prices.</span>
                        </div>
                    </li>
                </ul>
            </div>
        </div>
    </div>

    <!-- Live Interactive Simulator -->
    <div id="simulator" class="card card-uniswap border-0 shadow-sm p-4">
        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <div>
                <h4 class="fw-bold text-dark mb-0"><i class="bi bi-cpu text-primary me-2"></i> Live Valuation Simulator</h4>
                <p class="text-secondary small mb-0">Evaluate algorithmic recommendations dynamically with live inputs</p>
            </div>
            <button type="button" class="btn btn-outline-secondary btn-sm" onclick="runSimulation()">
                <i class="bi bi-arrow-repeat me-1"></i> Recalculate
            </button>
        </div>

        <div class="row g-4">
            <div class="col-lg-5">
                <div class="bg-light p-3 rounded">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Select Category</label>
                        <select id="sim_category" class="form-select" onchange="updateSimCategoryRate()">
                            <?php foreach ($categories as $c): ?>
                                <option value="<?= (int)$c['id'] ?>" data-rate="<?= (float)$c['depreciation_rate_per_year'] ?>">
                                    <?= e($c['name']) ?> (<?= (float)$c['depreciation_rate_per_year'] * 100 ?>% / yr)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Original Purchase Price (₹)</label>
                        <input type="number" id="sim_orig_price" class="form-control" value="25000" min="50" step="50" oninput="runSimulation()">
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label fw-semibold">Purchase Year</label>
                            <select id="sim_year" class="form-select" onchange="runSimulation()">
                                <?php $currentYear = (int)date('Y'); ?>
                                <?php for ($y = $currentYear; $y >= $currentYear - 6; $y--): ?>
                                    <option value="<?= $y ?>" <?= $y === $currentYear - 1 ? 'selected' : '' ?>><?= $y ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-semibold">Condition</label>
                            <select id="sim_condition" class="form-select" onchange="runSimulation()">
                                <option value="new">Brand New (95%)</option>
                                <option value="like_new">Like New (85%)</option>
                                <option value="good" selected>Good (70%)</option>
                                <option value="fair">Fair (55%)</option>
                                <option value="poor">Heavily Used (40%)</option>
                            </select>
                        </div>
                    </div>

                    <div class="mb-3">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="sim_verified_proof" onchange="runSimulation()">
                            <label class="form-check-label fw-semibold" for="sim_verified_proof">
                                Original Purchase Invoice Verified by Admin
                            </label>
                        </div>
                    </div>

                    <div class="mb-0">
                        <label class="form-label fw-semibold">Student Asking Price (₹)</label>
                        <input type="number" id="sim_asking_price" class="form-control" value="12500" min="50" step="50" oninput="runSimulation()">
                        <small class="text-muted">Compare student's desired price against the algorithmic benchmark</small>
                    </div>
                </div>
            </div>

            <div class="col-lg-7">
                <div class="card bg-white border h-100 p-4 d-flex flex-column justify-content-between">
                    <div>
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <span class="text-muted small fw-semibold text-uppercase tracking-wider">Algorithmic Valuation Output</span>
                            <span id="sim_deal_badge" class="badge bg-success fs-6 px-3 py-2">Fair Price</span>
                        </div>

                        <div class="row align-items-baseline mb-4">
                            <div class="col-auto">
                                <span class="fs-1 fw-extrabold text-primary" id="sim_recommended">₹12,450</span>
                            </div>
                            <div class="col">
                                <span class="text-muted small d-block">Fair Value Range:</span>
                                <strong class="text-dark" id="sim_range">₹10,950 – ₹13,950</strong>
                            </div>
                        </div>

                        <h6 class="fw-bold text-dark mb-2">Step-by-Step Calculation Breakdown</h6>
                        <div class="p-3 bg-light rounded small mb-3">
                            <div class="d-flex justify-content-between py-1 border-bottom">
                                <span class="text-secondary">Effective Original Price (after trust factor):</span>
                                <strong id="step_orig">₹20,000</strong>
                            </div>
                            <div class="d-flex justify-content-between py-1 border-bottom">
                                <span class="text-secondary">Depreciation Factor ((1 - r)^age):</span>
                                <strong id="step_deprec">0.820 (1 yr @ 18.0%/yr)</strong>
                            </div>
                            <div class="d-flex justify-content-between py-1 border-bottom">
                                <span class="text-secondary">Physical Condition Multiplier:</span>
                                <strong id="step_cond">0.70 (Good)</strong>
                            </div>
                            <div class="d-flex justify-content-between py-1 border-bottom">
                                <span class="text-secondary">Calculated Base Price:</span>
                                <strong id="step_base">₹11,480</strong>
                            </div>
                            <div class="d-flex justify-content-between py-1">
                                <span class="text-secondary">Asking Price Difference:</span>
                                <strong id="step_diff" class="text-success">+0.4% (Within Fair Range)</strong>
                            </div>
                        </div>
                    </div>

                    <div class="alert alert-info border-0 mb-0 py-2 px-3 small" id="sim_advice">
                        <i class="bi bi-info-circle me-1"></i>
                        The student's asking price matches the algorithmic fair value benchmark.
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
const conditionWeights = {
    'new': 0.95,
    'like_new': 0.85,
    'good': 0.70,
    'fair': 0.55,
    'poor': 0.40
};

function updateSimCategoryRate() {
    runSimulation();
}

function runSimulation() {
    const origPrice = parseFloat(document.getElementById('sim_orig_price').value) || 0;
    const catSelect = document.getElementById('sim_category');
    const selectedOption = catSelect.options[catSelect.selectedIndex];
    const deprecRate = parseFloat(selectedOption.getAttribute('data-rate')) || 0.18;
    const purchaseYear = parseInt(document.getElementById('sim_year').value);
    const currentYear = new Date().getFullYear();
    const age = Math.max(0, currentYear - purchaseYear);
    const condKey = document.getElementById('sim_condition').value;
    const condMultiplier = conditionWeights[condKey] || 0.70;
    const isVerified = document.getElementById('sim_verified_proof').checked;
    const askingPrice = parseFloat(document.getElementById('sim_asking_price').value) || 0;

    const trustFactor = isVerified ? 1.0 : 0.80;
    const effectiveOrig = origPrice * trustFactor;

    const deprecFactor = Math.pow(Math.max(0.1, 1 - deprecRate), age);
    const basePrice = Math.round(effectiveOrig * deprecFactor * condMultiplier);
    const recommended = Math.max(50, basePrice);
    const minRange = Math.max(50, Math.round(recommended * 0.88));
    const maxRange = Math.max(minRange + 50, Math.round(recommended * 1.12));

    // Update UI Elements
    document.getElementById('sim_recommended').textContent = '₹' + recommended.toLocaleString('en-IN');
    document.getElementById('sim_range').textContent = '₹' + minRange.toLocaleString('en-IN') + ' – ₹' + maxRange.toLocaleString('en-IN');

    document.getElementById('step_orig').textContent = '₹' + effectiveOrig.toLocaleString('en-IN') + (isVerified ? ' (100% full invoice trust)' : ' (20% unverified proof deduction)');
    document.getElementById('step_deprec').textContent = deprecFactor.toFixed(3) + ' (' + age + ' yr' + (age === 1 ? '' : 's') + ' @ ' + (deprecRate * 100).toFixed(1) + '%/yr)';
    document.getElementById('step_cond').textContent = condMultiplier.toFixed(2) + ' (' + condKey.replace('_', ' ') + ')';
    document.getElementById('step_base').textContent = '₹' + basePrice.toLocaleString('en-IN');

    // Compare asking price
    const diff = askingPrice - recommended;
    const pctDiff = recommended > 0 ? (diff / recommended) * 100 : 0;
    const diffEl = document.getElementById('step_diff');
    const badgeEl = document.getElementById('sim_deal_badge');
    const adviceEl = document.getElementById('sim_advice');

    if (askingPrice <= 0) {
        badgeEl.className = 'badge bg-secondary fs-6 px-3 py-2';
        badgeEl.textContent = 'Enter Asking Price';
        diffEl.textContent = '—';
        adviceEl.innerHTML = '<i class="bi bi-info-circle me-1"></i> Set an asking price to evaluate fair valuation.';
    } else if (askingPrice < minRange * 0.85) {
        badgeEl.className = 'badge bg-success fs-6 px-3 py-2';
        badgeEl.textContent = 'Steal Deal / Highly Discounted';
        diffEl.className = 'text-success fw-bold';
        diffEl.textContent = pctDiff.toFixed(1) + '% (Great value for buyers)';
        adviceEl.innerHTML = '<i class="bi bi-check-circle-fill text-success me-1"></i> Highly attractive price below campus market rate. Likely to sell quickly.';
    } else if (askingPrice <= maxRange) {
        badgeEl.className = 'badge bg-primary fs-6 px-3 py-2';
        badgeEl.textContent = 'Fair Campus Price';
        diffEl.className = 'text-primary fw-bold';
        diffEl.textContent = (pctDiff >= 0 ? '+' : '') + pctDiff.toFixed(1) + '% (Balanced valuation)';
        adviceEl.innerHTML = '<i class="bi bi-check-circle-fill text-primary me-1"></i> Realistic and balanced valuation within fair campus trading boundaries.';
    } else if (askingPrice <= maxRange * 1.25) {
        badgeEl.className = 'badge bg-warning text-dark fs-6 px-3 py-2';
        badgeEl.textContent = 'Slightly High';
        diffEl.className = 'text-warning text-dark fw-bold';
        diffEl.textContent = '+' + pctDiff.toFixed(1) + '% (Above recommended)';
        adviceEl.innerHTML = '<i class="bi bi-exclamation-triangle text-warning me-1"></i> Above recommended range. Student may face negotiation pressure.';
    } else {
        badgeEl.className = 'badge bg-danger fs-6 px-3 py-2';
        badgeEl.textContent = 'Overpriced Warning';
        diffEl.className = 'text-danger fw-bold';
        diffEl.textContent = '+' + pctDiff.toFixed(1) + '% (Significant premium)';
        adviceEl.innerHTML = '<i class="bi bi-shield-exclamation text-danger me-1"></i> Flagged as overpriced compared to verified campus depreciation model.';
    }
}

document.addEventListener('DOMContentLoaded', function() {
    runSimulation();
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
