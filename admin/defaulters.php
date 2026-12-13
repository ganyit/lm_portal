<?php
require_once 'config/db.php';
require_once 'includes/auth.php';
$authUser = requirePageAccess($pdo, 'defaulters.php');

$ay = getActiveAcademicYear($pdo);
$ayLabel = getAcademicYearLabel($pdo, $ay);
$months = getAcademicMonths($ay);
$message = '';

// Save Term 1, 2, 3 end/deadline months
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_deadlines'])) {
    $upsert = $pdo->prepare("
        INSERT INTO term_deadlines (academic_year, term_no, deadline_month_code)
        VALUES (:ay, :tno, :mcode)
        ON DUPLICATE KEY UPDATE deadline_month_code = VALUES(deadline_month_code)
    ");
    foreach ([1, 2, 3] as $tNo) {
        $mCode = trim($_POST["term_{$tNo}_end_month"] ?? '');
        if ($mCode !== '') {
            $upsert->execute([
                ':ay' => $ay,
                ':tno' => $tNo,
                ':mcode' => $mCode
            ]);
        }
    }
    $message = "Term 1, 2 & 3 end months updated for AY " . htmlspecialchars($ayLabel) . ".";
}

// Allow previewing against current month or a chosen month code
$currentActualMonth = dateToMonthCode(date('Y-m-d'));
$refMonth = $_GET['ref_month'] ?? $currentActualMonth;
if (!in_array($refMonth, $months, true) && parseShortMonthToYm($refMonth) === null) {
    $refMonth = $currentActualMonth;
}

$dlStmt = $pdo->prepare("SELECT term_no, deadline_month_code FROM term_deadlines WHERE academic_year = ?");
$dlStmt->execute([$ay]);
$deadlines = [1 => $months[2] ?? '', 2 => $months[6] ?? '', 3 => $months[9] ?? ''];
foreach ($dlStmt->fetchAll() as $row) {
    $deadlines[(int)$row['term_no']] = $row['deadline_month_code'];
}

$crossedTerms = [];
foreach ([1, 2, 3] as $tNo) {
    if ($deadlines[$tNo] !== '' && evaluateDeadlineStatus($deadlines[$tNo], $refMonth, $ay) === 'crossed') {
        $crossedTerms[] = $tNo;
    }
}

$selectedClass = $_GET['class'] ?? 'ALL';

