<?php
require_once 'config/db.php';
require_once 'includes/auth.php';
$authUser = requirePageAccess($pdo, 'expenses.php');

$ay = getActiveAcademicYear($pdo);
$ayLabel = getAcademicYearLabel($pdo, $ay);
$months = getAcademicMonths($ay);
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_matrix'])) {
    $upsert = $pdo->prepare("
        INSERT INTO monthly_expenses (academic_year, category_id, month_code, amount)
        VALUES (:ay, :cat_id, :month_code, :amount)
        ON DUPLICATE KEY UPDATE amount = VALUES(amount)
    ");

    if (!empty($_POST['exp']) && is_array($_POST['exp'])) {
        foreach ($_POST['exp'] as $catId => $monthArr) {
            foreach ($monthArr as $mCode => $val) {
                $cleanVal = (float)str_replace(',', '', $val);
                $upsert->execute([
                    ':ay' => $ay,
                    ':cat_id' => (int)$catId,
                    ':month_code' => $mCode,
                    ':amount' => $cleanVal
                ]);
            }
        }
    }
    $message = "Monthly expenses updated for AY " . htmlspecialchars($ayLabel) . "!";
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_category'])) {
    $catName = trim($_POST['new_category_name'] ?? '');
    if ($catName !== '') {
        $maxStmt = $pdo->prepare("SELECT COALESCE(MAX(s_no), 0) FROM expense_categories WHERE academic_year = ?");
        $maxStmt->execute([$ay]);
        $maxSno = (int)$maxStmt->fetchColumn();
        $stmt = $pdo->prepare("INSERT INTO expense_categories (academic_year, s_no, name) VALUES (?, ?, ?)");
        $stmt->execute([$ay, $maxSno + 1, $catName]);
        $message = "Added new expense category: " . htmlspecialchars($catName);
    }
}

$catStmt = $pdo->prepare("SELECT * FROM expense_categories WHERE academic_year = ? ORDER BY s_no ASC");
$catStmt->execute([$ay]);
$categories = $catStmt->fetchAll();

$expStmt = $pdo->prepare("SELECT category_id, month_code, amount FROM monthly_expenses WHERE academic_year = ?");
$expStmt->execute([$ay]);
$expRows = $expStmt->fetchAll();

$matrix = [];
foreach ($expRows as $r) {
    $matrix[$r['category_id']][$r['month_code']] = (float)$r['amount'];
}

include 'includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h3 class="fw-bold mb-0">Monthly Expenses Matrix <span class="badge bg-primary-subtle text-primary fs-6">AY <?= htmlspecialchars($ayLabel) ?></span></h3>
        <p class="text-muted small mb-0">Academic year expenses (<?= htmlspecialchars($months[0]) ?> to <?= htmlspecialchars(end($months)) ?>)</p>
    </div>
    <button class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addCatModal">
        <i class="bi bi-plus-circle me-1"></i>Add Expense Category
    </button>
</div>

<?php if ($message): ?>
<div class="alert alert-success alert-dismissible fade show py-2">
    <?= $message ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
<?php endif; ?>

<form method="POST">
    <div class="card shadow-sm border-0">
        <div class="card-header bg-white d-flex justify-content-between align-items-center py-2">
            <span class="fw-semibold small">Expense Grid (₹)</span>
            <button type="submit" name="save_matrix" class="btn btn-primary btn-sm">
                <i class="bi bi-save me-1"></i>Save All Expenses
            </button>
        </div>
        <div class="table-responsive">
            <table class="table table-bordered table-hover table-sm align-middle mb-0 small">
                <thead class="table-dark">
                    <tr>
                        <th>S.No</th>
                        <th>Expense Name</th>
                        <?php foreach ($months as $m): ?>
                            <th class="text-end"><?= htmlspecialchars($m) ?></th>
                        <?php endforeach; ?>
                        <th class="text-end">Total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $colTotals = array_fill_keys($months, 0.0);
                    $grandTotal = 0.0;
                    foreach ($categories as $cat):
                        $rowTotal = 0.0;
                    ?>
                    <tr>
                        <td><?= (int)$cat['s_no'] ?></td>
                        <td class="fw-semibold"><?= htmlspecialchars($cat['name']) ?></td>
                        <?php foreach ($months as $m):
                            $val = $matrix[$cat['id']][$m] ?? 0.0;
                            $rowTotal += $val;
                            $colTotals[$m] += $val;
                        ?>
                        <td class="p-1">
                            <input type="number" step="0.01" name="exp[<?= (int)$cat['id'] ?>][<?= htmlspecialchars($m) ?>]" value="<?= $val ?>" class="form-control form-control-sm num-input">
                        </td>
                        <?php endforeach; ?>
                        <?php $grandTotal += $rowTotal; ?>
                        <td class="text-end fw-bold"><?= formatINR($rowTotal) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot class="table-secondary fw-bold">
                    <tr>
                        <td colspan="2">Monthly Total</td>
                        <?php foreach ($months as $m): ?>
                            <td class="text-end"><?= formatINR($colTotals[$m]) ?></td>
                        <?php endforeach; ?>
                        <td class="text-end"><?= formatINR($grandTotal) ?></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</form>

<div class="modal fade" id="addCatModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add Expense Category (AY <?= htmlspecialchars($ayLabel) ?>)</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <label class="form-label small">Category Name</label>
                <input type="text" name="new_category_name" class="form-control" required>
            </div>
            <div class="modal-footer">
                <button type="submit" name="add_category" class="btn btn-primary">Add Category</button>
            </div>
        </form>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
