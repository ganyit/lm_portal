<?php
require_once 'config/db.php';
require_once 'includes/auth.php';
$authUser = requirePageAccess($pdo, 'index.php');

$ay = getActiveAcademicYear($pdo);
$ayLabel = getAcademicYearLabel($pdo, $ay);
$months = getAcademicMonths($ay);

$stmt = $pdo->prepare("SELECT month_code, SUM(amount) as total FROM monthly_expenses WHERE academic_year = ? GROUP BY month_code");
$stmt->execute([$ay]);
$monthTotalsMap = [];
while ($row = $stmt->fetch()) {
    $monthTotalsMap[$row['month_code']] = (float)$row['total'];
}
$monthlySeries = [];
$expensesTillDate = 0;
foreach ($months as $m) {
    $val = $monthTotalsMap[$m] ?? 0;
    $monthlySeries[] = $val;
    $expensesTillDate += $val;
}

$catStmt = $pdo->prepare("
    SELECT c.name, COALESCE(SUM(m.amount), 0) as total
    FROM expense_categories c
    LEFT JOIN monthly_expenses m ON c.id = m.category_id AND m.academic_year = c.academic_year
    WHERE c.academic_year = ?
    GROUP BY c.id, c.name
    ORDER BY total DESC
    LIMIT 7
");
$catStmt->execute([$ay]);
$topCategories = $catStmt->fetchAll();

$feeStmt = $pdo->prepare("
    SELECT 
        COUNT(*) as student_count,
        COALESCE(SUM(agreed_fee), 0) as total_agreed,
        COALESCE(SUM(term1 + term2 + term3), 0) as total_collected,
        COALESCE(SUM(franchisee_fee), 0) as total_franchisee,
        COALESCE(SUM(agreed_fee - (term1 + term2 + term3)), 0) as total_pending
    FROM students
    WHERE academic_year = ?
");
$feeStmt->execute([$ay]);
$feeStats = $feeStmt->fetch();

$notes = $pdo->query("SELECT label, amount, note FROM financial_notes")->fetchAll();
$summerIncome = 0;
foreach ($notes as $n) {
    if (stripos($n['label'], 'Summer') !== false) {
        $summerIncome = (float)$n['amount'];
    }
}

$incomeToSchool = ($feeStats['total_collected'] - $feeStats['total_franchisee']) + $summerIncome;
$balanceAccount = $incomeToSchool - $expensesTillDate;

include 'includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h3 class="fw-bold mb-0">Financial Overview <span class="badge bg-primary-subtle text-primary fs-6">AY <?= htmlspecialchars($ayLabel) ?></span></h3>
        <p class="text-muted small mb-0">Summary for Academic Year <?= htmlspecialchars($ayLabel) ?></p>
    </div>
    <?php if (canAccessPage($authUser, 'defaulters.php')): ?>
    <a href="<?= ayUrl('defaulters.php', [], $ay) ?>" class="btn btn-outline-danger btn-sm">
        <i class="bi bi-exclamation-triangle me-1"></i>Check Defaulters
    </a>
    <?php endif; ?>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-4 col-xl-2">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-body">
                <div class="text-muted small">Total Students Fee</div>
                <div class="fs-5 fw-bold mt-1"><?= formatINR($feeStats['total_agreed']) ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-4 col-xl-2">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-body">
                <div class="text-muted small">Fee Collected</div>
                <div class="fs-5 fw-bold text-success mt-1"><?= formatINR($feeStats['total_collected']) ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-4 col-xl-2">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-body">
                <div class="text-muted small">Franchisee Fee</div>
                <div class="fs-5 fw-bold text-warning mt-1"><?= formatINR($feeStats['total_franchisee']) ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-4 col-xl-2">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-body">
                <div class="text-muted small">Income to School</div>
                <div class="fs-5 fw-bold text-primary mt-1"><?= formatINR($incomeToSchool) ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-4 col-xl-2">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-body">
                <div class="text-muted small">Expenses Till Date</div>
                <div class="fs-5 fw-bold text-danger mt-1"><?= formatINR($expensesTillDate) ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-4 col-xl-2">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-body">
                <div class="text-muted small">Net Balance</div>
                <div class="fs-5 fw-bold <?= $balanceAccount >= 0 ? 'text-success' : 'text-danger' ?> mt-1"><?= formatINR($balanceAccount) ?></div>
            </div>
        </div>
    </div>
</div>

<div class="card shadow-sm border-0">
    <div class="card-header bg-white fw-bold py-3">Top Expense Categories (AY <?= htmlspecialchars($ayLabel) ?>)</div>
    <div class="table-responsive">
        <table class="table table-hover mb-0 small">
            <thead class="table-light">
                <tr>
                    <th>Category</th>
                    <th class="text-end">Total Spend</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($topCategories as $tc): ?>
                <tr>
                    <td><?= htmlspecialchars($tc['name']) ?></td>
                    <td class="text-end fw-semibold"><?= formatINR($tc['total']) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
