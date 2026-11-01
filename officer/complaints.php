<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
requireRole(['officer']);
$user = currentUser();

$statusFilter = $_GET['status'] ?? '';
$sql = "SELECT c.id, c.ticket_no, c.title, c.status, c.priority, c.ai_is_suspicious, c.created_at, cat.name AS category_name, u.name AS citizen_name
        FROM complaints c JOIN categories cat ON cat.id = c.category_id JOIN users u ON u.id = c.citizen_id
        WHERE c.assigned_officer_id = ?";
$types = 'i'; $params = [$user['id']];
if ($statusFilter && in_array($statusFilter, ['assigned','in_progress','resolved','rejected'], true)) {
    $sql .= " AND c.status = ?"; $types .= 's'; $params[] = $statusFilter;
}
$sql .= " ORDER BY FIELD(c.priority,'critical','high','medium','low'), c.created_at DESC";
$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$complaints = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$pageTitle = 'Assigned Complaints';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="container-fluid px-4 py-4">
  <h3 class="fw-bold mb-4"><i class="bi bi-list-task"></i> Assigned Complaints</h3>

  <div class="mb-3 d-flex gap-2 flex-wrap">
    <a href="complaints.php" class="btn btn-sm <?= !$statusFilter?'btn-fmc':'btn-outline-fmc' ?>">All</a>
    <?php foreach (['assigned'=>'Assigned','in_progress'=>'In Progress','resolved'=>'Resolved','rejected'=>'Rejected'] as $val=>$label): ?>
      <a href="complaints.php?status=<?= $val ?>" class="btn btn-sm <?= $statusFilter===$val?'btn-fmc':'btn-outline-fmc' ?>"><?= $label ?></a>
    <?php endforeach; ?>
  </div>

  <div class="card">
    <div class="card-body p-0">
      <?php if (!$complaints): ?>
        <p class="text-muted text-center py-5 mb-0">No complaints found.</p>
      <?php else: ?>
      <div class="table-responsive">
        <table class="table table-hover mb-0 align-middle">
          <thead><tr><th>Ticket</th><th>Title</th><th>Citizen</th><th>Category</th><th>Priority</th><th>Status</th><th>Date</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($complaints as $c): ?>
            <tr>
              <td class="fw-semibold"><?= e($c['ticket_no']) ?></td>
              <td><?= e($c['title']) ?> <?php if ($c['ai_is_suspicious']): ?><i class="bi bi-flag-fill text-danger"></i><?php endif; ?></td>
              <td><?= e($c['citizen_name']) ?></td>
              <td><?= e($c['category_name']) ?></td>
              <td><span class="badge <?= priorityBadgeClass($c['priority']) ?> text-capitalize"><?= e($c['priority']) ?></span></td>
              <td><span class="badge <?= statusBadgeClass($c['status']) ?> text-capitalize"><?= str_replace('_',' ',e($c['status'])) ?></span></td>
              <td><?= date('d M Y', strtotime($c['created_at'])) ?></td>
              <td><a href="complaint_detail.php?id=<?= $c['id'] ?>" class="btn btn-sm btn-outline-fmc">Manage</a></td>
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
