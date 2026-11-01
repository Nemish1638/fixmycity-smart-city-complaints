<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
requireRole(['admin']);

$statusFilter = $_GET['status'] ?? '';
$deptFilter = (int)($_GET['department'] ?? 0);

$sql = "SELECT c.id, c.ticket_no, c.title, c.status, c.priority, c.ai_is_suspicious, c.created_at,
    cat.name AS category_name, d.name AS department_name, cz.name AS citizen_name, o.name AS officer_name
    FROM complaints c
    JOIN categories cat ON cat.id = c.category_id
    JOIN departments d ON d.id = c.department_id
    JOIN users cz ON cz.id = c.citizen_id
    LEFT JOIN users o ON o.id = c.assigned_officer_id
    WHERE 1=1";
$types = ''; $params = [];
if ($statusFilter && in_array($statusFilter, ['pending','assigned','in_progress','resolved','rejected'], true)) {
    $sql .= " AND c.status = ?"; $types .= 's'; $params[] = $statusFilter;
}
if ($deptFilter) {
    $sql .= " AND c.department_id = ?"; $types .= 'i'; $params[] = $deptFilter;
}
$sql .= " ORDER BY c.created_at DESC LIMIT 200";

$stmt = $conn->prepare($sql);
if ($types) $stmt->bind_param($types, ...$params);
$stmt->execute();
$complaints = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$departments = $conn->query("SELECT id, name FROM departments ORDER BY name")->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'All Complaints';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="container-fluid px-4 py-4">
  <h3 class="fw-bold mb-4"><i class="bi bi-list-task"></i> All Complaints</h3>

  <div class="d-flex flex-wrap gap-2 mb-3 align-items-center">
    <a href="complaints.php" class="btn btn-sm <?= !$statusFilter?'btn-fmc':'btn-outline-fmc' ?>">All Status</a>
    <?php foreach (['pending'=>'Pending','assigned'=>'Assigned','in_progress'=>'In Progress','resolved'=>'Resolved','rejected'=>'Rejected'] as $val=>$label): ?>
      <a href="complaints.php?status=<?= $val ?><?= $deptFilter?'&department='.$deptFilter:'' ?>" class="btn btn-sm <?= $statusFilter===$val?'btn-fmc':'btn-outline-fmc' ?>"><?= $label ?></a>
    <?php endforeach; ?>
    <select class="form-select form-select-sm w-auto ms-auto" onchange="window.location='complaints.php?department='+this.value+'<?= $statusFilter?'&status='.$statusFilter:'' ?>'">
      <option value="0">All Departments</option>
      <?php foreach ($departments as $d): ?>
        <option value="<?= $d['id'] ?>" <?= $deptFilter==$d['id']?'selected':'' ?>><?= e($d['name']) ?></option>
      <?php endforeach; ?>
    </select>
  </div>

  <div class="card">
    <div class="card-body p-0">
      <?php if (!$complaints): ?>
        <p class="text-muted text-center py-5 mb-0">No complaints found.</p>
      <?php else: ?>
      <div class="table-responsive">
        <table class="table table-hover mb-0 align-middle">
          <thead><tr><th>Ticket</th><th>Title</th><th>Citizen</th><th>Dept.</th><th>Officer</th><th>Priority</th><th>Status</th><th>Date</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($complaints as $c): ?>
            <tr>
              <td class="fw-semibold small"><?= e($c['ticket_no']) ?></td>
              <td class="small"><?= e($c['title']) ?> <?php if ($c['ai_is_suspicious']): ?><i class="bi bi-flag-fill text-danger"></i><?php endif; ?></td>
              <td class="small"><?= e($c['citizen_name']) ?></td>
              <td class="small"><?= e($c['department_name']) ?></td>
              <td class="small"><?= $c['officer_name'] ? e($c['officer_name']) : '<span class="text-muted">—</span>' ?></td>
              <td><span class="badge <?= priorityBadgeClass($c['priority']) ?> text-capitalize"><?= e($c['priority']) ?></span></td>
              <td><span class="badge <?= statusBadgeClass($c['status']) ?> text-capitalize"><?= str_replace('_',' ',e($c['status'])) ?></span></td>
              <td class="small"><?= date('d M Y', strtotime($c['created_at'])) ?></td>
              <td><a href="complaint_detail.php?id=<?= $c['id'] ?>" class="btn btn-sm btn-outline-fmc">View</a></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
