<?php
require_once 'config/db.php';
require_once 'includes/auth.php';
$authUser = requirePageAccess($pdo, 'fees.php');

$ay = getActiveAcademicYear($pdo);
$ayLabel = getAcademicYearLabel($pdo, $ay);
$months = getAcademicMonths($ay);
$currentMonthCode = dateToMonthCode(date('Y-m-d'));
$message = '';

$standardClasses = ['DR', 'EW-A', 'EW-B', 'RTF1-A', 'RTF1-B', 'RTF2', 'DR-VB', 'EW-VB'];

// Save Term 1, 2, 3 end/deadline months for the active academic year
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_term_deadlines'])) {
    $upsertDeadline = $pdo->prepare("
        INSERT INTO term_deadlines (academic_year, term_no, deadline_month_code)
        VALUES (:ay, :tno, :mcode)
        ON DUPLICATE KEY UPDATE deadline_month_code = VALUES(deadline_month_code)
    ");
    foreach ([1, 2, 3] as $tNo) {
        $mCode = trim($_POST["term_{$tNo}_end_month"] ?? '');
        if ($mCode !== '') {
            $upsertDeadline->execute([
                ':ay' => $ay,
                ':tno' => $tNo,
                ':mcode' => $mCode
            ]);
        }
    }
    $message = "Term 1, 2, and 3 end/deadline months saved for Academic Year " . htmlspecialchars($ayLabel) . "!";
}

// Update Student Fee Row
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_fee'])) {
    $clsVal = trim($_POST['class_name'] ?? 'DR');
    $stmt = $pdo->prepare("
        UPDATE students
        SET class_name = :cls, agreed_fee = :agreed, term1 = :t1, term2 = :t2, term3 = :t3, franchisee_fee = :ff
        WHERE id = :id AND academic_year = :ay
    ");
    $stmt->execute([
        ':cls'    => $clsVal !== '' ? $clsVal : 'DR',
        ':agreed' => (float)$_POST['agreed_fee'],
        ':t1'     => (float)$_POST['term1'],
        ':t2'     => (float)$_POST['term2'],
        ':t3'     => (float)$_POST['term3'],
        ':ff'     => (float)$_POST['franchisee_fee'],
        ':id'     => (int)$_POST['student_id'],
        ':ay'     => $ay
    ]);
    $message = "Student fee record updated!";
}

// Add Student
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_student'])) {
    $className = trim($_POST['class_name'] ?? 'DR');
    if ($className === '') $className = 'DR';

    $maxSno = $pdo->prepare("SELECT COALESCE(MAX(s_no), 0) FROM students WHERE class_name = ? AND academic_year = ?");
    $maxSno->execute([$className, $ay]);
    $nextSno = (int)$maxSno->fetchColumn() + 1;

    $stmt = $pdo->prepare("
        INSERT INTO students (academic_year, s_no, student_name, class_name, agreed_fee, term1, term2, term3, franchisee_fee)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $ay,
        $nextSno,
        trim($_POST['student_name']),
        $className,
        (float)$_POST['agreed_fee'],
        (float)$_POST['term1'],
        (float)$_POST['term2'],
        (float)$_POST['term3'],
        (float)$_POST['franchisee_fee']
    ]);
    $message = "New student added to class " . htmlspecialchars($className) . " (" . htmlspecialchars($ayLabel) . ")";
}

// Fetch Term Deadlines
$dlStmt = $pdo->prepare("SELECT term_no, deadline_month_code FROM term_deadlines WHERE academic_year = ?");
$dlStmt->execute([$ay]);
$termDeadlines = [1 => $months[2] ?? '', 2 => $months[6] ?? '', 3 => $months[9] ?? ''];
foreach ($dlStmt->fetchAll() as $dRow) {
    $termDeadlines[(int)$dRow['term_no']] = $dRow['deadline_month_code'];
}

$selectedClass = $_GET['class'] ?? 'ALL';
$search = trim($_GET['q'] ?? '');

$dbClsStmt = $pdo->prepare("SELECT DISTINCT class_name FROM students WHERE academic_year = ? AND class_name != ''");
$dbClsStmt->execute([$ay]);
$dbClasses = $dbClsStmt->fetchAll(PDO::FETCH_COLUMN);
$allClasses = array_values(array_unique(array_merge($standardClasses, $dbClasses)));

