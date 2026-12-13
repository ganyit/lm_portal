<?php
require_once 'config/db.php';
require_once 'includes/auth.php';

$existingUser = currentUser($pdo);
if ($existingUser) {
    $firstPage = getFirstAllowedPage($existingUser);
    if ($firstPage) {
        header('Location: ' . $firstPage);
        exit;
    }
}

$portalPages = getPortalPages();
$nextParam = $_GET['next'] ?? ($_POST['next'] ?? '');
$nextPage = array_key_exists($nextParam, $portalPages) ? $nextParam : '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid session token. Please try again.';
    } else {
        $username = $_POST['username'] ?? '';
        $password = $_POST['password'] ?? '';
        $result = loginUser($pdo, $username, $password);

        if ($result['ok']) {
            $loggedUser = $result['user'];
            if ($nextPage !== '' && canAccessPage($loggedUser, $nextPage)) {
                header('Location: ' . $nextPage);
                exit;
            }
            $firstPage = getFirstAllowedPage($loggedUser);
            if ($firstPage) {
                header('Location: ' . $firstPage);
                exit;
            }
            logoutUser();
            $error = 'Your account has no pages assigned. Please contact an administrator.';
        } else {
            $error = $result['error'];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In - LM School Finance Portal (2026–27)</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body class="bg-light d-flex align-items-center min-vh-100">
<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-5 col-lg-4">
            <div class="card border-0 shadow-sm rounded-3">
                <div class="card-body p-4">
                    <div class="text-center mb-4">
                        <div class="d-inline-flex align-items-center justify-content-center bg-primary bg-opacity-10 text-primary rounded-circle mb-2" style="width: 56px; height: 56px;">
                            <i class="bi bi-building-check fs-3"></i>
                        </div>
                        <h4 class="fw-bold mb-1">LM Expenses &amp; Fees</h4>
                        <p class="text-muted small mb-0">Sign in to continue &bull; 2026–27</p>
                    </div>

                    <?php if ($error): ?>
                        <div class="alert alert-danger py-2 small">
                            <i class="bi bi-exclamation-circle me-1"></i><?= htmlspecialchars($error) ?>
                        </div>
                    <?php endif; ?>

                    <form method="POST" autocomplete="off">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>">
                        <?php if ($nextPage !== ''): ?>
                            <input type="hidden" name="next" value="<?= htmlspecialchars($nextPage) ?>">
                        <?php endif; ?>

                        <div class="mb-3">
                            <label for="username" class="form-label small fw-semibold">Username</label>
                            <div class="input-group">
                                <span class="input-group-text bg-white"><i class="bi bi-person"></i></span>
                                <input type="text" id="username" name="username" class="form-control"
                                       value="<?= htmlspecialchars($_POST['username'] ?? '') ?>"
                                       placeholder="Enter username" required autofocus>
                            </div>
                        </div>

                        <div class="mb-4">
                            <label for="password" class="form-label small fw-semibold">Password</label>
                            <div class="input-group">
                                <span class="input-group-text bg-white"><i class="bi bi-lock"></i></span>
                                <input type="password" id="password" name="password" class="form-control"
                                       placeholder="Enter password" required>
                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary w-100 fw-semibold">
                            <i class="bi bi-box-arrow-in-right me-1"></i>Sign In
                        </button>
                    </form>
                </div>
            </div>
            <p class="text-center text-muted small mt-3 mb-0">
                LM School Financial Management System
            </p>
        </div>
    </div>
</div>
</body>
</html>
