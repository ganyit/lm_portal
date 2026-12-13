<?php
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/**
 * Ordered registry of all portal pages available for permission assignment.
 */
function getPortalPages(): array {
    return [
        'index.php' => [
            'label' => 'Dashboard',
            'icon' => 'bi-speedometer2',
            'description' => 'Executive KPIs, charts, and financial notes',
        ],
        'expenses.php' => [
            'label' => 'Monthly Expenses',
            'icon' => 'bi-table',
            'description' => 'Monthly expense matrix and categories',
        ],
        'salaries.php' => [
            'label' => 'Teachers Salary',
            'icon' => 'bi-people',
            'description' => 'Staff payroll matrix and salary sync',
        ],
        'fees.php' => [
            'label' => 'Student Fees',
            'icon' => 'bi-mortarboard',
            'description' => 'Student fee ledger and payments',
        ],
        'defaulters.php' => [
            'label' => 'Defaulters',
            'icon' => 'bi-exclamation-triangle',
            'description' => 'Class-wise fee defaulters and term deadlines',
        ],
        'misc.php' => [
            'label' => 'Misc & Budgets',
            'icon' => 'bi-list-check',
            'description' => 'Recurring rates and planned budgets',
        ],
        'import_csv.php' => [
            'label' => 'Import CSV',
            'icon' => 'bi-upload',
            'description' => 'Bulk-load student records from CSV',
        ],
        'users.php' => [
            'label' => 'Users & Access',
            'icon' => 'bi-shield-lock',
            'description' => 'Create users and manage page permissions',
        ],
    ];
}

/**
 * Ensures auth tables exist and seeds the default admin/admin user if users is empty.
 */
function ensureAuthSchema(PDO $pdo): void {
    static $initialized = false;
    if ($initialized) {
        return;
    }
    $initialized = true;

    try {
        $count = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
        if ($count > 0) {
            return;
        }
    } catch (PDOException $e) {
        // Table does not exist yet; create auth tables below.
    }

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `users` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `username` VARCHAR(100) NOT NULL UNIQUE,
            `full_name` VARCHAR(150) NOT NULL DEFAULT '',
            `password_hash` VARCHAR(255) NOT NULL,
            `role` ENUM('admin', 'user') NOT NULL DEFAULT 'user',
            `is_active` TINYINT(1) NOT NULL DEFAULT 1,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `user_permissions` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `user_id` INT NOT NULL,
            `page_key` VARCHAR(50) NOT NULL,
            UNIQUE KEY `uniq_user_page` (`user_id`, `page_key`),
            FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $count = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
    if ($count === 0) {
        $hash = password_hash('admin', PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("
            INSERT INTO users (username, full_name, password_hash, role, is_active)
            VALUES (?, ?, ?, 'admin', 1)
        ");
        $stmt->execute(['admin', 'Administrator', $hash]);
        $adminId = (int)$pdo->lastInsertId();

        $permStmt = $pdo->prepare("INSERT IGNORE INTO user_permissions (user_id, page_key) VALUES (?, ?)");
        foreach (array_keys(getPortalPages()) as $pageKey) {
            $permStmt->execute([$adminId, $pageKey]);
        }
    }
}

function csrfToken(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrf(?string $token): bool {
    return is_string($token)
        && isset($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Loads the currently signed-in active user and their allowed pages from DB.
 */
function currentUser(PDO $pdo): ?array {
    static $cachedLoaded = false;
    static $cachedUser = null;

    if ($cachedLoaded) {
        return $cachedUser;
    }
    $cachedLoaded = true;

    ensureAuthSchema($pdo);

    if (empty($_SESSION['user_id'])) {
        return null;
    }

    $stmt = $pdo->prepare("SELECT id, username, full_name, role, is_active FROM users WHERE id = ? LIMIT 1");
    $stmt->execute([(int)$_SESSION['user_id']]);
    $user = $stmt->fetch();

    if (!$user || (int)$user['is_active'] !== 1) {
        logoutUser();
        return null;
    }

    $permStmt = $pdo->prepare("SELECT page_key FROM user_permissions WHERE user_id = ?");
    $permStmt->execute([(int)$user['id']]);
    $allowed = $permStmt->fetchAll(PDO::FETCH_COLUMN);

    $validKeys = array_keys(getPortalPages());
    $user['allowed_pages'] = array_values(array_intersect($validKeys, $allowed));
    $cachedUser = $user;

    return $cachedUser;
}

function loginUser(PDO $pdo, string $username, string $password): array {
    ensureAuthSchema($pdo);

    $stmt = $pdo->prepare("SELECT id, username, full_name, password_hash, role, is_active FROM users WHERE username = ? LIMIT 1");
    $stmt->execute([trim($username)]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        return ['ok' => false, 'error' => 'Invalid username or password.'];
    }

    if ((int)$user['is_active'] !== 1) {
        return ['ok' => false, 'error' => 'Your account is inactive. Please contact an administrator.'];
    }

    session_regenerate_id(true);
    $_SESSION['user_id'] = (int)$user['id'];
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    $permStmt = $pdo->prepare("SELECT page_key FROM user_permissions WHERE user_id = ?");
    $permStmt->execute([(int)$user['id']]);
    $allowed = $permStmt->fetchAll(PDO::FETCH_COLUMN);

    $validKeys = array_keys(getPortalPages());
    $user['allowed_pages'] = array_values(array_intersect($validKeys, $allowed));

    return ['ok' => true, 'user' => $user];
}

function logoutUser(): void {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    session_destroy();
}

function canAccessPage(?array $user, string $pageKey): bool {
    if (!$user) {
        return false;
    }
    return in_array($pageKey, $user['allowed_pages'] ?? [], true);
}

function getFirstAllowedPage(?array $user): ?string {
    if (!$user || empty($user['allowed_pages'])) {
        return null;
    }
    return $user['allowed_pages'][0];
}

/**
 * Enforces authentication and page-level authorization before page logic executes.
 */
function requirePageAccess(PDO $pdo, string $pageKey): array {
    $user = currentUser($pdo);
    if (!$user) {
        $next = array_key_exists($pageKey, getPortalPages()) ? '?next=' . urlencode($pageKey) : '';
        header('Location: login.php' . $next);
        exit;
    }

    if (!canAccessPage($user, $pageKey)) {
        http_response_code(403);
        $authUser = $user;
        $firstPage = getFirstAllowedPage($user);
        include __DIR__ . '/header.php';
        ?>
        <div class="row justify-content-center py-5">
            <div class="col-md-6">
                <div class="card border-0 shadow-sm text-center p-4">
                    <div class="text-danger mb-2"><i class="bi bi-shield-exclamation fs-1"></i></div>
                    <h4 class="fw-bold">Access Denied</h4>
                    <p class="text-muted mb-4">
                        Your account (<strong><?= htmlspecialchars($user['username']) ?></strong>) does not have permission to view this page.
                    </p>
                    <div class="d-flex justify-content-center gap-2">
                        <?php if ($firstPage): ?>
                            <a href="<?= htmlspecialchars($firstPage) ?>" class="btn btn-primary">
                                <i class="bi bi-arrow-left me-1"></i>Go to Allowed Page
                            </a>
                        <?php endif; ?>
                        <a href="logout.php" class="btn btn-outline-secondary">
                            <i class="bi bi-box-arrow-right me-1"></i>Logout
                        </a>
                    </div>
                </div>
            </div>
        </div>
        <?php
        include __DIR__ . '/footer.php';
        exit;
    }

    return $user;
}