$sql = "SELECT * FROM students WHERE academic_year = :ay";
$params = [':ay' => $ay];
if ($selectedClass !== 'ALL') {
    $sql .= " AND class_name = :cls";
    $params[':cls'] = $selectedClass;
}
if ($search !== '') {
    $sql .= " AND student_name LIKE :q";
    $params[':q'] = "%$search%";
}
$sql .= " ORDER BY FIELD(class_name, 'DR','EW-A','EW-B','RTF1-A','RTF1-B','RTF2','DR-VB','EW-VB'), class_name ASC, s_no ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$students = $stmt->fetchAll();

include 'includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h3 class="fw-bold mb-0">Student Fee Ledger <span class="badge bg-primary-subtle text-primary fs-6">AY <?= htmlspecialchars($ayLabel) ?></span></h3>
        <p class="text-muted small mb-0">Classes: DR, EW-A, EW-B, RTF1-A, RTF1-B, RTF2, DR-VB, EW-VB</p>
    </div>
    <div class="d-flex gap-2">
        <?php if (canAccessPage($authUser, 'defaulters.php')): ?>
        <a href="<?= ayUrl('defaulters.php', [], $ay) ?>" class="btn btn-outline-danger btn-sm">
            <i class="bi bi-exclamation-triangle me-1"></i>View Defaulters
        </a>
        <?php endif; ?>
        <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addStudentModal">
            <i class="bi bi-person-plus-fill me-1"></i>Add Student
        </button>
    </div>
</div>

<?php if ($message): ?>
<div class="alert alert-success alert-dismissible fade show py-2">
    <?= $message ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
<?php endif; ?>

<!-- Term 1, 2, 3 End / Deadline Months Configuration -->
<form method="POST" class="card card-body shadow-sm border-0 mb-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-2 gap-2">
        <div class="fw-semibold small">
            <i class="bi bi-calendar-check me-1 text-primary"></i>Term 1, 2 &amp; 3 End / Fee Deadline Months (Current Month: <span class="badge bg-dark"><?= htmlspecialchars($currentMonthCode) ?></span>)
        </div>
        <button type="submit" name="save_term_deadlines" class="btn btn-sm btn-outline-primary">
            <i class="bi bi-check2 me-1"></i>Save Term End Months
        </button>
    </div>
    <div class="row g-2">
        <?php foreach ([1, 2, 3] as $tNo):
            $status = evaluateDeadlineStatus($termDeadlines[$tNo] ?? '', $currentMonthCode, $ay);
            $badgeClass = $status === 'crossed' ? 'bg-danger' : ($status === 'current' ? 'bg-warning text-dark' : 'bg-secondary');
            $badgeText  = $status === 'crossed' ? 'Crossed' : ($status === 'current' ? 'Current Month' : 'Upcoming');
        ?>
        <div class="col-md-4">
            <label class="form-label small mb-1">
                Term <?= $tNo ?> End Month
                <span class="badge <?= $badgeClass ?> ms-1"><?= $badgeText ?></span>
            </label>
            <select name="term_<?= $tNo ?>_end_month" class="form-select form-select-sm">
                <?php foreach ($months as $mCode): ?>
                    <option value="<?= htmlspecialchars($mCode) ?>" <?= ($termDeadlines[$tNo] ?? '') === $mCode ? 'selected' : '' ?>>
                        <?= htmlspecialchars($mCode) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php endforeach; ?>
    </div>
</form>

<!-- Filter Bar -->
<form method="GET" class="card card-body shadow-sm border-0 mb-3">
    <input type="hidden" name="ay" value="<?= htmlspecialchars($ay) ?>">
    <div class="row g-2 align-items-end">
        <div class="col-md-3">
            <label class="form-label small fw-semibold mb-1">Filter by Class</label>
            <select name="class" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="ALL" <?= $selectedClass === 'ALL' ? 'selected' : '' ?>>All Classes</option>
                <?php foreach ($allClasses as $cls): ?>
                    <option value="<?= htmlspecialchars($cls) ?>" <?= $selectedClass === $cls ? 'selected' : '' ?>>
                        <?= htmlspecialchars($cls) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label small fw-semibold mb-1">Search Student</label>
            <input type="text" name="q" value="<?= htmlspecialchars($search) ?>" class="form-control form-control-sm" placeholder="Enter student name...">
        </div>
        <div class="col-md-3">
            <button type="submit" class="btn btn-dark btn-sm"><i class="bi bi-search me-1"></i>Filter</button>
            <a href="<?= ayUrl('fees.php', [], $ay) ?>" class="btn btn-outline-secondary btn-sm">Reset</a>
        </div>
    </div>
</form>

