<?php
/**
 * Shared header. Expects optional $pageTitle to be set before include.
 * Include AFTER requireRole()/session logic so currentUser() works.
 */
$pageTitle = $pageTitle ?? 'FixMyCity';
$user = currentUser();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($pageTitle) ?> | FixMyCity</title>

<!-- Bootstrap 5 -->
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<!-- Bootstrap Icons -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
<!-- Leaflet -->
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<!-- App CSS -->
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
</head>
<body>

<?php if ($user): ?>
<nav class="navbar navbar-expand-lg navbar-dark app-navbar sticky-top">
  <div class="container-fluid px-4">
    <a class="navbar-brand fw-bold" href="<?= BASE_URL ?>/<?= $user['role'] ?>/dashboard.php">
      <i class="bi bi-buildings-fill me-2"></i>FixMyCity
    </a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navMain">
      <span class="navbar-toggler-icon"></span>
    </button>
    <div class="collapse navbar-collapse" id="navMain">
      <ul class="navbar-nav me-auto mb-2 mb-lg-0">
        <?php if ($user['role'] === 'citizen'): ?>
          <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/citizen/dashboard.php"><i class="bi bi-speedometer2"></i> Dashboard</a></li>
          <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/citizen/submit_complaint.php"><i class="bi bi-plus-circle"></i> New Complaint</a></li>
          <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/citizen/history.php"><i class="bi bi-clock-history"></i> My Complaints</a></li>
        <?php elseif ($user['role'] === 'officer'): ?>
          <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/officer/dashboard.php"><i class="bi bi-speedometer2"></i> Dashboard</a></li>
          <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/officer/complaints.php"><i class="bi bi-list-task"></i> Assigned Complaints</a></li>
          <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/officer/reports.php"><i class="bi bi-bar-chart"></i> Reports</a></li>
        <?php elseif ($user['role'] === 'admin'): ?>
          <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/admin/dashboard.php"><i class="bi bi-speedometer2"></i> Dashboard</a></li>
          <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/admin/complaints.php"><i class="bi bi-list-task"></i> Complaints</a></li>
          <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/admin/manage_users.php"><i class="bi bi-people"></i> Users</a></li>
          <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/admin/manage_departments.php"><i class="bi bi-diagram-3"></i> Departments</a></li>
          <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/admin/reports.php"><i class="bi bi-graph-up"></i> Analytics</a></li>
        <?php endif; ?>
      </ul>
      <ul class="navbar-nav">
        <li class="nav-item dropdown">
          <a class="nav-link dropdown-toggle" href="#" data-bs-toggle="dropdown">
            <i class="bi bi-person-circle"></i> <?= e($user['name']) ?>
            <span class="badge bg-light text-dark ms-1 text-capitalize"><?= e($user['role']) ?></span>
          </a>
          <ul class="dropdown-menu dropdown-menu-end">
            <li><a class="dropdown-item" href="<?= BASE_URL ?>/logout.php"><i class="bi bi-box-arrow-right"></i> Logout</a></li>
          </ul>
        </li>
      </ul>
    </div>
  </div>
</nav>
<?php endif; ?>

<main class="app-main">
<?php $flash = getFlash(); if ($flash): ?>
  <div class="container-fluid px-4 pt-3">
    <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show" role="alert">
      <?= e($flash['message']) ?>
      <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
  </div>
<?php endif; ?>
