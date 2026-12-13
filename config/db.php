<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

define('DB_HOST', '127.0.0.1');
define('DB_NAME', 'u857060478_lm_portal');
define('DB_USER', 'u857060478_root');
define('DB_PASS', 'Dkyp1234#');

try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
} catch (PDOException $e) {
    die("Database connection failed: " . htmlspecialchars($e->getMessage()) . "<br>Please ensure MySQL is running and <code>schema.sql</code> has been imported into <code>lm_school_26_27</code>.");
}

// Ensure academic_years & term_deadlines tables and academic_year columns exist
try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `academic_years` (
          `id` INT AUTO_INCREMENT PRIMARY KEY,
          `code` VARCHAR(20) NOT NULL UNIQUE,
          `label` VARCHAR(50) NOT NULL,
          `start_year` INT NOT NULL,
          `is_active` TINYINT(1) DEFAULT 0,
          `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB;
    ");
    $pdo->exec("
        INSERT IGNORE INTO `academic_years` (`code`, `label`, `start_year`, `is_active`) VALUES
        ('25-26', '2025–26', 2025, 0),
        ('26-27', '2026–27', 2026, 1),
        ('27-28', '2027–28', 2027, 0);
    ");
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `term_deadlines` (
          `id` INT AUTO_INCREMENT PRIMARY KEY,
          `academic_year` VARCHAR(20) NOT NULL,
          `term_no` TINYINT NOT NULL,
          `deadline_month_code` VARCHAR(10) NOT NULL,
          `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          UNIQUE KEY `uniq_ay_term` (`academic_year`, `term_no`)
        ) ENGINE=InnoDB;
    ");
    $pdo->exec("
        INSERT IGNORE INTO `term_deadlines` (`academic_year`, `term_no`, `deadline_month_code`) VALUES
        ('25-26', 1, 'Jun-25'), ('25-26', 2, 'Oct-25'), ('25-26', 3, 'Jan-26'),
        ('26-27', 1, 'Jun-26'), ('26-27', 2, 'Oct-26'), ('26-27', 3, 'Jan-27'),
        ('27-28', 1, 'Jun-27'), ('27-28', 2, 'Oct-27'), ('27-28', 3, 'Jan-28');
    ");
} catch (PDOException $e) {
    // Non-fatal if restricted
}

function getAcademicYears(PDO $pdo): array {
    $rows = $pdo->query("SELECT code, label, start_year, is_active FROM academic_years ORDER BY start_year DESC")->fetchAll();
    if (!$rows) {
        return [
            ['code' => '26-27', 'label' => '2026–27', 'start_year' => 2026, 'is_active' => 1],
            ['code' => '25-26', 'label' => '2025–26', 'start_year' => 2025, 'is_active' => 0],
        ];
    }
    return $rows;
}

function getActiveAcademicYear(PDO $pdo): string {
    $available = array_column(getAcademicYears($pdo), 'code');
    if (isset($_GET['ay']) && in_array($_GET['ay'], $available, true)) {
        $_SESSION['academic_year'] = $_GET['ay'];
        return $_GET['ay'];
    }
    if (!empty($_SESSION['academic_year']) && in_array($_SESSION['academic_year'], $available, true)) {
        return $_SESSION['academic_year'];
    }
    $activeRow = $pdo->query("SELECT code FROM academic_years WHERE is_active = 1 ORDER BY start_year DESC LIMIT 1")->fetchColumn();
    $code = $activeRow ?: ($available[0] ?? '26-27');
    $_SESSION['academic_year'] = $code;
    return $code;
}

function getAcademicYearLabel(PDO $pdo, string $code): string {
    foreach (getAcademicYears($pdo) as $ay) {
        if ($ay['code'] === $code) {
            return $ay['label'];
        }
    }
    $parts = explode('-', $code);
    if (count($parts) === 2) {
        return '20' . $parts[0] . '–' . $parts[1];
    }
    return $code;
}

// Returns the 12 academic months (Apr to Mar) for an academic year code like '26-27'
function getAcademicMonths(string $ayCode = '26-27'): array {
    $parts = explode('-', $ayCode);
    $y1 = isset($parts[0]) && is_numeric($parts[0]) ? (int)$parts[0] : 26;
    $y2 = isset($parts[1]) && is_numeric($parts[1]) ? (int)$parts[1] : ($y1 + 1);
    $s1 = str_pad((string)$y1, 2, '0', STR_PAD_LEFT);
    $s2 = str_pad((string)$y2, 2, '0', STR_PAD_LEFT);
    return [
        "Apr-$s1", "May-$s1", "Jun-$s1", "Jul-$s1", "Aug-$s1", "Sep-$s1",
        "Oct-$s1", "Nov-$s1", "Dec-$s1", "Jan-$s2", "Feb-$s2", "Mar-$s2"
    ];
}

function dateToMonthCode(string $ymd): string {
    $ts = strtotime($ymd);
    if ($ts === false) {
        $ts = time();
    }
    return date('M', $ts) . '-' . date('y', $ts);
}

function parseShortMonthToYm(string $mCode): ?string {
    $mCode = trim($mCode);
    $dt = DateTime::createFromFormat('M-y', $mCode) ?: DateTime::createFromFormat('M-Y', $mCode);
    return $dt ? $dt->format('Y-m') : null;
}

// Returns 'crossed' when reference month is strictly after the term end/deadline month,
// 'current' when in the deadline month, or 'upcoming' when before the deadline month.
function evaluateDeadlineStatus(string $deadlineMonthCode, string $refMonthCode, string $ayCode): string {
    $months = getAcademicMonths($ayCode);
    $dIdx = array_search($deadlineMonthCode, $months, true);
    $rIdx = array_search($refMonthCode, $months, true);

    if ($dIdx !== false && $rIdx !== false) {
        if ($rIdx > $dIdx) return 'crossed';
        if ($rIdx === $dIdx) return 'current';
        return 'upcoming';
    }

    $dYm = parseShortMonthToYm($deadlineMonthCode);
    $rYm = parseShortMonthToYm($refMonthCode);
    if ($dYm && $rYm) {
        if ($rYm > $dYm) return 'crossed';
        if ($rYm === $dYm) return 'current';
        return 'upcoming';
    }

    if ($dIdx !== false && $rIdx === false && $rYm) {
        $parts = explode('-', $ayCode);
        $y2 = isset($parts[1]) ? '20' . str_pad($parts[1], 2, '0', STR_PAD_LEFT) : '2027';
        if ($rYm > ($y2 . '-03')) {
            return 'crossed';
        }
    }
    return 'upcoming';
}

function ayUrl(string $page, array $extra = [], ?string $ayCode = null): string {
    global $pdo;
    $ay = $ayCode ?? getActiveAcademicYear($pdo);
    return $page . '?' . http_build_query(array_merge(['ay' => $ay], $extra));
}

function formatINR($amount): string {
    $num = (float)$amount;
    $neg = $num < 0;
    $num = abs(round($num));
    $str = (string)$num;
    if (strlen($str) > 3) {
        $last3 = substr($str, -3);
        $rest = substr($str, 0, -3);
        $rest = preg_replace("/\B(?=(\d{2})+(?!\d))/", ",", $rest);
        $formatted = $rest . "," . $last3;
    } else {
        $formatted = $str;
    }
    return ($neg ? '-₹' : '₹') . $formatted;
}
