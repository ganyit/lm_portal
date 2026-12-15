<?php
require_once 'config/db.php';
require_once 'includes/auth.php';
require_once 'includes/audit.php';
$authUser = requirePageAccess($pdo, 'import_csv.php');
ensureAuditSchema($pdo);

$ay = getActiveAcademicYear($pdo);
$ayLabel = getAcademicYearLabel($pdo, $ay);
$message = '';
$error = '';

function cleanNum($val): float {
    $cleaned = preg_replace('/[^0-9.\-]/', '', (string)$val);
    return $cleaned === '' ? 0.0 : (float)$cleaned;
}

function normalizeClassName(string $raw): string {
    $s = strtoupper(trim($raw));
    $s = preg_replace('/[\x{2013}\x{2014}]/u', '-', $s);
    $s = preg_replace('/\s*-\s*/', '-', $s);
    return $s;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['csv_file'])) {
    $replace = isset($_POST['replace_existing']);

    if ($_FILES['csv_file']['error'] === UPLOAD_ERR_OK) {
        $handle = fopen($_FILES['csv_file']['tmp_name'], 'r');
        if ($handle !== false) {
            if ($replace) {
                $del = $pdo->prepare("DELETE FROM students WHERE academic_year = ?");
                $del->execute([$ay]);
            }
            $insert = $pdo->prepare("
                INSERT INTO students (
                    academic_year, s_no, student_name, class_name, agreed_fee, term1, term2, term3, franchisee_fee,
                    created_by, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            $count = 0;
            $rowIdx = 0;
            $classCounters = [];

            while (($row = fgetcsv($handle)) !== false) {
                $rowIdx++;
                if ($rowIdx === 1) continue;

                $rawSno = trim($row[0] ?? '');
                $name = trim($row[1] ?? '');
                $cls = normalizeClassName((string)($row[2] ?? ''));

                if ($name === '' || $cls === '') continue;
                if (stripos($name, 'total') !== false || stripos($name, 'balance') !== false) continue;

                if (!isset($classCounters[$cls])) {
                    $classCounters[$cls] = 0;
                }
                $classCounters[$cls]++;
                $sNo = is_numeric($rawSno) ? (int)$rawSno : $classCounters[$cls];

                $insert->execute([
                    $ay,
                    $sNo,
                    $name,
                    $cls,
                    cleanNum($row[3] ?? 0),
                    cleanNum($row[4] ?? 0),
                    cleanNum($row[5] ?? 0),
                    cleanNum($row[6] ?? 0),
                    cleanNum($row[7] ?? 0),
                    $authUser['username']
                ]);
                recordAuditLog($pdo, $ay, 'student_fee', (int)$pdo->lastInsertId(), 'imported', "Imported from CSV ({$cls})", $authUser['username']);
                $count++;
            }
            fclose($handle);
            $message = "Successfully synced <strong>$count</strong> student records into AY <strong>" . htmlspecialchars($ayLabel) . "</strong>!";
        } else {
            $error = "Unable to open uploaded CSV file.";
        }
    } else {
        $error = "File upload error code: " . (int)$_FILES['csv_file']['error'];
    }
}

include 'includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-lg-8">
        <div class="card shadow-sm border-0">
            <div class="card-header bg-white fw-bold py-3">
                <i class="bi bi-file-earmark-arrow-up me-2 text-primary"></i>Sync Student-Fee CSV (AY <?= htmlspecialchars($ayLabel) ?>)
            </div>
            <div class="card-body">
                <form method="POST" enctype="multipart/form-data">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Select Student-Fee CSV File</label>
                        <input type="file" name="csv_file" accept=".csv" class="form-control" required>
                    </div>
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="replace_existing" id="repCheck" checked>
                        <label class="form-check-label small" for="repCheck">
                            Replace existing student records for AY <?= htmlspecialchars($ayLabel) ?> before importing
                        </label>
                    </div>
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-arrow-repeat me-1"></i>Sync Student Records
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