$stuStmt = $pdo->prepare("
    SELECT * FROM students
    WHERE academic_year = :ay
    ORDER BY FIELD(class_name, 'DR','EW-A','EW-B','RTF1-A','RTF1-B','RTF2','DR-VB','EW-VB'), class_name ASC, s_no ASC
");
$stuStmt->execute([':ay' => $ay]);
$students = $stuStmt->fetchAll();

$defaultersByClass = [];
$totalDefaulters = 0;
$totalPendingBalance = 0;

foreach ($students as $st) {
    if ($selectedClass !== 'ALL' && $st['class_name'] !== $selectedClass) {
        continue;
    }
    $paid = (float)$st['term1'] + (float)$st['term2'] + (float)$st['term3'];
    $balance = (float)$st['agreed_fee'] - $paid;
    if ($balance <= 0) {
        continue;
    }

    $unpaidCrossedTerms = [];
    foreach ($crossedTerms as $tNo) {
        if ((float)$st["term{$tNo}"] <= 0) {
            $unpaidCrossedTerms[] = "Term {$tNo} (Ended " . $deadlines[$tNo] . ")";
        }
    }

    if (!empty($unpaidCrossedTerms)) {
        $cls = $st['class_name'] !== '' ? $st['class_name'] : 'Unassigned';
        $st['balance'] = $balance;
        $st['unpaid_crossed_terms'] = $unpaidCrossedTerms;
        $defaultersByClass[$cls][] = $st;
        $totalDefaulters++;
        $totalPendingBalance += $balance;
    }
}

$classList = ['DR', 'EW-A', 'EW-B', 'RTF1-A', 'RTF1-B', 'RTF2', 'DR-VB', 'EW-VB'];

include 'includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h3 class="fw-bold mb-0">Fee Defaulters (Class-Wise) <span class="badge bg-danger-subtle text-danger fs-6">AY <?= htmlspecialchars($ayLabel) ?></span></h3>
        <p class="text-muted small mb-0">
            Lists students with unpaid fees when the evaluation month has crossed a term's end month. Actual current month: <strong><?= htmlspecialchars($currentActualMonth) ?></strong>
        </p>
    </div>
    <?php if (canAccessPage($authUser, 'fees.php')): ?>
    <a href="<?= ayUrl('fees.php', [], $ay) ?>" class="btn btn-outline-primary btn-sm">
        <i class="bi bi-mortarboard me-1"></i>Back to Student Fees
    </a>
    <?php endif; ?>
</div>

<?php if ($message): ?>
<div class="alert alert-success alert-dismissible fade show py-2">
    <?= $message ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
<?php endif; ?>

<!-- Term 1, 2, 3 End Month Settings -->
<form method="POST" class="card card-body shadow-sm border-0 mb-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-2 gap-2">
        <div class="fw-semibold small">
            <i class="bi bi-calendar2-week me-1 text-danger"></i>Configure Term 1, Term 2 &amp; Term 3 End Months (AY <?= htmlspecialchars($ayLabel) ?>)
        </div>
        <button type="submit" name="save_deadlines" class="btn btn-primary btn-sm">
            <i class="bi bi-save me-1"></i>Save Term End Months
        </button>
    </div>
    <div class="row g-2">
        <?php foreach ([1, 2, 3] as $tNo):
            $status = evaluateDeadlineStatus($deadlines[$tNo] ?? '', $refMonth, $ay);
        ?>
        <div class="col-md-4">
            <label class="form-label small mb-1">
                Term <?= $tNo ?> End Month
                <?php if ($status === 'crossed'): ?>
                    <span class="badge bg-danger ms-1">Crossed</span>
                <?php elseif ($status === 'current'): ?>
                    <span class="badge bg-warning text-dark ms-1">In End Month</span>
                <?php else: ?>
                    <span class="badge bg-secondary ms-1">Not Crossed</span>
                <?php endif; ?>
            </label>
            <select name="term_<?= $tNo ?>_end_month" class="form-select form-select-sm">
                <?php foreach ($months as $mCode): ?>
                    <option value="<?= htmlspecialchars($mCode) ?>" <?= ($deadlines[$tNo] ?? '') === $mCode ? 'selected' : '' ?>>
                        <?= htmlspecialchars($mCode) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php endforeach; ?>
    </div>
</form>

<!-- Evaluation Month & Class Filter -->
<form method="GET" class="card card-body shadow-sm border-0 mb-4">
    <input type="hidden" name="ay" value="<?= htmlspecialchars($ay) ?>">
    <div class="row g-2 align-items-end">
        <div class="col-md-3">
            <label class="form-label small fw-semibold mb-1">Evaluation Month</label>
            <select name="ref_month" class="form-select form-select-sm" onchange="this.form.submit()">
                <?php foreach ($months as $mCode): ?>
                    <option value="<?= htmlspecialchars($mCode) ?>" <?= $refMonth === $mCode ? 'selected' : '' ?>>
                        <?= htmlspecialchars($mCode) ?><?= $mCode === $currentActualMonth ? ' (Current)' : '' ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label small fw-semibold mb-1">Class Filter</label>
            <select name="class" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="ALL" <?= $selectedClass === 'ALL' ? 'selected' : '' ?>>All Classes</option>
                <?php foreach ($classList as $c): ?>
                    <option value="<?= htmlspecialchars($c) ?>" <?= $selectedClass === $c ? 'selected' : '' ?>><?= htmlspecialchars($c) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-6 text-md-end small text-muted">
            Overdue Terms Crossed by <strong><?= htmlspecialchars($refMonth) ?></strong>:
            <?php if (empty($crossedTerms)): ?>
                <span class="badge bg-success">None</span>
            <?php else: ?>
                <?php foreach ($crossedTerms as $ct): ?>
                    <span class="badge bg-danger me-1">Term <?= $ct ?> (End: <?= htmlspecialchars($deadlines[$ct]) ?>)</span>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</form>

<?php if (empty($crossedTerms)): ?>
    <div class="alert alert-info shadow-sm border-0">
        <i class="bi bi-info-circle me-1"></i>
        No term end months have been crossed as of <strong><?= htmlspecialchars($refMonth) ?></strong> for AY <strong><?= htmlspecialchars($ayLabel) ?></strong>.
    </div>
<?php elseif (empty($defaultersByClass)): ?>
    <div class="alert alert-success shadow-sm border-0">
        <i class="bi bi-check-circle me-1"></i>
        No defaulters found for the crossed terms as of <strong><?= htmlspecialchars($refMonth) ?></strong>.
    </div>
<?php else: ?>
    <div class="alert alert-danger shadow-sm border-0 py-2 mb-3 small">
        <strong>Total Defaulters:</strong> <?= (int)$totalDefaulters ?> &nbsp;|&nbsp;
        <strong>Total Pending Balance:</strong> <?= formatINR($totalPendingBalance) ?>
    </div>

    <?php foreach ($defaultersByClass as $clsName => $clsStudents):
        $clsBalance = array_sum(array_column($clsStudents, 'balance'));
    ?>
    <div class="card shadow-sm border-0 mb-4">
        <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center py-2">
            <span class="fw-bold"><i class="bi bi-collection me-2"></i>Class: <?= htmlspecialchars($clsName) ?> (<?= count($clsStudents) ?>)</span>
            <span class="badge bg-danger">Pending: <?= formatINR($clsBalance) ?></span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover table-bordered align-middle mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th>S.No</th>
                        <th>Student Name</th>
                        <th>Overdue Unpaid Terms</th>
                        <th class="text-end">Agreed Fee</th>
                        <th class="text-end">Term 1</th>
                        <th class="text-end">Term 2</th>
                        <th class="text-end">Term 3</th>
                        <th class="text-end">Balance Due</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($clsStudents as $st): ?>
                    <tr>
                        <td><?= (int)$st['s_no'] ?></td>
                        <td class="fw-semibold"><?= htmlspecialchars($st['student_name']) ?></td>
                        <td>
                            <?php foreach ($st['unpaid_crossed_terms'] as $ut): ?>
                                <span class="badge bg-danger-subtle text-danger border border-danger-subtle me-1"><?= htmlspecialchars($ut) ?></span>
                            <?php endforeach; ?>
                        </td>
                        <td class="text-end"><?= formatINR($st['agreed_fee']) ?></td>
                        <td class="text-end"><?= formatINR($st['term1']) ?></td>
                        <td class="text-end"><?= formatINR($st['term2']) ?></td>
                        <td class="text-end"><?= formatINR($st['term3']) ?></td>
                        <td class="text-end fw-bold text-danger"><?= formatINR($st['balance']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endforeach; ?>
<?php endif; ?>

<?php include 'includes/footer.php'; ?>
