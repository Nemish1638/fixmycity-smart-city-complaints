<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
requireRole(['admin']);

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    if (isset($_POST['add_department'])) {
        $name = trim($_POST['name'] ?? '');
        $desc = trim($_POST['description'] ?? '');
        if (strlen($name) < 2) {
            $errors[] = 'Enter a valid department name.';
        } else {
            $ins = $conn->prepare("INSERT INTO departments (name, description) VALUES (?, ?)");
            $ins->bind_param('ss', $name, $desc);
            $ins->execute();
            $ins->close();
            setFlash('success', 'Department added.');
            header('Location: manage_departments.php'); exit;
        }
    } elseif (isset($_POST['add_category'])) {
        $name = trim($_POST['cat_name'] ?? '');
        $deptId = (int)($_POST['department_id'] ?? 0);
        if (strlen($name) < 2 || !$deptId) {
            $errors[] = 'Enter a valid category name and select a department.';
        } else {
            $ins = $conn->prepare("INSERT INTO categories (name, department_id) VALUES (?, ?)");
            $ins->bind_param('si', $name, $deptId);
            $ins->execute();
            $ins->close();
            setFlash('success', 'Category added.');
            header('Location: manage_departments.php'); exit;
        }
    }
}

$departments = $conn->query("SELECT d.*, (SELECT COUNT(*) FROM users u WHERE u.department_id=d.id AND u.role='officer') AS officer_count,
    (SELECT COUNT(*) FROM complaints c WHERE c.department_id=d.id) AS complaint_count
    FROM departments d ORDER BY d.name")->fetch_all(MYSQLI_ASSOC);
$categories = $conn->query("SELECT c.*, d.name AS dept_name FROM categories c JOIN departments d ON d.id = c.department_id ORDER BY d.name, c.name")->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Manage Departments';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="container-fluid px-4 py-4">
  <h3 class="fw-bold mb-4"><i class="bi bi-diagram-3"></i> Departments &amp; Categories</h3>
  <?php foreach ($errors as $err): ?><div class="alert alert-danger"><?= e($err) ?></div><?php endforeach; ?>

  <div class="row g-4">
    <div class="col-lg-6">
      <div class="card mb-4">
        <div class="card-header">Add Department</div>
        <div class="card-body">
          <form method="POST" class="row g-2">
            <?= csrfField() ?>
            <div class="col-md-5"><input type="text" name="name" class="form-control" placeholder="Department name" required></div>
            <div class="col-md-5"><input type="text" name="description" class="form-control" placeholder="Description"></div>
            <div class="col-md-2"><button type="submit" name="add_department" class="btn btn-fmc w-100">Add</button></div>
          </form>
        </div>
      </div>
      <div class="card">
        <div class="card-header">All Departments</div>
        <div class="card-body p-0">
          <table class="table mb-0 align-middle">
            <thead><tr><th>Name</th><th>Officers</th><th>Complaints</th></tr></thead>
            <tbody>
            <?php foreach ($departments as $d): ?>
              <tr><td><?= e($d['name']) ?><br><small class="text-muted"><?= e($d['description']) ?></small></td><td><?= (int)$d['officer_count'] ?></td><td><?= (int)$d['complaint_count'] ?></td></tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <div class="col-lg-6">
      <div class="card mb-4">
        <div class="card-header">Add Complaint Category</div>
        <div class="card-body">
          <form method="POST" class="row g-2">
            <?= csrfField() ?>
            <div class="col-md-5"><input type="text" name="cat_name" class="form-control" placeholder="Category name" required></div>
            <div class="col-md-5">
              <select name="department_id" class="form-select" required>
                <option value="">-- Department --</option>
                <?php foreach ($departments as $d): ?><option value="<?= $d['id'] ?>"><?= e($d['name']) ?></option><?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-2"><button type="submit" name="add_category" class="btn btn-fmc w-100">Add</button></div>
          </form>
        </div>
      </div>
      <div class="card">
        <div class="card-header">All Categories</div>
        <div class="card-body p-0">
          <table class="table mb-0 align-middle">
            <thead><tr><th>Category</th><th>Department</th></tr></thead>
            <tbody>
            <?php foreach ($categories as $c): ?>
              <tr><td><?= e($c['name']) ?></td><td><?= e($c['dept_name']) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
