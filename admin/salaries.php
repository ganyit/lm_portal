<?php
require_once 'config/db.php';
require_once 'includes/auth.php';
$authUser = requirePageAccess($pdo, 'salaries.php');

$ay = getActiveAcademicYear($pdo);
$ayLabel = getAcademicYearLabel($pdo, $ay);
$months = getAcademicMonths($ay);
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_salaries'])) {
    $upsert = $pdo->prepare("
        INSERT INTO teacher_salaries (academic_year, teacher_id, month_code, amount)
        VALUES (:ay, :tid, :mcode, :amt)
        ON DUPLICATE KEY UPDATE amount = VALUES(amount)
    ");

    if (!empty($_POST['sal']) && is_array($_POST['sal'])) {
        foreach ($_POST['sal'] as $tid => $monthArr) {
            foreach ($monthArr as $mCode => $val) {
                $cleanVal = (float)str_replace(',', '', $val);
                $upsert->execute([
                    ':ay' => $ay,
                    ':tid' => (int)$tid,
                    ':mcode' => $mCode,
                    ':amt' => $cleanVal
                ]);
            }
        }
    }

    $salCatStmt = $pdo->prepare("SELECT id FROM expense_categories WHERE academic_year = ? AND is_salary_sync = 1 LIMIT 1");
    $salCatStmt->execute([$ay]);
    $salCatId = $salCatStmt->fetchColumn();
    if ($salCatId) {
        $syncStmt = $pdo->prepare("
            INSERT INTO monthly_expenses (academic_year, category_id, month_code, amount)
            VALUES (:ay, :cat_id, :mcode, :amt)
            ON DUPLICATE KEY UPDATE amount = VALUES(amount)
        ");
        $sumStmt = $pdo->prepare("SELECT month_code, SUM(amount) as total FROM teacher_salaries WHERE academic_year = ? GROUP BY month_code");
        $sumStmt->execute([$ay]);
        while ($row = $sumStmt->fetch()) {
            $syncStmt->execute([
                ':ay' => $ay,
                ':cat_id' => $salCatId,
                ':mcode' => $row['month_code'],
                ':amt' => $row['total']
            ]);
        }
    }

    $message = "Teacher salaries saved for AY " . htmlspecialchars($ayLabel) . " and synced to Monthly Expenses!";
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_teacher'])) {
    $tName = trim($_POST['teacher_name'] ?? '');
    if ($tName !== '') {
        $maxStmt = $pdo->prepare("SELECT COALESCE(MAX(s_no), 0) FROM teachers WHERE academic_year = ?");
        $maxStmt->execute([$ay]);
        $nextSno = (int)$maxStmt->fetchColumn() + 1;
        $stmt = $pdo->prepare("INSERT INTO teachers (academic_year, s_no, name, status) VALUES (?, ?, ?, 'Active')");
        $stmt->execute([$ay, $nextSno, $tName]);
        $message = "Added teacher: " . htmlspecialchars($tName);
    }
}

$tStmt = $pdo->prepare("SELECT * FROM teachers WHERE academic_year = ? ORDER BY s_no ASC");
$tStmt->execute([$ay]);
$teachers = $tStmt->fetchAll();

$sStmt = $pdo->prepare("SELECT teacher_id, month_code, amount FROM teacher_salaries WHERE academic_year = ?");
$sStmt->execute([$ay]);
$salRows = $sStmt->fetchAll();

$salMatrix = [];
foreach ($salRows as $r) {
    $salMatrix[$r['teacher_id']][$r['month_code']] = (float)$r['amount'];
}

include 'includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h3 class="fw-bold mb-0">Teachers Salary Ledger <span class="badge bg-primary-subtle text-primary fs-6">AY <?= htmlspecialchars($ayLabel) ?></span></h3>
        <p class="text-muted small mb-0">Staff payroll for AY <?= htmlspecialchars($ayLabel) ?></p>
    </div>
    <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addTeacherModal">
        <i class="bi bi-person-plus me-1"></i>Add Teacher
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
            <span class="fw-semibold small">Monthly Salaries (₹)</span>
            <button type="submit" name="save_salaries" class="btn btn-primary btn-sm">
                <i class="bi bi-save me-1"></i>Save &amp; Sync Salaries
            </button>
        </div>
        <div class="table-responsive">
            <table class="table table-bordered table-hover table-sm align-middle mb-0 small">
                <thead class="table-dark">
                    <tr>
                        <th>S.No</th>
                        <th>Teacher Name</th>
                        <?php foreach ($months as $m): ?>
                            <th class="text-end"><?= htmlspecialchars($m) ?></th>
                        <?php endforeach; ?>
                        <th class="text-end">Yearly Total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $colTotals = array_fill_keys($months, 0.0);
                    $grandTotal = 0.0;
                    foreach ($teachers as $t):
                        $rowTotal = 0.0;
                    ?>
                    <tr>
                        <td><?= (int)$t['s_no'] ?></td>
                        <td class="fw-semibold"><?= htmlspecialchars($t['name']) ?></td>
                        <?php foreach ($months as $m):
                            $val = $salMatrix[$t['id']][$m] ?? 0.0;
                            $rowTotal += $val;
                            $colTotals[$m] += $val;
                        ?>
                        <td class="p-1">
                            <input type="number" step="1" name="sal[<?= (int)$t['id'] ?>][<?= htmlspecialchars($m) ?>]" value="<?= $val ?>" class="form-control form-control-sm num-input">
                        </td>
                        <?php endforeach; ?>
                        <?php $grandTotal += $rowTotal; ?>
                        <td class="text-end fw-bold"><?= formatINR($rowTotal) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot class="table-secondary fw-bold">
                    <tr>
                        <td colspan="2">Monthly Payroll Total</td>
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

<div class="modal fade" id="addTeacherModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add Teacher (AY <?= htmlspecialchars($ayLabel) ?>)</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <label class="form-label small">Teacher Name</label>
                <input type="text" name="teacher_name" class="form-control" required>
            </div>
            <div class="modal-footer">
                <button type="submit" name="add_teacher" class="btn btn-primary">Add Teacher</button>
            </div>
        </form>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
