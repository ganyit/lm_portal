<?php
require_once 'config/db.php';
require_once 'includes/auth.php';

$authUser = requirePageAccess($pdo, 'users.php');
$portalPages = getPortalPages();
$validPageKeys = array_keys($portalPages);

function sanitizeSelectedPages(array $rawPages, array $validKeys, bool $forceUsersPage = false): array {
    $filtered = array_values(array_unique(array_intersect($validKeys, array_map('strval', $rawPages))));
    if ($forceUsersPage && !in_array('users.php', $filtered, true)) {
        $filtered[] = 'users.php';
    }
    return $filtered;
}

function saveUserPermissions(PDO $pdo, int $userId, array $pageKeys): void {
    $del = $pdo->prepare("DELETE FROM user_permissions WHERE user_id = ?");
    $del->execute([$userId]);

    if (!empty($pageKeys)) {
        $ins = $pdo->prepare("INSERT INTO user_permissions (user_id, page_key) VALUES (?, ?)");
        foreach ($pageKeys as $pageKey) {
            $ins->execute([$userId, $pageKey]);
        }
    }
}

function redirectUsersWithFlash(string $type, string $msg): void {
    $_SESSION['users_flash'] = ['type' => $type, 'msg' => $msg];
    header('Location: users.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        redirectUsersWithFlash('danger', 'Invalid security token. Please try again.');
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'create_user') {
        $username = trim($_POST['username'] ?? '');
        $fullName = trim($_POST['full_name'] ?? '');
        $password = (string)($_POST['password'] ?? '');
        $role = ($_POST['role'] ?? 'user') === 'admin' ? 'admin' : 'user';
        $isActive = isset($_POST['is_active']) ? 1 : 0;
        $selectedPages = sanitizeSelectedPages(
            is_array($_POST['pages'] ?? null) ? $_POST['pages'] : [],
            $validPageKeys,
            $role === 'admin'
        );

        if ($username === '' || !preg_match('/^[A-Za-z0-9_.-]{2,50}$/', $username)) {
            redirectUsersWithFlash('danger', 'Username must be 2–50 characters (letters, numbers, _, ., -).');
        }
        if ($password === '') {
            redirectUsersWithFlash('danger', 'Password is required when creating a user.');
        }

        $existsStmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE username = ?");
        $existsStmt->execute([$username]);
        if ((int)$existsStmt->fetchColumn() > 0) {
            redirectUsersWithFlash('danger', 'Username "' . $username . '" already exists.');
        }

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("
                INSERT INTO users (username, full_name, password_hash, role, is_active)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $username,
                $fullName,
                password_hash($password, PASSWORD_DEFAULT),
                $role,
                $isActive,
            ]);
            $newUserId = (int)$pdo->lastInsertId();
            saveUserPermissions($pdo, $newUserId, $selectedPages);
            $pdo->commit();
            redirectUsersWithFlash('success', 'Created user "' . $username . '" with ' . count($selectedPages) . ' allowed page(s).');
        } catch (Throwable $e) {
            $pdo->rollBack();
            redirectUsersWithFlash('danger', 'Failed to create user.');
        }
    }

    if ($action === 'update_user') {
        $userId = (int)($_POST['user_id'] ?? 0);
        $fullName = trim($_POST['full_name'] ?? '');
        $password = (string)($_POST['password'] ?? '');
        $role = ($_POST['role'] ?? 'user') === 'admin' ? 'admin' : 'user';
        $isActive = isset($_POST['is_active']) ? 1 : 0;

        $targetStmt = $pdo->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
        $targetStmt->execute([$userId]);
        $targetUser = $targetStmt->fetch();

        if (!$targetUser) {
            redirectUsersWithFlash('danger', 'User not found.');
        }

        // Protect current user and built-in admin from locking out access management
        $isSelf = ($userId === (int)$authUser['id']);
        $isPrimaryAdmin = ($targetUser['username'] === 'admin');
        if ($isSelf || $isPrimaryAdmin) {
            $role = 'admin';
            $isActive = 1;
        }

        $selectedPages = sanitizeSelectedPages(
            is_array($_POST['pages'] ?? null) ? $_POST['pages'] : [],
            $validPageKeys,
            $isSelf || $isPrimaryAdmin || $role === 'admin'
        );

        $pdo->beginTransaction();
        try {
            if ($password !== '') {
                $stmt = $pdo->prepare("UPDATE users SET full_name = ?, password_hash = ?, role = ?, is_active = ? WHERE id = ?");
                $stmt->execute([$fullName, password_hash($password, PASSWORD_DEFAULT), $role, $isActive, $userId]);
            } else {
                $stmt = $pdo->prepare("UPDATE users SET full_name = ?, role = ?, is_active = ? WHERE id = ?");
                $stmt->execute([$fullName, $role, $isActive, $userId]);
            }
            saveUserPermissions($pdo, $userId, $selectedPages);
            $pdo->commit();
            redirectUsersWithFlash('success', 'Updated access and settings for "' . $targetUser['username'] . '".');
        } catch (Throwable $e) {
            $pdo->rollBack();
            redirectUsersWithFlash('danger', 'Failed to update user.');
        }
    }

    if ($action === 'delete_user') {
        $userId = (int)($_POST['user_id'] ?? 0);
        if ($userId === (int)$authUser['id']) {
            redirectUsersWithFlash('danger', 'You cannot delete your own active account.');
        }

        $targetStmt = $pdo->prepare("SELECT id, username FROM users WHERE id = ? LIMIT 1");
        $targetStmt->execute([$userId]);
        $targetUser = $targetStmt->fetch();

        if (!$targetUser) {
            redirectUsersWithFlash('danger', 'User not found.');
        }
        if ($targetUser['username'] === 'admin') {
            redirectUsersWithFlash('danger', 'The primary admin account cannot be deleted.');
        }

        $delStmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
        $delStmt->execute([$userId]);
        redirectUsersWithFlash('success', 'Deleted user "' . $targetUser['username'] . '".');
    }
}

