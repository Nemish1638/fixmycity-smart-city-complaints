<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
requireRole(['admin']);

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    if (isset($_POST['add_officer'])) {
        $name = trim($_POST['name'] ?? '');
        $email = trim(strtolower($_POST['email'] ?? ''));
        $password = $_POST['password'] ?? '';
        $departmentId = (int)($_POST['department_id'] ?? 0);

        if (strlen($name) < 2) $errors[] = 'Enter a valid name.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Enter a valid email.';
        if (strlen($password) < 6) $errors[] = 'Password must be at least 6 characters.';
        if (!$departmentId) $errors[] = 'Select a department.';

        if (!$errors) {
            $chk = $conn->prepare("SELECT id FROM users WHERE email = ?");
            $chk->bind_param('s', $email);
            $chk->execute();
            if ($chk->get_result()->fetch_assoc()) {
                $errors[] = 'A user with this email already exists.';
            }
            $chk->close();
        }

        if (!$errors) {
            $hash = password_hash($password, PASSWORD_BCRYPT);
            $ins = $conn->prepare("INSERT INTO users (name, email, password, role, department_id, is_verified) VALUES (?, ?, ?, 'officer', ?, 1)");
            $ins->bind_param('sssi', $name, $email, $hash, $departmentId);
            $ins->execute();
            $ins->close();
            setFlash('success', "Officer account created for {$name}.");
            header('Location: manage_users.php');
            exit;
        }
    } elseif (isset($_POST['toggle_status'])) {
        $uid = (int)$_POST['user_id'];
        $conn->query("UPDATE users SET status = IF(status='active','blocked','active') WHERE id = $uid AND role != 'admin'");
        setFlash('success', 'User status updated.');
        header('Location: manage_users.php');
        exit;
    }
}

$departments = $conn->query("SELECT id, name FROM departments ORDER BY name")->fetch_all(MYSQLI_ASSOC);
$roleFilter = $_GET['role'] ?? 'officer';
$allowedRoles = ['citizen','officer','admin'];
if (!in_array($roleFilter, $allowedRoles, true)) $roleFilter = 'officer';

$stmt = $conn->prepare("SELECT u.*, d.name AS department_name FROM users u LEFT JOIN departments d ON d.id = u.department_id WHERE u.role = ? ORDER BY u.created_at DESC");
$stmt->bind_param('s', $roleFilter);
$stmt->execute();
$users = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$pageTitle = 'Manage Users';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="container-fluid px-4 py-4">
  <h3 class="fw-bold mb-4"><i class="bi bi-people"></i> Manage Users</h3>

  <?php foreach ($errors as $err): ?><div class="alert alert-danger"><?= e($err) ?></div><?php endforeach; ?>

  <div class="row g-4">
    <div class="col-lg-4">
      <div class="card">
        <div class="card-header">Add Department Officer</div>
        <div class="card-body">
          <form method="POST">
            <?= csrfField() ?>
            <div class="mb-3"><label class="form-label">Full Name</label><input type="text" name="name" class="form-control" required></div>
            <div class="mb-3"><label class="form-label">Email</label><input type="email" name="email" class="form-control" required></div>
            <div class="mb-3"><label class="form-label">Password</label><input type="password" name="password" class="form-control" required minlength="6"></div>
            <div class="mb-3">
              <label class="form-label">Department</label>
              <select name="department_id" class="form-select" required>
                <option value="">-- Select --</option>
                <?php foreach ($departments as $d): ?><option value="<?= $d['id'] ?>"><?= e($d['name']) ?></option><?php endforeach; ?>
              </select>
            </div>
            <button type="submit" name="add_officer" class="btn btn-fmc w-100">Create Officer Account</button>
          </form>
        </div>
      </div>
    </div>

    <div class="col-lg-8">
      <div class="card">
        <div class="card-header d-flex gap-2">
          <a href="manage_users.php?role=citizen" class="btn btn-sm <?= $roleFilter==='citizen'?'btn-fmc':'btn-outline-fmc' ?>">Citizens</a>
          <a href="manage_users.php?role=officer" class="btn btn-sm <?= $roleFilter==='officer'?'btn-fmc':'btn-outline-fmc' ?>">Officers</a>
          <a href="manage_users.php?role=admin" class="btn btn-sm <?= $roleFilter==='admin'?'btn-fmc':'btn-outline-fmc' ?>">Admins</a>
        </div>
        <div class="card-body p-0">
          <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
              <thead><tr><th>Name</th><th>Email</th><?php if ($roleFilter==='officer'): ?><th>Department</th><?php endif; ?><th>Status</th><th>Joined</th><th></th></tr></thead>
              <tbody>
              <?php foreach ($users as $u): ?>
                <tr>
                  <td><?= e($u['name']) ?></td>
                  <td class="small"><?= e($u['email']) ?></td>
                  <?php if ($roleFilter==='officer'): ?><td class="small"><?= e($u['department_name'] ?? '—') ?></td><?php endif; ?>
                  <td><span class="badge <?= $u['status']==='active'?'bg-success':'bg-danger' ?> text-capitalize"><?= e($u['status']) ?></span></td>
                  <td class="small"><?= date('d M Y', strtotime($u['created_at'])) ?></td>
                  <td>
                    <?php if ($roleFilter !== 'admin'): ?>
                    <form method="POST" class="d-inline" onsubmit="return confirm('Change status for <?= e($u['name']) ?>?');">
                      <?= csrfField() ?>
                      <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                      <button type="submit" name="toggle_status" class="btn btn-sm btn-outline-secondary">
                        <?= $u['status']==='active' ? 'Block' : 'Unblock' ?>
                      </button>
                    </form>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
              <?php if (!$users): ?><tr><td colspan="6" class="text-center text-muted py-4">No users found.</td></tr><?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
