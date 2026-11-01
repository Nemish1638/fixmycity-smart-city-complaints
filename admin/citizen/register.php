
<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

if (isLoggedIn()) {
    header('Location: ' . BASE_URL . '/' . currentRole() . '/dashboard.php');
    exit;
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    $name = trim($_POST['name'] ?? '');
    $email = trim(strtolower($_POST['email'] ?? ''));
    $phone = trim($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if (strlen($name) < 2) {
        $errors[] = 'Please enter your full name.';
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }

    if (strlen($password) < 6) {
        $errors[] = 'Password must be at least 6 characters.';
    }

    if ($password !== $confirm) {
        $errors[] = 'Passwords do not match.';
    }

    if (!$errors) {
        $stmt = $conn->prepare(
            "SELECT id, is_verified FROM users WHERE email = ?"
        );
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $existing = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($existing && (int)$existing['is_verified'] === 1) {
            $errors[] = 'An account with this email already exists. Please login instead.';
        } else {
            $hash = password_hash($password, PASSWORD_BCRYPT);

            if ($existing) {
                // Reuse an existing unverified account without OTP.
                $upd = $conn->prepare(
                    "UPDATE users
                     SET name = ?, password = ?, phone = ?,
                         role = 'citizen', is_verified = 1,
                         otp_code = NULL, otp_expiry = NULL,
                         status = 'active'
                     WHERE id = ?"
                );

                $upd->bind_param(
                    'sssi',
                    $name,
                    $hash,
                    $phone,
                    $existing['id']
                );
                $upd->execute();
                $userId = (int)$existing['id'];
                $upd->close();
            } else {
                // Create a verified citizen account directly.
                $ins = $conn->prepare(
                    "INSERT INTO users
                     (name, email, phone, password, role,
                      is_verified, otp_code, otp_expiry, status)
                     VALUES (?, ?, ?, ?, 'citizen', 1, NULL, NULL, 'active')"
                );

                $ins->bind_param(
                    'ssss',
                    $name,
                    $email,
                    $phone,
                    $hash
                );
                $ins->execute();
                $userId = $ins->insert_id;
                $ins->close();
            }

            // Fetch the new account and log in automatically.
            $stmt = $conn->prepare(
                "SELECT id, name, email, role, department_id,
                        is_verified, status
                 FROM users WHERE id = ?"
            );
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            $user = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($user) {
                loginUser($user);

                setFlash(
                    'success',
                    'Registration successful! Welcome to FixMyCity.'
                );

                header('Location: ' . BASE_URL . '/citizen/dashboard.php');
                exit;
            } else {
                $errors[] = 'Account created, but automatic login failed. Please login.';
            }
        }
    }
}

$pageTitle = 'Citizen Registration';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="auth-wrapper">
  <div class="auth-card">
    <div class="row g-0">
      <div class="col-md-5 auth-side">
        <i class="bi bi-person-plus"></i>
        <h2 class="mt-3">Join FixMyCity</h2>
        <p>Report civic issues in your city and track them from submission to resolution — with AI-verified proof.</p>
      </div>

      <div class="col-md-7 auth-form">
        <h3 class="mb-4 fw-bold">Create Citizen Account</h3>

        <?php foreach ($errors as $err): ?>
          <div class="alert alert-danger py-2"><?= e($err) ?></div>
        <?php endforeach; ?>

        <form method="POST" novalidate>
          <?= csrfField() ?>

          <div class="mb-3">
            <label class="form-label">Full Name</label>
            <input type="text" name="name" class="form-control"
                   value="<?= e($_POST['name'] ?? '') ?>" required>
          </div>

          <div class="mb-3">
            <label class="form-label">Email Address</label>
            <input type="email" name="email" class="form-control"
                   value="<?= e($_POST['email'] ?? '') ?>" required>
          </div>

          <div class="mb-3">
            <label class="form-label">Phone Number</label>
            <input type="tel" name="phone" class="form-control"
                   value="<?= e($_POST['phone'] ?? '') ?>">
          </div>

          <div class="row">
            <div class="col-md-6 mb-3">
              <label class="form-label">Password</label>
              <input type="password" name="password"
                     class="form-control" required minlength="6">
            </div>

            <div class="col-md-6 mb-3">
              <label class="form-label">Confirm Password</label>
              <input type="password" name="confirm_password"
                     class="form-control" required minlength="6">
            </div>
          </div>

          <button type="submit" class="btn btn-fmc w-100 py-2">
            Register &amp; Go to Dashboard
          </button>
        </form>

        <p class="text-center mt-3 mb-0">
          Already have an account? <a href="login.php">Login here</a>
        </p>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
