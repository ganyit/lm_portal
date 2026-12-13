<?php
$current_page = basename($_SERVER['PHP_SELF']);
$ayCode = isset($pdo) ? getActiveAcademicYear($pdo) : '26-27';
$ayLabel = isset($pdo) ? getAcademicYearLabel($pdo, $ayCode) : '2026–27';
$allAcademicYears = isset($pdo) ? getAcademicYears($pdo) : [];
$portalPages = function_exists('getPortalPages') ? getPortalPages() : [];
$navHome = (isset($authUser) && function_exists('getFirstAllowedPage'))
    ? (getFirstAllowedPage($authUser) ?? 'login.php')
    : 'index.php';
$navHomeHref = $navHome === 'login.php' ? 'login.php' : ayUrl($navHome, [], $ayCode);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>LM School Finance Portal (<?= htmlspecialchars($ayLabel) ?>)</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body class="bg-light">
<nav class="navbar navbar-expand-lg navbar-dark bg-primary shadow-sm sticky-top">
    <div class="container-fluid px-4">
        <a class="navbar-brand fw-bold" href="<?= htmlspecialchars($navHomeHref) ?>">
            <i class="bi bi-building-check me-2"></i>LM Expenses & Fees
        </a>
        <form method="GET" class="d-flex align-items-center ms-2 me-auto">
            <?php foreach ($_GET as $gk => $gv): if ($gk !== 'ay' && !is_array($gv)): ?>
                <input type="hidden" name="<?= htmlspecialchars($gk) ?>" value="<?= htmlspecialchars($gv) ?>">
            <?php endif; endforeach; ?>
            <span class="badge bg-light text-primary me-1"><i class="bi bi-calendar3 me-1"></i>AY</span>
            <select name="ay" class="form-select form-select-sm fw-semibold" style="width:auto;" onchange="this.form.submit()">
                <?php foreach ($allAcademicYears as $ayItem): ?>
                    <option value="<?= htmlspecialchars($ayItem['code']) ?>" <?= $ayItem['code'] === $ayCode ? 'selected' : '' ?>>
                        <?= htmlspecialchars($ayItem['label']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </form>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navMenu">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navMenu">
            <ul class="navbar-nav ms-auto mb-2 mb-lg-0 gap-1 align-items-lg-center">
                <?php foreach ($portalPages as $pageKey => $pageMeta): ?>
                    <?php if (!isset($authUser) || canAccessPage($authUser, $pageKey)): ?>
                    <li class="nav-item">
                        <a class="nav-link <?= $current_page === $pageKey ? 'active fw-semibold' : '' ?>" href="<?= htmlspecialchars(ayUrl($pageKey, [], $ayCode)) ?>">
                            <i class="bi <?= htmlspecialchars($pageMeta['icon']) ?> me-1"></i><?= htmlspecialchars($pageMeta['label']) ?>
                        </a>
                    </li>
                    <?php endif; ?>
                <?php endforeach; ?>

                <?php if (!empty($authUser)): ?>
                <li class="nav-item ms-lg-2 d-flex align-items-center gap-2 border-start border-light border-opacity-25 ps-lg-3">
                    <span class="text-white-50 small">
                        <i class="bi bi-person-circle me-1"></i><?= htmlspecialchars($authUser['username']) ?>
                    </span>
                    <a class="btn btn-outline-light btn-sm py-0 px-2" href="logout.php" title="Sign Out">
                        <i class="bi bi-box-arrow-right me-1"></i>Logout
                    </a>
                </li>
                <?php endif; ?>
            </ul>
        </div>
    </div>
</nav>
<main class="container-fluid px-4 py-4">
