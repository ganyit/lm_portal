<?php
require_once 'config/db.php';
require_once 'includes/auth.php';
$authUser = requirePageAccess($pdo, 'misc.php');
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_misc'])) {
    $stmt = $pdo->prepare("INSERT INTO misc_items (section, title, amount, frequency, remarks) VALUES (?, ?, ?, ?, ?)");
    $stmt->execute([
        $_POST['section'],
        trim($_POST['title']),
        (float)$_POST['amount'],
        trim($_POST['frequency']),
        trim($_POST['remarks'])
    ]);
    $message = "Budget/reference item added.";
}

$recurring = $pdo->query("SELECT * FROM misc_items WHERE section = 'Recurring' ORDER BY id ASC")->fetchAll();
$planned = $pdo->query("SELECT * FROM misc_items WHERE section = 'Planned Budget' ORDER BY id ASC")->fetchAll();

include 'includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h3 class="fw-bold mb-0">Misc Expenses & Annual Budgets</h3>
        <p class="text-muted small mb-0">Reference rates and planned capital/event allocations from your Misc Expenses sheet</p>
    </div>
    <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addMiscModal">
        <i class="bi bi-plus-lg me-1"></i>Add Budget Item
    </button>
</div>

<?php if ($message): ?>
<div class="alert alert-success py-2"><?= $message ?></div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-lg-6">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-header bg-white fw-bold py-3">
                <i class="bi bi-arrow-repeat me-2 text-primary"></i>Recurring Reference Rates
            </div>
            <div class="table-responsive">
                <table class="table table-hover mb-0 small">
                    <thead class="table-light">
                        <tr>
                            <th>Expense Item</th>
                            <th class="text-end">Rate (₹)</th>
                            <th>Frequency</th>
                            <th>Remarks</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recurring as $r): ?>
                        <tr>
                            <td class="fw-semibold"><?= htmlspecialchars($r['title']) ?></td>
                            <td class="text-end"><?= formatINR($r['amount']) ?></td>
                            <td><span class="badge bg-info text-dark"><?= htmlspecialchars($r['frequency']) ?></span></td>
                            <td class="text-muted"><?= htmlspecialchars($r['remarks']) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-header bg-white fw-bold py-3">
                <i class="bi bi-piggy-bank me-2 text-success"></i>Planned Annual & Event Budgets
            </div>
            <div class="table-responsive">
                <table class="table table-hover mb-0 small">
                    <thead class="table-light">
                        <tr>
                            <th>Budget Head</th>
                            <th class="text-end">Planned Amount</th>
                            <th>Remarks</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $totalPlanned = 0;
                        foreach ($planned as $p):
                            $totalPlanned += $p['amount'];
                        ?>
                        <tr>
                            <td class="fw-semibold"><?= htmlspecialchars($p['title']) ?></td>
                            <td class="text-end"><?= formatINR($p['amount']) ?></td>
                            <td class="text-muted"><?= htmlspecialchars($p['remarks']) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot class="table-secondary fw-bold">
                        <tr>
                            <td>Total Planned Budget</td>
                            <td class="text-end"><?= formatINR($totalPlanned) ?></td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Add Misc Modal -->
<div class="modal fade" id="addMiscModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add Misc Rate / Budget</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-2">
                    <label class="form-label small">Section</label>
                    <select name="section" class="form-select">
                        <option value="Recurring">Recurring Reference Rate</option>
                        <option value="Planned Budget">Planned Annual Budget</option>
                    </select>
                </div>
                <div class="mb-2">
                    <label class="form-label small">Item Title</label>
                    <input type="text" name="title" class="form-control" required>
                </div>
                <div class="mb-2">
                    <label class="form-label small">Amount (₹)</label>
                    <input type="number" name="amount" class="form-control" required>
                </div>
                <div class="mb-2">
                    <label class="form-label small">Frequency (monthly / yearly)</label>
                    <input type="text" name="frequency" value="yearly" class="form-control">
                </div>
                <div class="mb-2">
                    <label class="form-label small">Remarks</label>
                    <input type="text" name="remarks" class="form-control">
                </div>
            </div>
            <div class="modal-footer">
                <button type="submit" name="add_misc" class="btn btn-primary">Save Item</button>
            </div>
        </form>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
