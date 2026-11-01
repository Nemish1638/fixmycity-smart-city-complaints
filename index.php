<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

if (isLoggedIn()) {
    header('Location: ' . BASE_URL . '/' . currentRole() . '/dashboard.php');
    exit;
}

$pageTitle = 'Welcome';
require_once __DIR__ . '/includes/header.php';
?>

<div class="container py-5">
  <div class="text-center mb-5">
    <i class="bi bi-buildings-fill" style="font-size:3.5rem;color:#14555a;"></i>
    <h1 class="fw-bold mt-3" style="color:#0d3b3e;">FixMyCity</h1>
    <p class="text-muted fs-5">Smart City Complaint Management System — Report civic issues, track resolution, verified by AI.</p>
  </div>

  <div class="row g-4 justify-content-center">
    <div class="col-md-4">
      <div class="card h-100 text-center p-4">
        <i class="bi bi-person-fill" style="font-size:2.5rem;color:#14555a;"></i>
        <h4 class="mt-3">Citizen</h4>
        <p class="text-muted">Report complaints, upload photos, pick location on map, track status.</p>
        <div class="d-grid gap-2 mt-auto">
          <a href="citizen/login.php" class="btn btn-fmc">Login</a>
          <a href="citizen/register.php" class="btn btn-outline-fmc">Register</a>
        </div>
      </div>
    </div>
    <div class="col-md-4">
      <div class="card h-100 text-center p-4">
        <i class="bi bi-person-badge-fill" style="font-size:2.5rem;color:#14555a;"></i>
        <h4 class="mt-3">Department Officer</h4>
        <p class="text-muted">View assigned complaints, update status, upload resolution proof.</p>
        <div class="d-grid gap-2 mt-auto">
          <a href="officer/login.php" class="btn btn-fmc">Officer Login</a>
        </div>
      </div>
    </div>
    <div class="col-md-4">
      <div class="card h-100 text-center p-4">
        <i class="bi bi-shield-lock-fill" style="font-size:2.5rem;color:#14555a;"></i>
        <h4 class="mt-3">Admin</h4>
        <p class="text-muted">Manage users, departments, assign complaints, view analytics.</p>
        <div class="d-grid gap-2 mt-auto">
          <a href="admin/login.php" class="btn btn-fmc">Admin Login</a>
        </div>
      </div>
    </div>
  </div>

  <div class="row mt-5 g-4">
    <div class="col-md-3 col-6 text-center">
      <i class="bi bi-camera fs-2" style="color:#e8a33d;"></i>
      <p class="fw-semibold mt-2 mb-0">Photo Evidence</p>
    </div>
    <div class="col-md-3 col-6 text-center">
      <i class="bi bi-geo-alt fs-2" style="color:#e8a33d;"></i>
      <p class="fw-semibold mt-2 mb-0">Map Location</p>
    </div>
    <div class="col-md-3 col-6 text-center">
      <i class="bi bi-robot fs-2" style="color:#e8a33d;"></i>
      <p class="fw-semibold mt-2 mb-0">AI Verification</p>
    </div>
    <div class="col-md-3 col-6 text-center">
      <i class="bi bi-graph-up-arrow fs-2" style="color:#e8a33d;"></i>
      <p class="fw-semibold mt-2 mb-0">Live Analytics</p>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
