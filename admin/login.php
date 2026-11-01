<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

if (isLoggedIn()) { header('Location: ' . BASE_URL . '/' . currentRole() . '/dashboard.php'); exit; }

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $email = trim(strtolower($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';

    $stmt = $conn->prepare("SELECT id, name, email, password, role, status FROM users WHERE email = ? AND role = 'admin'");
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$user || !password_verify($password, $user['password'])) {
        $error = 'Invalid email or password.';
    } elseif ($user['status'] === 'blocked') {
        $error = 'This account has been blocked.';
    } else {
        loginUser($user);
        header('Location: ' . BASE_URL . '/admin/dashboard.php');
        exit;
    }
}
$pageTitle = 'Admin Login';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="auth-wrapper">
  <div class="auth-card">
    <div class="row g-0">
      <div class="col-md-5 auth-side">
        <i class="bi bi-shield-lock"></i>
        <h2 class="mt-3">Admin Console</h2>
        <p>Manage the entire FixMyCity platform — users, departments, complaint assignment, and citywide analytics.</p>
      </div>
      <div class="col-md-7 auth-form">
        <h3 class="mb-4 fw-bold">Admin Login</h3>
        <?php if ($error): ?><div class="alert alert-danger py-2"><?= e($error) ?></div><?php endif; ?>
        <form method="POST">
          <?= csrfField() ?>
          <div class="mb-3">
            <label class="form-label">Email Address</label>
            <input type="email" name="email" class="form-control" required autofocus>
          </div>
          <div class="mb-3">
            <label class="form-label">Password</label>
            <input type="password" name="password" class="form-control" required>
          </div>
          <button type="submit" class="btn btn-fmc w-100 py-2">Login</button>
        </form>
        <p class="text-center small mt-3 text-muted">Default seed login: admin@fixmycity.local / Admin@123</p>
      </div>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
