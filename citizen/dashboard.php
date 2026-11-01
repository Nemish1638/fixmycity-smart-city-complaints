<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
requireRole(['citizen']);
$user = currentUser();

// Stats
$stmt = $conn->prepare("SELECT
    COUNT(*) AS total,
    SUM(status='pending') AS pending,
    SUM(status='in_progress' OR status='assigned') AS in_progress,
    SUM(status='resolved') AS resolved
    FROM complaints WHERE citizen_id = ?");
$stmt->bind_param('i', $user['id']);
$stmt->execute();
$stats = $stmt->get_result()->fetch_assoc();
$stmt->close();

// Recent complaints
$stmt = $conn->prepare("SELECT c.id, c.ticket_no, c.title, c.status, c.priority, c.created_at, cat.name AS category_name
    FROM complaints c JOIN categories cat ON cat.id = c.category_id
    WHERE c.citizen_id = ? ORDER BY c.created_at DESC LIMIT 5");
$stmt->bind_param('i', $user['id']);
$stmt->execute();
$recent = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$pageTitle = 'Citizen Dashboard';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="container-fluid px-4 py-4">
  <div class="d-flex justify-content-between align-items-center mb-4">
    <div>
      <h3 class="fw-bold mb-0">Welcome, <?= e($user['name']) ?> 👋</h3>
      <p class="text-muted mb-0">Here's an overview of your civic complaints.</p>
    </div>
    <a href="submit_complaint.php" class="btn btn-fmc"><i class="bi bi-plus-circle"></i> Report New Issue</a>
  </div>

  <div class="row g-3 mb-4">
    <div class="col-md-3 col-6">
      <div class="stat-card teal">
        <i class="bi bi-list-check stat-icon"></i>
        <h3><?= (int)$stats['total'] ?></h3>
        <small>Total Complaints</small>
      </div>
    </div>
    <div class="col-md-3 col-6">
      <div class="stat-card amber">
        <i class="bi bi-hourglass-split stat-icon"></i>
        <h3><?= (int)$stats['pending'] ?></h3>
        <small>Pending</small>
      </div>
    </div>
    <div class="col-md-3 col-6">
      <div class="stat-card blue">
        <i class="bi bi-arrow-repeat stat-icon"></i>
        <h3><?= (int)$stats['in_progress'] ?></h3>
        <small>In Progress</small>
      </div>
    </div>
    <div class="col-md-3 col-6">
      <div class="stat-card green">
        <i class="bi bi-check-circle stat-icon"></i>
        <h3><?= (int)$stats['resolved'] ?></h3>
        <small>Resolved</small>
      </div>
    </div>
  </div>

  <div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
      Recent Complaints
      <a href="history.php" class="small">View All &rarr;</a>
    </div>
    <div class="card-body p-0">
      <?php if (!$recent): ?>
        <p class="text-muted text-center py-5 mb-0">You haven't submitted any complaints yet.</p>
      <?php else: ?>
      <div class="table-responsive">
        <table class="table table-hover mb-0 align-middle">
          <thead><tr><th>Ticket No.</th><th>Title</th><th>Category</th><th>Priority</th><th>Status</th><th>Date</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($recent as $c): ?>
            <tr>
              <td class="fw-semibold"><?= e($c['ticket_no']) ?></td>
              <td><?= e($c['title']) ?></td>
              <td><?= e($c['category_name']) ?></td>
              <td><span class="badge <?= priorityBadgeClass($c['priority']) ?> text-capitalize"><?= e($c['priority']) ?></span></td>
              <td><span class="badge <?= statusBadgeClass($c['status']) ?> text-capitalize"><?= str_replace('_',' ',e($c['status'])) ?></span></td>
              <td><?= date('d M Y', strtotime($c['created_at'])) ?></td>
              <td><a href="track_complaint.php?id=<?= $c['id'] ?>" class="btn btn-sm btn-outline-fmc">Track</a></td>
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
