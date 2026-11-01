<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
requireRole(['citizen']);
$user = currentUser();

$statusFilter = $_GET['status'] ?? '';
$sql = "SELECT c.id, c.ticket_no, c.title, c.status, c.priority, c.created_at, cat.name AS category_name
        FROM complaints c JOIN categories cat ON cat.id = c.category_id
        WHERE c.citizen_id = ?";
$types = 'i';
$params = [$user['id']];
if ($statusFilter && in_array($statusFilter, ['pending','assigned','in_progress','resolved','rejected'], true)) {
    $sql .= " AND c.status = ?";
    $types .= 's';
    $params[] = $statusFilter;
}
$sql .= " ORDER BY c.created_at DESC";
$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$complaints = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$pageTitle = 'My Complaints';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="container-fluid px-4 py-4">
  <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <h3 class="fw-bold mb-0"><i class="bi bi-clock-history"></i> My Complaint History</h3>
    <a href="submit_complaint.php" class="btn btn-fmc"><i class="bi bi-plus-circle"></i> New Complaint</a>
  </div>

  <div class="mb-3 d-flex gap-2 flex-wrap">
    <a href="history.php" class="btn btn-sm <?= !$statusFilter?'btn-fmc':'btn-outline-fmc' ?>">All</a>
    <?php foreach (['pending'=>'Pending','assigned'=>'Assigned','in_progress'=>'In Progress','resolved'=>'Resolved','rejected'=>'Rejected'] as $val=>$label): ?>
      <a href="history.php?status=<?= $val ?>" class="btn btn-sm <?= $statusFilter===$val?'btn-fmc':'btn-outline-fmc' ?>"><?= $label ?></a>
    <?php endforeach; ?>
  </div>

  <div class="card">
    <div class="card-body p-0">
      <?php if (!$complaints): ?>
        <p class="text-muted text-center py-5 mb-0">No complaints found.</p>
      <?php else: ?>
      <div class="table-responsive">
        <table class="table table-hover mb-0 align-middle">
          <thead><tr><th>Ticket No.</th><th>Title</th><th>Category</th><th>Priority</th><th>Status</th><th>Submitted</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($complaints as $c): ?>
            <tr>
              <td class="fw-semibold"><?= e($c['ticket_no']) ?></td>
              <td><?= e($c['title']) ?></td>
              <td><?= e($c['category_name']) ?></td>
              <td><span class="badge <?= priorityBadgeClass($c['priority']) ?> text-capitalize"><?= e($c['priority']) ?></span></td>
              <td><span class="badge <?= statusBadgeClass($c['status']) ?> text-capitalize"><?= str_replace('_',' ',e($c['status'])) ?></span></td>
              <td><?= date('d M Y', strtotime($c['created_at'])) ?></td>
              <td><a href="track_complaint.php?id=<?= $c['id'] ?>" class="btn btn-sm btn-outline-fmc">View</a></td>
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
