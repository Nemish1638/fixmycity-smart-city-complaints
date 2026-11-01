<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
requireRole(['officer']);
$user = currentUser();

$stmt = $conn->prepare("SELECT
    COUNT(*) AS total,
    SUM(status='assigned') AS assigned,
    SUM(status='in_progress') AS in_progress,
    SUM(status='resolved') AS resolved,
    SUM(ai_is_suspicious=1 AND status NOT IN ('resolved','rejected')) AS flagged
    FROM complaints WHERE assigned_officer_id = ?");
$stmt->bind_param('i', $user['id']);
$stmt->execute();
$stats = $stmt->get_result()->fetch_assoc();
$stmt->close();

// AI-prioritized queue: critical/high severity or suspicious first, then by date
$stmt = $conn->prepare("SELECT c.id, c.ticket_no, c.title, c.status, c.priority, c.ai_confidence, c.ai_is_suspicious, c.created_at, cat.name AS category_name, u.name AS citizen_name
    FROM complaints c JOIN categories cat ON cat.id = c.category_id JOIN users u ON u.id = c.citizen_id
    WHERE c.assigned_officer_id = ? AND c.status IN ('assigned','in_progress')
    ORDER BY FIELD(c.priority,'critical','high','medium','low'), c.ai_is_suspicious DESC, c.created_at ASC
    LIMIT 10");
$stmt->bind_param('i', $user['id']);
$stmt->execute();
$queue = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$pageTitle = 'Officer Dashboard';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="container-fluid px-4 py-4">
  <h3 class="fw-bold mb-1">Welcome, <?= e($user['name']) ?></h3>
  <p class="text-muted mb-4">Your assigned complaints, prioritized by AI severity analysis.</p>

  <div class="row g-3 mb-4">
    <div class="col-md-3 col-6">
      <div class="stat-card teal"><i class="bi bi-list-check stat-icon"></i><h3><?= (int)$stats['total'] ?></h3><small>Total Assigned</small></div>
    </div>
    <div class="col-md-3 col-6">
      <div class="stat-card blue"><i class="bi bi-inbox stat-icon"></i><h3><?= (int)$stats['assigned'] ?></h3><small>New / Assigned</small></div>
    </div>
    <div class="col-md-3 col-6">
      <div class="stat-card amber"><i class="bi bi-arrow-repeat stat-icon"></i><h3><?= (int)$stats['in_progress'] ?></h3><small>In Progress</small></div>
    </div>
    <div class="col-md-3 col-6">
      <div class="stat-card red"><i class="bi bi-flag stat-icon"></i><h3><?= (int)$stats['flagged'] ?></h3><small>AI Flagged</small></div>
    </div>
  </div>

  <div class="card">
    <div class="card-header d-flex justify-content-between">
      AI-Prioritized Work Queue
      <a href="complaints.php" class="small">View All Assigned &rarr;</a>
    </div>
    <div class="card-body p-0">
      <?php if (!$queue): ?>
        <p class="text-muted text-center py-5 mb-0">No active complaints in your queue. 🎉</p>
      <?php else: ?>
      <div class="table-responsive">
        <table class="table table-hover mb-0 align-middle">
          <thead><tr><th>Ticket</th><th>Title</th><th>Citizen</th><th>Category</th><th>Priority</th><th>AI Confidence</th><th>Status</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($queue as $c): ?>
            <tr>
              <td class="fw-semibold"><?= e($c['ticket_no']) ?></td>
              <td><?= e($c['title']) ?> <?php if ($c['ai_is_suspicious']): ?><i class="bi bi-flag-fill text-danger" title="AI flagged as suspicious"></i><?php endif; ?></td>
              <td><?= e($c['citizen_name']) ?></td>
              <td><?= e($c['category_name']) ?></td>
              <td><span class="badge <?= priorityBadgeClass($c['priority']) ?> text-capitalize"><?= e($c['priority']) ?></span></td>
              <td><?= $c['ai_confidence'] !== null ? number_format($c['ai_confidence'],0).'%' : '—' ?></td>
              <td><span class="badge <?= statusBadgeClass($c['status']) ?> text-capitalize"><?= str_replace('_',' ',e($c['status'])) ?></span></td>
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
