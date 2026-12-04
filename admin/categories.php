<?php
/**
 * UniSwap - Admin Category Management
 * CRUD for marketplace categories and depreciation rate parameters
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/functions.php';

require_admin();
$currentUser = current_user();
$db = get_db();

$error = '';
$success = '';

// Handle Form Submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $name = trim($_POST['name'] ?? '');
        $slug = trim($_POST['slug'] ?? '');
        $icon = trim($_POST['icon'] ?? 'bi-tag');
        $ratePercent = (float)($_POST['depreciation_rate'] ?? 15);
        $description = trim($_POST['description'] ?? '');

        if (empty($name)) {
            $error = 'Category name is required.';
        } else {
            if (empty($slug)) {
                $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $name)));
            }
            $depreciationRate = round($ratePercent / 100, 4);

            // Check duplicate slug
            $stmt = $db->prepare("SELECT id FROM categories WHERE slug = ?");
            $stmt->execute([$slug]);
            if ($stmt->fetch()) {
                $error = "A category with slug '{$slug}' already exists.";
            } else {
                $ins = $db->prepare("
                    INSERT INTO categories (name, slug, icon, depreciation_rate_per_year, description)
                    VALUES (?, ?, ?, ?, ?)
                ");
                $ins->execute([$name, $slug, $icon, $depreciationRate, $description]);
                log_activity($currentUser['id'], "Created category: {$name}", $db);
                $_SESSION['flash_success'] = "Category '{$name}' created successfully.";
                header("Location: " . BASE_URL . "/admin/categories.php");
                exit;
            }
        }
    } elseif ($action === 'update') {
        $id = (int)($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $slug = trim($_POST['slug'] ?? '');
        $icon = trim($_POST['icon'] ?? 'bi-tag');
        $ratePercent = (float)($_POST['depreciation_rate'] ?? 15);
        $description = trim($_POST['description'] ?? '');

        if ($id <= 0 || empty($name)) {
            $error = 'Valid ID and category name are required.';
        } else {
            if (empty($slug)) {
                $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $name)));
            }
            $depreciationRate = round($ratePercent / 100, 4);

            // Check duplicate slug excluding this ID
            $stmt = $db->prepare("SELECT id FROM categories WHERE slug = ? AND id != ?");
            $stmt->execute([$slug, $id]);
            if ($stmt->fetch()) {
                $error = "A category with slug '{$slug}' already exists.";
            } else {
                $upd = $db->prepare("
                    UPDATE categories
                    SET name = ?, slug = ?, icon = ?, depreciation_rate_per_year = ?, description = ?
                    WHERE id = ?
                ");
                $upd->execute([$name, $slug, $icon, $depreciationRate, $description, $id]);
                log_activity($currentUser['id'], "Updated category #{$id} ({$name})", $db);
                $_SESSION['flash_success'] = "Category '{$name}' updated successfully.";
                header("Location: " . BASE_URL . "/admin/categories.php");
                exit;
            }
        }
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            // Check if products exist in category
            $chk = $db->prepare("SELECT COUNT(*) FROM products WHERE category_id = ?");
            $chk->execute([$id]);
            $prodCount = (int)$chk->fetchColumn();

            if ($prodCount > 0) {
                $_SESSION['flash_error'] = "Cannot delete category: {$prodCount} products are currently assigned to it.";
            } else {
                $del = $db->prepare("DELETE FROM categories WHERE id = ?");
                $del->execute([$id]);
                log_activity($currentUser['id'], "Deleted category #{$id}", $db);
                $_SESSION['flash_success'] = "Category deleted successfully.";
            }
            header("Location: " . BASE_URL . "/admin/categories.php");
            exit;
        }
    }
}

// Fetch categories with product counts
$stmt = $db->query("
    SELECT c.*, COUNT(p.id) AS product_count,
           SUM(CASE WHEN p.status = 'available' THEN 1 ELSE 0 END) AS active_product_count
    FROM categories c
    LEFT JOIN products p ON c.id = p.category_id
    GROUP BY c.id
    ORDER BY c.name ASC
");
$categories = $stmt->fetchAll();

$pageTitle = 'Category Management - Admin';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container-xl py-4">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <div class="d-flex align-items-center gap-2">
                <a href="<?= url('admin/dashboard.php') ?>" class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-arrow-left"></i> Console
                </a>
                <h3 class="fw-bold text-dark mb-0">Marketplace Categories</h3>
            </div>
            <p class="text-secondary small mb-0">Configure product taxonomies, icon mappings, and baseline annual depreciation rates (r)</p>
        </div>

        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addCategoryModal">
            <i class="bi bi-plus-lg me-1"></i> Add Category
        </button>
    </div>

    <?php if ($flashSuccess = flash_success()): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i> <?= e($flashSuccess) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if ($flashError = flash_error()): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i> <?= e($flashError) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="bi bi-exclamation-circle me-2"></i> <?= e($error) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="card card-uniswap border-0 shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th style="width: 50px;">Icon</th>
                        <th>Category Name</th>
                        <th>Slug</th>
                        <th>Annual Depreciation (r)</th>
                        <th>Products</th>
                        <th>Description</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($categories)): ?>
                        <tr>
                            <td colspan="7" class="text-center py-4 text-muted">No categories configured yet.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($categories as $cat): ?>
                            <tr>
                                <td>
                                    <div class="brand-icon-box" style="width: 36px; height: 36px; font-size: 1.1rem; background: #e0e7ff; color: var(--primary-700);">
                                        <i class="bi <?= e($cat['icon']) ?>"></i>
                                    </div>
                                </td>
                                <td>
                                    <div class="fw-bold text-dark"><?= e($cat['name']) ?></div>
                                    <small class="text-muted">ID: #<?= (int)$cat['id'] ?></small>
                                </td>
                                <td>
                                    <code><?= e($cat['slug']) ?></code>
                                </td>
                                <td>
                                    <span class="badge bg-light text-primary border border-primary-subtle fs-6 px-2 py-1">
                                        <?= number_format((float)$cat['depreciation_rate_per_year'] * 100, 1) ?>% / yr
                                    </span>
                                </td>
                                <td>
                                    <span class="fw-bold text-dark"><?= (int)$cat['product_count'] ?></span> total
                                    <small class="text-success d-block">(<?= (int)$cat['active_product_count'] ?> active)</small>
                                </td>
                                <td>
                                    <small class="text-secondary"><?= e($cat['description'] ?: '—') ?></small>
                                </td>
                                <td class="text-end">
                                    <button type="button" class="btn btn-sm btn-outline-secondary me-1"
                                            onclick='openEditModal(<?= json_encode($cat) ?>)'>
                                        <i class="bi bi-pencil"></i> Edit
                                    </button>
                                    <?php if ((int)$cat['product_count'] === 0): ?>
                                        <form method="POST" action="<?= url('admin/categories.php') ?>" class="d-inline" data-confirm="Are you sure you want to delete this category?">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?= (int)$cat['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <button class="btn btn-sm btn-outline-secondary disabled" title="Has active products" disabled>
                                            <i class="bi bi-lock"></i>
                                        </button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Add Category Modal -->
<div class="modal fade" id="addCategoryModal" tabindex="-1" aria-labelledby="addCategoryModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="<?= url('admin/categories.php') ?>" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="addCategoryModalLabel">Add New Category</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label fw-semibold">Category Name <span class="text-danger">*</span></label>
                    <input type="text" name="name" class="form-control" placeholder="e.g. Textbooks & Reference" required>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">URL Slug (Optional)</label>
                    <input type="text" name="slug" class="form-control" placeholder="auto-generated-if-blank">
                    <small class="text-muted">Unique identifier used in URLs</small>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-sm-6">
                        <label class="form-label fw-semibold">Bootstrap Icon Class</label>
                        <input type="text" name="icon" class="form-control" value="bi-tag" placeholder="bi-book, bi-laptop">
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label fw-semibold">Depreciation Rate (% / yr)</label>
                        <input type="number" step="0.5" min="1" max="95" name="depreciation_rate" class="form-control" value="15" required>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Description</label>
                    <textarea name="description" rows="2" class="form-control" placeholder="Short description for student browsing"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Category</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Category Modal -->
<div class="modal fade" id="editCategoryModal" tabindex="-1" aria-labelledby="editCategoryModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="<?= url('admin/categories.php') ?>" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id" id="edit_id">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="editCategoryModalLabel">Edit Category</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label fw-semibold">Category Name <span class="text-danger">*</span></label>
                    <input type="text" name="name" id="edit_name" class="form-control" required>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">URL Slug</label>
                    <input type="text" name="slug" id="edit_slug" class="form-control" required>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-sm-6">
                        <label class="form-label fw-semibold">Bootstrap Icon Class</label>
                        <input type="text" name="icon" id="edit_icon" class="form-control" required>
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label fw-semibold">Depreciation Rate (% / yr)</label>
                        <input type="number" step="0.5" min="1" max="95" name="depreciation_rate" id="edit_rate" class="form-control" required>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Description</label>
                    <textarea name="description" id="edit_description" rows="2" class="form-control"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Update Category</button>
            </div>
        </form>
    </div>
</div>

<script>
function openEditModal(cat) {
    document.getElementById('edit_id').value = cat.id;
    document.getElementById('edit_name').value = cat.name;
    document.getElementById('edit_slug').value = cat.slug;
    document.getElementById('edit_icon').value = cat.icon;
    document.getElementById('edit_rate').value = (parseFloat(cat.depreciation_rate_per_year) * 100).toFixed(1);
    document.getElementById('edit_description').value = cat.description || '';
    new bootstrap.Modal(document.getElementById('editCategoryModal')).show();
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