$flash = $_SESSION['users_flash'] ?? null;
unset($_SESSION['users_flash']);

$users = $pdo->query("SELECT id, username, full_name, role, is_active, created_at FROM users ORDER BY id ASC")->fetchAll();
$permRows = $pdo->query("SELECT user_id, page_key FROM user_permissions")->fetchAll();
$userPermsMap = [];
foreach ($permRows as $pr) {
    $userPermsMap[(int)$pr['user_id']][] = $pr['page_key'];
}

include 'includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h3 class="fw-bold mb-0">Users &amp; Page Permissions</h3>
        <p class="text-muted small mb-0">Create user accounts and control exactly which portal pages each user can view.</p>
    </div>
    <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#createUserModal">
        <i class="bi bi-person-plus-fill me-1"></i>Create User
    </button>
</div>

<?php if ($flash): ?>
<div class="alert alert-<?= htmlspecialchars($flash['type']) ?> alert-dismissible fade show py-2">
    <?= htmlspecialchars($flash['msg']) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
<?php endif; ?>

<div class="card shadow-sm border-0">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small">
            <thead class="table-dark">
                <tr>
                    <th>#</th>
                    <th>Username</th>
                    <th>Full Name</th>
                    <th>Role</th>
                    <th>Status</th>
                    <th>Allowed Pages</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($users as $u):
                    $uid = (int)$u['id'];
                    $allowed = $userPermsMap[$uid] ?? [];
                    $isProtected = ($uid === (int)$authUser['id'] || $u['username'] === 'admin');
                ?>
                <tr>
                    <td><?= $uid ?></td>
                    <td class="fw-semibold">
                        <i class="bi bi-person-circle me-1 text-secondary"></i><?= htmlspecialchars($u['username']) ?>
                        <?php if ($uid === (int)$authUser['id']): ?>
                            <span class="badge bg-primary-subtle text-primary ms-1">You</span>
                        <?php endif; ?>
                    </td>
                    <td><?= htmlspecialchars($u['full_name'] !== '' ? $u['full_name'] : '—') ?></td>
                    <td>
                        <?php if ($u['role'] === 'admin'): ?>
                            <span class="badge bg-dark">Admin</span>
                        <?php else: ?>
                            <span class="badge bg-secondary">User</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ((int)$u['is_active'] === 1): ?>
                            <span class="badge bg-success">Active</span>
                        <?php else: ?>
                            <span class="badge bg-danger">Inactive</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if (empty($allowed)): ?>
                            <span class="text-muted fst-italic">No pages assigned</span>
                        <?php else: ?>
                            <div class="d-flex flex-wrap gap-1">
                                <?php foreach ($portalPages as $pKey => $pMeta): ?>
                                    <?php if (in_array($pKey, $allowed, true)): ?>
                                        <span class="badge bg-info text-dark">
                                            <i class="bi <?= htmlspecialchars($pMeta['icon']) ?> me-1"></i><?= htmlspecialchars($pMeta['label']) ?>
                                        </span>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </td>
                    <td class="text-end text-nowrap">
                        <button type="button"
                                class="btn btn-sm btn-outline-primary py-0 px-2 edit-user-btn"
                                data-bs-toggle="modal"
                                data-bs-target="#editUserModal"
                                data-user='<?= htmlspecialchars(json_encode([
                                    'id' => $uid,
                                    'username' => $u['username'],
                                    'full_name' => $u['full_name'],
                                    'role' => $u['role'],
                                    'is_active' => (int)$u['is_active'],
                                    'pages' => $allowed,
                                    'protected' => $isProtected,
                                ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT)) ?>'>
                            <i class="bi bi-pencil-square me-1"></i>Edit Access
                        </button>
                        <?php if (!$isProtected): ?>
                            <form method="POST" class="d-inline" onsubmit="return confirm('Delete user <?= htmlspecialchars($u['username'], ENT_QUOTES) ?>?');">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>">
                                <input type="hidden" name="action" value="delete_user">
                                <input type="hidden" name="user_id" value="<?= $uid ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger py-0 px-2">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Create User Modal -->
