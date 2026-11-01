<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

if (empty($_SESSION['pending_verify_user_id'])) {
    header('Location: ' . BASE_URL . '/citizen/register.php');
    exit;
}
$userId = $_SESSION['pending_verify_user_id'];
$email = $_SESSION['pending_verify_email'];
$errors = [];
$info = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    if (isset($_POST['resend'])) {
        $otp = generateOTP();
        $otpExpiry = date('Y-m-d H:i:s', strtotime('+10 minutes'));
        $stmt = $conn->prepare("UPDATE users SET otp_code=?, otp_expiry=? WHERE id=?");
        $stmt->bind_param('ssi', $otp, $otpExpiry, $userId);
        $stmt->execute();
        $stmt->close();

        $u = $conn->prepare("SELECT name FROM users WHERE id=?");
        $u->bind_param('i', $userId);
        $u->execute();
        $name = $u->get_result()->fetch_assoc()['name'] ?? 'there';
        $u->close();

        $body = emailTemplate('Your new OTP', "<p>Hi {$name},</p><p>Your new verification code is:</p>
            <p style='font-size:28px;font-weight:700;letter-spacing:8px;color:#0d3b3e;text-align:center;'>{$otp}</p>");
        $sent = sendMail($email, $name, 'FixMyCity - New OTP', $body);
        $info = $sent ? 'A new OTP has been sent to your email.' : 'Could not send email — check server SMTP config.';
        if (!$sent) error_log("FixMyCity DEV OTP resend for $email = $otp");
    } else {
        $otpInput = trim($_POST['otp'] ?? '');
        $stmt = $conn->prepare("SELECT otp_code, otp_expiry, name, email, role, department_id FROM users WHERE id=?");
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$user) {
            $errors[] = 'Session expired. Please register again.';
        } elseif (strtotime($user['otp_expiry']) < time()) {
            $errors[] = 'OTP has expired. Please request a new one.';
        } elseif ($otpInput !== $user['otp_code']) {
            $errors[] = 'Incorrect OTP. Please try again.';
        } else {
            $upd = $conn->prepare("UPDATE users SET is_verified=1, otp_code=NULL, otp_expiry=NULL WHERE id=?");
            $upd->bind_param('i', $userId);
            $upd->execute();
            $upd->close();

            unset($_SESSION['pending_verify_user_id'], $_SESSION['pending_verify_email']);

            $user['id'] = $userId;
            loginUser($user);
            setFlash('success', 'Email verified successfully! Welcome to FixMyCity.');
            header('Location: ' . BASE_URL . '/citizen/dashboard.php');
            exit;
        }
    }
}

$pageTitle = 'Verify Email';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="auth-wrapper">
  <div class="auth-card" style="max-width:520px;">
    <div class="auth-form text-center">
      <i class="bi bi-envelope-check" style="font-size:2.5rem;color:#14555a;"></i>
      <h3 class="mt-3 fw-bold">Verify Your Email</h3>
      <p class="text-muted">We've sent a 6-digit OTP to <strong><?= e($email) ?></strong></p>

      <?php foreach ($errors as $err): ?><div class="alert alert-danger py-2"><?= e($err) ?></div><?php endforeach; ?>
      <?php if ($info): ?><div class="alert alert-info py-2"><?= e($info) ?></div><?php endif; ?>

      <form method="POST">
        <?= csrfField() ?>
        <input type="text" name="otp" class="form-control otp-input mb-3" maxlength="6" placeholder="------" autofocus required>
        <button type="submit" class="btn btn-fmc w-100 py-2 mb-3">Verify &amp; Continue</button>
      </form>
      <form method="POST">
        <?= csrfField() ?>
        <button type="submit" name="resend" value="1" id="resendBtn" data-label="Resend OTP" class="btn btn-outline-fmc w-100">Resend OTP</button>
      </form>
    </div>
  </div>
</div>
<script>startOtpTimer('resendBtn', 45);</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