<div class="card shadow-sm border-0">
    <div class="table-responsive">
        <table class="table table-hover table-bordered align-middle mb-0 small">
            <thead class="table-dark">
                <tr>
                    <th>S.No</th>
                    <th>Student Name</th>
                    <th>Class</th>
                    <th class="text-end">Agreed Fee</th>
                    <th class="text-end">Term 1</th>
                    <th class="text-end">Term 2</th>
                    <th class="text-end">Term 3</th>
                    <th class="text-end">Franchisee Fee</th>
                    <th class="text-end">Balance</th>
                    <th class="text-center">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php
                $sumAgreed = $sumT1 = $sumT2 = $sumT3 = $sumFF = $sumBal = 0;
                foreach ($students as $st):
                    $paid = $st['term1'] + $st['term2'] + $st['term3'];
                    $bal = $st['agreed_fee'] - $paid;
                    $sumAgreed += $st['agreed_fee'];
                    $sumT1 += $st['term1'];
                    $sumT2 += $st['term2'];
                    $sumT3 += $st['term3'];
                    $sumFF += $st['franchisee_fee'];
                    $sumBal += $bal;
                ?>
                <tr>
                    <form method="POST">
                        <input type="hidden" name="student_id" value="<?= (int)$st['id'] ?>">
                        <td><?= (int)$st['s_no'] ?></td>
                        <td class="fw-semibold"><?= htmlspecialchars($st['student_name']) ?></td>
                        <td class="p-1">
                            <select name="class_name" class="form-select form-select-sm" style="width:105px;">
                                <?php foreach ($allClasses as $cls): ?>
                                    <option value="<?= htmlspecialchars($cls) ?>" <?= $st['class_name'] === $cls ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($cls) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                        <td class="p-1"><input type="number" name="agreed_fee" value="<?= (float)$st['agreed_fee'] ?>" class="form-control form-control-sm num-input"></td>
                        <td class="p-1"><input type="number" name="term1" value="<?= (float)$st['term1'] ?>" class="form-control form-control-sm num-input"></td>
                        <td class="p-1"><input type="number" name="term2" value="<?= (float)$st['term2'] ?>" class="form-control form-control-sm num-input"></td>
                        <td class="p-1"><input type="number" name="term3" value="<?= (float)$st['term3'] ?>" class="form-control form-control-sm num-input"></td>
                        <td class="p-1"><input type="number" name="franchisee_fee" value="<?= (float)$st['franchisee_fee'] ?>" class="form-control form-control-sm num-input"></td>
                        <td class="text-end fw-bold <?= $bal > 0 ? 'text-danger' : ($bal < 0 ? 'text-info' : 'text-success') ?>">
                            <?= formatINR($bal) ?>
                        </td>
                        <td class="text-center">
                            <button type="submit" name="update_fee" class="btn btn-sm btn-outline-primary py-0 px-2">Save</button>
                        </td>
                    </form>
                </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot class="table-secondary fw-bold">
                <tr>
                    <td colspan="3">Filtered Totals (<?= count($students) ?> students)</td>
                    <td class="text-end"><?= formatINR($sumAgreed) ?></td>
                    <td class="text-end"><?= formatINR($sumT1) ?></td>
                    <td class="text-end"><?= formatINR($sumT2) ?></td>
                    <td class="text-end"><?= formatINR($sumT3) ?></td>
                    <td class="text-end"><?= formatINR($sumFF) ?></td>
                    <td class="text-end"><?= formatINR($sumBal) ?></td>
                    <td></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

<!-- Add Student Modal -->
<div class="modal fade" id="addStudentModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add Student Fee Record (AY <?= htmlspecialchars($ayLabel) ?>)</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body row g-2">
                <div class="col-md-8">
                    <label class="form-label small">Student Name</label>
                    <input type="text" name="student_name" class="form-control" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small">Class</label>
                    <select name="class_name" class="form-select" required>
                        <?php foreach ($allClasses as $cls): ?>
                            <option value="<?= htmlspecialchars($cls) ?>"><?= htmlspecialchars($cls) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label small">Agreed Fee (₹)</label>
                    <input type="number" name="agreed_fee" value="57000" class="form-control" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label small">Franchisee Fee (₹)</label>
                    <input type="number" name="franchisee_fee" value="16000" class="form-control" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small">Term 1</label>
                    <input type="number" name="term1" value="0" class="form-control">
                </div>
                <div class="col-md-4">
                    <label class="form-label small">Term 2</label>
                    <input type="number" name="term2" value="0" class="form-control">
                </div>
                <div class="col-md-4">
                    <label class="form-label small">Term 3</label>
                    <input type="number" name="term3" value="0" class="form-control">
                </div>
            </div>
            <div class="modal-footer">
                <button type="submit" name="add_student" class="btn btn-primary">Save Student</button>
            </div>
        </form>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