<div class="modal fade" id="createUserModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form method="POST" class="modal-content">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>">
            <input type="hidden" name="action" value="create_user">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-person-plus me-2"></i>Create New User</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Username</label>
                        <input type="text" name="username" class="form-control" required pattern="[A-Za-z0-9_.-]{2,50}" placeholder="e.g., accountant">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Full Name</label>
                        <input type="text" name="full_name" class="form-control" placeholder="e.g., Priya Sharma">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Password</label>
                        <input type="password" name="password" class="form-control" required placeholder="Set initial password">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Role</label>
                        <select name="role" id="createRole" class="form-select">
                            <option value="user" selected>User (Custom Pages)</option>
                            <option value="admin">Admin (Includes Users &amp; Access)</option>
                        </select>
                    </div>
                    <div class="col-md-6 d-flex align-items-end">
                        <div class="form-check form-switch mb-2">
                            <input class="form-check-input" type="checkbox" name="is_active" id="createActive" checked>
                            <label class="form-check-label small fw-semibold" for="createActive">Account Active</label>
                        </div>
                    </div>
                </div>

                <div class="border rounded p-3 bg-light">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="fw-semibold small">Pages This User Can View</span>
                        <div class="btn-group btn-group-sm">
                            <button type="button" class="btn btn-outline-secondary py-0" onclick="togglePageGroup('create-page-cb', true)">Select All</button>
                            <button type="button" class="btn btn-outline-secondary py-0" onclick="togglePageGroup('create-page-cb', false)">Clear</button>
                        </div>
                    </div>
                    <div class="row g-2">
                        <?php foreach ($portalPages as $pKey => $pMeta): ?>
                        <div class="col-md-6">
                            <label class="d-flex align-items-start gap-2 p-2 bg-white border rounded h-100" style="cursor:pointer;">
                                <input type="checkbox" name="pages[]" value="<?= htmlspecialchars($pKey) ?>"
                                       class="form-check-input mt-1 create-page-cb"
                                       <?= $pKey === 'index.php' ? 'checked' : '' ?>>
                                <span>
                                    <span class="fw-semibold small d-block">
                                        <i class="bi <?= htmlspecialchars($pMeta['icon']) ?> me-1 text-primary"></i><?= htmlspecialchars($pMeta['label']) ?>
                                    </span>
                                    <span class="text-muted" style="font-size:0.75rem;"><?= htmlspecialchars($pMeta['description']) ?></span>
                                </span>
                            </label>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Create User</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit User Modal -->
