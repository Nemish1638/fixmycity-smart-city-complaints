
<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

if (isLoggedIn()) {
    header('Location: ' . BASE_URL . '/' . currentRole() . '/dashboard.php');
    exit;
}

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    $email = trim(strtolower($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';

    $stmt = $conn->prepare(
        "SELECT id, name, email, password, role, department_id,
                is_verified, status
         FROM users
         WHERE email = ? AND role = 'citizen'"
    );

    $stmt->bind_param('s', $email);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$user || !password_verify($password, $user['password'])) {
        $error = 'Invalid email or password.';
    } elseif ($user['status'] === 'blocked') {
        $error = 'Your account has been blocked. Please contact the administrator.';
    } else {
        // OTP verification is disabled for citizen login.
        // Automatically verify older unverified citizen accounts.
        if (!(int)$user['is_verified']) {
            $verify = $conn->prepare(
                "UPDATE users
                 SET is_verified = 1, otp_code = NULL, otp_expiry = NULL
                 WHERE id = ? AND role = 'citizen'"
            );

            $verify->bind_param('i', $user['id']);
            $verify->execute();
            $verify->close();

            $user['is_verified'] = 1;
        }

        loginUser($user);

        header('Location: ' . BASE_URL . '/citizen/dashboard.php');
        exit;
    }
}

$pageTitle = 'Citizen Login';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="auth-wrapper">
  <div class="auth-card">
    <div class="row g-0">

      <div class="col-md-5 auth-side">
        <i class="bi bi-person-check"></i>
        <h2 class="mt-3">Welcome Back</h2>
        <p>Login to submit new complaints and track the ones you've already reported.</p>
      </div>

      <div class="col-md-7 auth-form">
        <h3 class="mb-4 fw-bold">Citizen Login</h3>

        <?php if ($error): ?>
          <div class="alert alert-danger py-2">
            <?= e($error) ?>
          </div>
        <?php endif; ?>

        <form method="POST">
          <?= csrfField() ?>

          <div class="mb-3">
            <label class="form-label">Email Address</label>
            <input type="email" name="email" class="form-control"
                   required autofocus>
          </div>

          <div class="mb-3">
            <label class="form-label">Password</label>
            <input type="password" name="password"
                   class="form-control" required>
          </div>

          <button type="submit" class="btn btn-fmc w-100 py-2">
            Login
          </button>
        </form>

        <p class="text-center mt-3 mb-0">
          New here? <a href="register.php">Create an account</a>
        </p>

        <p class="text-center small">
          <a href="<?= BASE_URL ?>/officer/login.php">Officer Login</a>
          &middot;
          <a href="<?= BASE_URL ?>/admin/login.php">Admin Login</a>
        </p>
      </div>

    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
