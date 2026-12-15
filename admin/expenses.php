<?php
require_once 'config/db.php';
require_once 'includes/auth.php';
require_once 'includes/audit.php';
$authUser = requirePageAccess($pdo, 'expenses.php');
ensureAuditSchema($pdo);

$ay = getActiveAcademicYear($pdo);
$ayLabel = getAcademicYearLabel($pdo, $ay);
$months = getAcademicMonths($ay);
$message = '';

// Ensure expense_comments table exists for pre-existing installations
$pdo->exec("
    CREATE TABLE IF NOT EXISTS `expense_comments` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `academic_year` VARCHAR(20) NOT NULL DEFAULT '26-27',
        `category_id` INT NOT NULL,
        `month_code` VARCHAR(10) NOT NULL,
        `comment_text` TEXT NOT NULL,
        `created_by` VARCHAR(100) NOT NULL DEFAULT '',
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX `idx_exp_comment_lookup` (`academic_year`, `category_id`, `month_code`),
        FOREIGN KEY (`category_id`) REFERENCES `expense_categories`(`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

function fetchCellComments(PDO $pdo, string $ay, int $catId, string $mCode): array {
    $stmt = $pdo->prepare("
        SELECT id, comment_text, created_by, DATE_FORMAT(created_at, '%d-%b-%Y %H:%i') AS created_at_fmt
        FROM expense_comments
        WHERE academic_year = ? AND category_id = ? AND month_code = ?
        ORDER BY id DESC
    ");
    $stmt->execute([$ay, $catId, $mCode]);
    return $stmt->fetchAll();
}

function sendJsonResponse(array $payload, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
    exit;
}

// Handle AJAX comment add / delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_action'])) {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        sendJsonResponse(['ok' => false, 'error' => 'Invalid security token. Please reload the page.'], 403);
    }

    $ajaxAction = $_POST['ajax_action'];
    $catId = (int)($_POST['category_id'] ?? 0);
    $mCode = trim((string)($_POST['month_code'] ?? ''));

    $catCheck = $pdo->prepare("SELECT id FROM expense_categories WHERE id = ? AND academic_year = ? LIMIT 1");
    $catCheck->execute([$catId, $ay]);
    if (!$catCheck->fetchColumn() || !in_array($mCode, $months, true)) {
        sendJsonResponse(['ok' => false, 'error' => 'Invalid expense category or month.'], 400);
    }

    if ($ajaxAction === 'add_comment') {
        $commentText = trim((string)($_POST['comment_text'] ?? ''));
        if ($commentText === '') {
            sendJsonResponse(['ok' => false, 'error' => 'Comment cannot be empty.'], 422);
        }

        $ins = $pdo->prepare("
            INSERT INTO expense_comments (academic_year, category_id, month_code, comment_text, created_by)
            VALUES (?, ?, ?, ?, ?)
        ");
        $ins->execute([$ay, $catId, $mCode, $commentText, $authUser['username']]);
        sendJsonResponse([
            'ok' => true,
            'comments' => fetchCellComments($pdo, $ay, $catId, $mCode),
        ]);
    }

    if ($ajaxAction === 'delete_comment') {
        $commentId = (int)($_POST['comment_id'] ?? 0);
        $del = $pdo->prepare("
            DELETE FROM expense_comments
            WHERE id = ? AND academic_year = ? AND category_id = ? AND month_code = ?
        ");
        $del->execute([$commentId, $ay, $catId, $mCode]);
        sendJsonResponse([
            'ok' => true,
            'comments' => fetchCellComments($pdo, $ay, $catId, $mCode),
        ]);
    }

    sendJsonResponse(['ok' => false, 'error' => 'Unsupported action.'], 400);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_matrix'])) {
    $existingStmt = $pdo->prepare("SELECT category_id, month_code, amount FROM monthly_expenses WHERE academic_year = ?");
    $existingStmt->execute([$ay]);
    $existingMatrix = [];
    foreach ($existingStmt->fetchAll() as $er) {
        $existingMatrix[(int)$er['category_id']][$er['month_code']] = (float)$er['amount'];
    }

    $insertCell = $pdo->prepare("
        INSERT INTO monthly_expenses (academic_year, category_id, month_code, amount, created_by, created_at, updated_by, updated_at)
        VALUES (:ay, :cat_id, :month_code, :amount, :cby, NOW(), :uby, NOW())
    ");
    $updateCell = $pdo->prepare("
        UPDATE monthly_expenses
        SET amount = :amount, updated_by = :uby, updated_at = NOW()
        WHERE academic_year = :ay AND category_id = :cat_id AND month_code = :month_code
    ");
    $touchCategory = $pdo->prepare("
        UPDATE expense_categories SET updated_by = ?, updated_at = NOW() WHERE id = ? AND academic_year = ?
    ");

    $username = $authUser['username'];
    $changedRowsCount = 0;

    if (!empty($_POST['exp']) && is_array($_POST['exp'])) {
        $pdo->beginTransaction();
        try {
            $changesByCat = [];
            foreach ($_POST['exp'] as $catIdRaw => $monthArr) {
                $catId = (int)$catIdRaw;
                if (!is_array($monthArr) || $catId <= 0) {
                    continue;
                }
                foreach ($monthArr as $mCode => $val) {
                    if (!in_array($mCode, $months, true)) {
                        continue;
                    }
                    $cleanVal = (float)str_replace(',', '', (string)$val);
                    $hadRow = isset($existingMatrix[$catId]) && array_key_exists($mCode, $existingMatrix[$catId]);
                    $oldVal = $hadRow ? $existingMatrix[$catId][$mCode] : 0.0;

                    if (!$hadRow) {
                        if (abs($cleanVal) < 0.005) {
                            continue;
                        }
                        $insertCell->execute([
                            ':ay' => $ay,
                            ':cat_id' => $catId,
                            ':month_code' => $mCode,
                            ':amount' => $cleanVal,
                            ':cby' => $username,
                            ':uby' => $username,
                        ]);
                        $changesByCat[$catId][] = "$mCode: ₹0 → " . formatINR($cleanVal);
                    } elseif (abs($oldVal - $cleanVal) >= 0.005) {
                        $updateCell->execute([
                            ':amount' => $cleanVal,
                            ':uby' => $username,
                            ':ay' => $ay,
                            ':cat_id' => $catId,
                            ':month_code' => $mCode,
                        ]);
                        $changesByCat[$catId][] = "$mCode: " . formatINR($oldVal) . " → " . formatINR($cleanVal);
                    }
                }
            }

            foreach ($changesByCat as $catId => $diffList) {
                $touchCategory->execute([$username, $catId, $ay]);
                recordAuditLog($pdo, $ay, 'expense_row', $catId, 'edited', implode('; ', $diffList), $username);
                $changedRowsCount++;
            }

            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    $message = $changedRowsCount > 0
        ? "Monthly expenses updated for AY " . htmlspecialchars($ayLabel) . " ($changedRowsCount row(s) changed)."
        : "No amount changes detected.";
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_category'])) {
    $catName = trim($_POST['new_category_name'] ?? '');
    if ($catName !== '') {
        $maxStmt = $pdo->prepare("SELECT COALESCE(MAX(s_no), 0) FROM expense_categories WHERE academic_year = ?");
        $maxStmt->execute([$ay]);
        $maxSno = (int)$maxStmt->fetchColumn();

        $username = $authUser['username'];
        $stmt = $pdo->prepare("
            INSERT INTO expense_categories (academic_year, s_no, name, created_by, updated_by, updated_at)
            VALUES (?, ?, ?, ?, ?, NOW())
        ");
        $stmt->execute([$ay, $maxSno + 1, $catName, $username, $username]);
        $newCatId = (int)$pdo->lastInsertId();
        recordAuditLog($pdo, $ay, 'expense_row', $newCatId, 'added', 'Added expense category: ' . $catName, $username);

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

$cmtStmt = $pdo->prepare("
    SELECT id, category_id, month_code, comment_text, created_by, DATE_FORMAT(created_at, '%d-%b-%Y %H:%i') AS created_at_fmt
    FROM expense_comments
    WHERE academic_year = ?
    ORDER BY id DESC
");
$cmtStmt->execute([$ay]);
$commentsMap = [];
foreach ($cmtStmt->fetchAll() as $cRow) {
    $commentsMap[(int)$cRow['category_id']][$cRow['month_code']][] = [
        'id' => (int)$cRow['id'],
        'comment_text' => $cRow['comment_text'],
        'created_by' => $cRow['created_by'],
        'created_at_fmt' => $cRow['created_at_fmt'],
    ];
}

$auditMap = fetchAuditLogsMap($pdo, $ay, 'expense_row');

include 'includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h3 class="fw-bold mb-0">Monthly Expenses Matrix <span class="badge bg-primary-subtle text-primary fs-6">AY <?= htmlspecialchars($ayLabel) ?></span></h3>
        <p class="text-muted small mb-0">Academic year expenses (<?= htmlspecialchars($months[0]) ?> to <?= htmlspecialchars(end($months)) ?>) &bull; Click the comment icon on any cell for notes, or the clock icon to view row edit history.</p>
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
        <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center py-2 gap-2">
            <span class="fw-semibold small">Expense Grid (₹)</span>
            <div class="d-flex align-items-center gap-3">
                <div class="form-check form-switch mb-0">
                    <input class="form-check-input" type="checkbox" id="toggleExpenseTracker" checked>
                    <label class="form-check-label small fw-semibold" for="toggleExpenseTracker">Show Added/Edited Tracker</label>
                </div>
                <button type="submit" name="save_matrix" class="btn btn-primary btn-sm">
                    <i class="bi bi-save me-1"></i>Save All Expenses
                </button>
            </div>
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
                        <th class="audit-col">Added / Edited By</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $colTotals = array_fill_keys($months, 0.0);
                    $grandTotal = 0.0;
                    foreach ($categories as $cat):
                        $rowTotal = 0.0;
                        $catId = (int)$cat['id'];
                        $rowLogs = $auditMap[$catId] ?? [];
                        $logCount = count($rowLogs);
                        $createdBy = trim((string)($cat['created_by'] ?? ''));
                        $updatedBy = trim((string)($cat['updated_by'] ?? ''));
                        $updatedFmt = formatAuditTimestamp($cat['updated_at'] ?? null);
                    ?>
                    <tr>
                        <td><?= (int)$cat['s_no'] ?></td>
                        <td class="fw-semibold"><?= htmlspecialchars($cat['name']) ?></td>
                        <?php foreach ($months as $m):
                            $val = $matrix[$catId][$m] ?? 0.0;
                            $rowTotal += $val;
                            $colTotals[$m] += $val;
                            $cellComments = $commentsMap[$catId][$m] ?? [];
                            $cmtCount = count($cellComments);
                            $cmtTooltip = $cmtCount > 0
                                ? $cmtCount . ' comment(s) — Latest: ' . $cellComments[0]['comment_text']
                                : 'Add comment';
                        ?>
                        <td class="p-1">
                            <div class="exp-cell-wrap">
                                <input type="number" step="0.01" name="exp[<?= $catId ?>][<?= htmlspecialchars($m) ?>]" value="<?= $val ?>" class="form-control form-control-sm num-input">
                                <button type="button"
                                        class="btn btn-sm p-0 border-0 bg-transparent comment-trigger <?= $cmtCount > 0 ? 'text-primary' : 'text-muted opacity-50' ?>"
                                        data-cat-id="<?= $catId ?>"
                                        data-cat-name="<?= htmlspecialchars($cat['name']) ?>"
                                        data-month="<?= htmlspecialchars($m) ?>"
                                        title="<?= htmlspecialchars($cmtTooltip) ?>">
                                    <i class="bi <?= $cmtCount > 0 ? 'bi-chat-left-dots-fill' : 'bi-chat-left-text' ?>"></i>
                                    <?php if ($cmtCount > 0): ?>
                                        <span class="comment-badge"><?= $cmtCount ?></span>
                                    <?php endif; ?>
                                </button>
                            </div>
                        </td>
                        <?php endforeach; ?>
                        <?php $grandTotal += $rowTotal; ?>
                        <td class="text-end fw-bold"><?= formatINR($rowTotal) ?></td>
                        <td class="audit-col text-nowrap">
                            <div class="d-flex align-items-center justify-content-between gap-2">
                                <div class="lh-sm" style="font-size:0.75rem;">
                                    <?php if ($updatedBy !== ''): ?>
                                        <div><span class="text-muted">Edited:</span> <strong><?= htmlspecialchars($updatedBy) ?></strong></div>
                                        <?php if ($updatedFmt !== ''): ?>
                                            <div class="text-muted"><?= htmlspecialchars($updatedFmt) ?></div>
                                        <?php endif; ?>
                                    <?php elseif ($createdBy !== ''): ?>
                                        <div><span class="text-muted">Added:</span> <strong><?= htmlspecialchars($createdBy) ?></strong></div>
                                    <?php else: ?>
                                        <span class="text-muted fst-italic">Not tracked yet</span>
                                    <?php endif; ?>
                                </div>
                                <button type="button"
                                        class="btn btn-sm btn-outline-secondary py-0 px-1 audit-history-btn"
                                        data-entity-id="<?= $catId ?>"
                                        data-entity-title="<?= htmlspecialchars($cat['name']) ?>"
                                        title="View edit history">
                                    <i class="bi bi-clock-history"></i><?php if ($logCount > 0): ?> <span class="ms-1"><?= $logCount ?></span><?php endif; ?>
                                </button>
                            </div>
                        </td>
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
                        <td class="audit-col"></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</form>

<!-- Add Category Modal -->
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

<!-- Expense Cell Comments Modal -->
<div class="modal fade" id="commentModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title mb-0"><i class="bi bi-chat-left-text me-2 text-primary"></i>Expense Comments</h5>
                    <div class="text-muted small" id="commentModalSubtitle"></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div id="commentModalAlert" class="alert alert-danger py-2 small d-none"></div>

                <form id="addCommentForm" class="mb-3">
                    <label for="commentTextInput" class="form-label small fw-semibold">Add a Comment / Note</label>
                    <textarea id="commentTextInput" class="form-control form-control-sm mb-2" rows="2" placeholder="Enter bill details, vendor, receipt no., or remarks..." required></textarea>
                    <div class="d-flex justify-content-end">
                        <button type="submit" id="saveCommentBtn" class="btn btn-primary btn-sm">
                            <i class="bi bi-plus-circle me-1"></i>Add Comment
                        </button>
                    </div>
                </form>

                <hr class="my-2">
                <div class="small fw-semibold text-muted mb-2">Saved Comments (<span id="commentCountLabel">0</span>)</div>
                <div id="commentListContainer" class="d-flex flex-column gap-2"></div>
            </div>
        </div>
    </div>
</div>

<!-- Row Edit History Modal -->
<div class="modal fade" id="auditHistoryModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title mb-0"><i class="bi bi-clock-history me-2 text-primary"></i>Row Activity History</h5>
                    <div class="text-muted small" id="auditModalSubtitle"></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div id="auditHistoryBody" class="d-flex flex-column gap-2"></div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const commentsMap = <?= json_encode($commentsMap, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
    const auditMap = <?= json_encode($auditMap, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
    const csrfToken = <?= json_encode(csrfToken()) ?>;
    const postUrl = <?= json_encode(ayUrl('expenses.php', [], $ay)) ?>;

    // Show/Hide Tracker toggle
    const trackerToggle = document.getElementById('toggleExpenseTracker');
    const trackerKey = 'lm_show_expense_tracker';
    function applyTrackerVisibility(visible) {
        document.querySelectorAll('.audit-col').forEach(el => {
            el.classList.toggle('d-none', !visible);
        });
    }
    const savedPref = localStorage.getItem(trackerKey);
    if (savedPref !== null) {
        trackerToggle.checked = savedPref === '1';
    }
    applyTrackerVisibility(trackerToggle.checked);
    trackerToggle.addEventListener('change', () => {
        localStorage.setItem(trackerKey, trackerToggle.checked ? '1' : '0');
        applyTrackerVisibility(trackerToggle.checked);
    });

    // Audit History Modal
    const auditModal = new bootstrap.Modal(document.getElementById('auditHistoryModal'));
    const auditSubtitle = document.getElementById('auditModalSubtitle');
    const auditBody = document.getElementById('auditHistoryBody');

    document.querySelectorAll('.audit-history-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            const eid = btn.dataset.entityId;
            const logs = auditMap[eid] || [];
            auditSubtitle.textContent = btn.dataset.entityTitle + ' (AY <?= htmlspecialchars($ayLabel, ENT_QUOTES) ?>)';
            auditBody.innerHTML = '';

            if (logs.length === 0) {
                const empty = document.createElement('div');
                empty.className = 'text-muted small fst-italic py-3 text-center';
                empty.textContent = 'No tracked edits recorded for this row yet.';
                auditBody.appendChild(empty);
            } else {
                logs.forEach(log => {
                    const card = document.createElement('div');
                    card.className = 'border rounded p-2 bg-light';

                    const top = document.createElement('div');
                    top.className = 'd-flex justify-content-between align-items-center mb-1';

                    const who = document.createElement('span');
                    who.className = 'small fw-semibold';
                    who.textContent = (log.action_type || 'edited').toUpperCase() + ' by ' + (log.performed_by || 'Unknown');

                    const when = document.createElement('span');
                    when.className = 'text-muted';
                    when.style.fontSize = '0.75rem';
                    when.textContent = log.performed_at_fmt || '';

                    top.appendChild(who);
                    top.appendChild(when);

                    const details = document.createElement('div');
                    details.className = 'small text-dark';
                    details.textContent = log.details || '';

                    card.appendChild(top);
                    card.appendChild(details);
                    auditBody.appendChild(card);
                });
            }
            auditModal.show();
        });
    });

    // Cell Comments Modal
    const modalEl = document.getElementById('commentModal');
    const commentModal = new bootstrap.Modal(modalEl);
    const subtitleEl = document.getElementById('commentModalSubtitle');
    const alertEl = document.getElementById('commentModalAlert');
    const listEl = document.getElementById('commentListContainer');
    const countEl = document.getElementById('commentCountLabel');
    const formEl = document.getElementById('addCommentForm');
    const textInputEl = document.getElementById('commentTextInput');
    const saveBtnEl = document.getElementById('saveCommentBtn');

    let activeCatId = null;
    let activeMonth = null;
    let activeTriggerBtn = null;

    function getCellComments(catId, month) {
        return (commentsMap[catId] && commentsMap[catId][month]) ? commentsMap[catId][month] : [];
    }

    function setCellComments(catId, month, list) {
        if (!commentsMap[catId]) {
            commentsMap[catId] = {};
        }
        commentsMap[catId][month] = list;
    }

    function showError(msg) {
        alertEl.textContent = msg;
        alertEl.classList.remove('d-none');
    }

    function clearError() {
        alertEl.textContent = '';
        alertEl.classList.add('d-none');
    }

    function updateTriggerButton(btn, list) {
        if (!btn) return;
        const icon = btn.querySelector('i');
        let badge = btn.querySelector('.comment-badge');
        const count = list.length;

        if (count > 0) {
            btn.classList.remove('text-muted', 'opacity-50');
            btn.classList.add('text-primary');
            if (icon) {
                icon.className = 'bi bi-chat-left-dots-fill';
            }
            if (!badge) {
                badge = document.createElement('span');
                badge.className = 'comment-badge';
                btn.appendChild(badge);
            }
            badge.textContent = count;
            btn.title = count + ' comment(s) — Latest: ' + list[0].comment_text;
        } else {
            btn.classList.add('text-muted', 'opacity-50');
            btn.classList.remove('text-primary');
            if (icon) {
                icon.className = 'bi bi-chat-left-text';
            }
            if (badge) {
                badge.remove();
            }
            btn.title = 'Add comment';
        }
    }

    function renderCommentsList(list) {
        countEl.textContent = list.length;
        listEl.innerHTML = '';

        if (list.length === 0) {
            const empty = document.createElement('div');
            empty.className = 'text-muted small fst-italic py-2 text-center';
            empty.textContent = 'No comments yet for this expense cell.';
            listEl.appendChild(empty);
            return;
        }

        list.forEach(item => {
            const card = document.createElement('div');
            card.className = 'border rounded p-2 bg-light';

            const header = document.createElement('div');
            header.className = 'd-flex justify-content-between align-items-center mb-1';

            const meta = document.createElement('span');
            meta.className = 'text-muted';
            meta.style.fontSize = '0.75rem';
            meta.textContent = (item.created_by || 'User') + ' • ' + (item.created_at_fmt || '');

            const delBtn = document.createElement('button');
            delBtn.type = 'button';
            delBtn.className = 'btn btn-sm btn-link text-danger p-0 text-decoration-none';
            delBtn.title = 'Delete comment';
            delBtn.innerHTML = '<i class="bi bi-trash"></i>';
            delBtn.addEventListener('click', () => deleteComment(item.id));

            header.appendChild(meta);
            header.appendChild(delBtn);

            const body = document.createElement('div');
            body.className = 'small';
            body.style.whiteSpace = 'pre-wrap';
            body.textContent = item.comment_text;

            card.appendChild(header);
            card.appendChild(body);
            listEl.appendChild(card);
        });
    }

    async function postCommentAction(params) {
        const formData = new FormData();
        formData.append('csrf_token', csrfToken);
        Object.entries(params).forEach(([k, v]) => formData.append(k, v));

        const res = await fetch(postUrl, { method: 'POST', body: formData });
        const data = await res.json();
        if (!res.ok || !data.ok) {
            throw new Error(data.error || 'Request failed.');
        }
        return data.comments || [];
    }

    async function deleteComment(commentId) {
        clearError();
        try {
            const updated = await postCommentAction({
                ajax_action: 'delete_comment',
                category_id: activeCatId,
                month_code: activeMonth,
                comment_id: commentId
            });
            setCellComments(activeCatId, activeMonth, updated);
            renderCommentsList(updated);
            updateTriggerButton(activeTriggerBtn, updated);
        } catch (err) {
            showError(err.message);
        }
    }

    document.querySelectorAll('.comment-trigger').forEach(btn => {
        btn.addEventListener('click', () => {
            activeCatId = btn.dataset.catId;
            activeMonth = btn.dataset.month;
            activeTriggerBtn = btn;

            subtitleEl.textContent = btn.dataset.catName + ' • ' + activeMonth + ' (AY <?= htmlspecialchars($ayLabel, ENT_QUOTES) ?>)';
            textInputEl.value = '';
            clearError();
            renderCommentsList(getCellComments(activeCatId, activeMonth));
            commentModal.show();
            setTimeout(() => textInputEl.focus(), 150);
        });
    });

    formEl.addEventListener('submit', async (e) => {
        e.preventDefault();
        clearError();
        const text = textInputEl.value.trim();
        if (!text) {
            showError('Comment cannot be empty.');
            return;
        }

        saveBtnEl.disabled = true;
        try {
            const updated = await postCommentAction({
                ajax_action: 'add_comment',
                category_id: activeCatId,
                month_code: activeMonth,
                comment_text: text
            });
            setCellComments(activeCatId, activeMonth, updated);
            renderCommentsList(updated);
            updateTriggerButton(activeTriggerBtn, updated);
            textInputEl.value = '';
        } catch (err) {
            showError(err.message);
        } finally {
            saveBtnEl.disabled = false;
        }
    });
});
</script>

<?php include 'includes/footer.php'; ?>