<div class="modal fade" id="editUserModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form method="POST" class="modal-content">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>">
            <input type="hidden" name="action" value="update_user">
            <input type="hidden" name="user_id" id="editUserId">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-shield-check me-2"></i>Edit User: <span id="editUsernameLabel"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Full Name</label>
                        <input type="text" name="full_name" id="editFullName" class="form-control">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">New Password <span class="text-muted fw-normal">(leave blank to keep current)</span></label>
                        <input type="password" name="password" id="editPassword" class="form-control" placeholder="Optional new password">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Role</label>
                        <select name="role" id="editRole" class="form-select">
                            <option value="user">User (Custom Pages)</option>
                            <option value="admin">Admin (Includes Users &amp; Access)</option>
                        </select>
                    </div>
                    <div class="col-md-6 d-flex align-items-end">
                        <div class="form-check form-switch mb-2">
                            <input class="form-check-input" type="checkbox" name="is_active" id="editActive">
                            <label class="form-check-label small fw-semibold" for="editActive">Account Active</label>
                        </div>
                    </div>
                </div>

                <div class="border rounded p-3 bg-light">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="fw-semibold small">Pages This User Can View</span>
                        <div class="btn-group btn-group-sm">
                            <button type="button" class="btn btn-outline-secondary py-0" onclick="togglePageGroup('edit-page-cb', true)">Select All</button>
                            <button type="button" class="btn btn-outline-secondary py-0" onclick="togglePageGroup('edit-page-cb', false)">Clear</button>
                        </div>
                    </div>
                    <div class="row g-2">
                        <?php foreach ($portalPages as $pKey => $pMeta): ?>
                        <div class="col-md-6">
                            <label class="d-flex align-items-start gap-2 p-2 bg-white border rounded h-100" style="cursor:pointer;">
                                <input type="checkbox" name="pages[]" value="<?= htmlspecialchars($pKey) ?>"
                                       class="form-check-input mt-1 edit-page-cb">
                                <span>
                                    <span class="fw-semibold small d-block">
                                        <i class="bi <?= htmlspecialchars($pMeta['icon']) ?> me-1 text-primary"></i><?= htmlspecialchars($pMeta['label']) ?>
                                    </span>
                                    <span class="text-muted" style="font-size:0.75rem;"><?= htmlspecialchars($pMeta['description']) ?></span>
                                </span>
                            </label>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<script>
function togglePageGroup(className, checked) {
    document.querySelectorAll('.' + className).forEach(cb => {
        if (!cb.disabled) {
            cb.checked = checked;
        }
    });
}

document.getElementById('createRole').addEventListener('change', function () {
    if (this.value === 'admin') {
        togglePageGroup('create-page-cb', true);
    }
});

document.querySelectorAll('.edit-user-btn').forEach(btn => {
    btn.addEventListener('click', () => {
        const data = JSON.parse(btn.dataset.user);
        document.getElementById('editUserId').value = data.id;
        document.getElementById('editUsernameLabel').textContent = data.username;
        document.getElementById('editFullName').value = data.full_name || '';
        document.getElementById('editPassword').value = '';
        document.getElementById('editRole').value = data.role;
        document.getElementById('editRole').disabled = !!data.protected;
        document.getElementById('editActive').checked = data.is_active === 1;
        document.getElementById('editActive').disabled = !!data.protected;

        document.querySelectorAll('.edit-page-cb').forEach(cb => {
            cb.checked = Array.isArray(data.pages) && data.pages.includes(cb.value);
            cb.disabled = !!(data.protected && cb.value === 'users.php');
        });
    });
});
</script>

<?php include 'includes/footer.php'; ?>
