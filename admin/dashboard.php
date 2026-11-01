<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
requireRole(['admin']);
$user = currentUser();

$stats = $conn->query("SELECT
    COUNT(*) AS total,
    SUM(status='pending') AS pending,
    SUM(status='assigned' OR status='in_progress') AS in_progress,
    SUM(status='resolved') AS resolved,
    SUM(status='rejected') AS rejected,
    SUM(ai_is_suspicious=1) AS flagged
    FROM complaints")->fetch_assoc();

$userStats = $conn->query("SELECT
    SUM(role='citizen') AS citizens, SUM(role='officer') AS officers, SUM(role='admin') AS admins
    FROM users")->fetch_assoc();

// Department-wise load
$deptLoad = $conn->query("SELECT d.name, COUNT(c.id) AS total, SUM(c.status='resolved') AS resolved
    FROM departments d LEFT JOIN complaints c ON c.department_id = d.id GROUP BY d.id ORDER BY total DESC")->fetch_all(MYSQLI_ASSOC);

// Complaints needing assignment
$unassigned = $conn->query("SELECT c.id, c.ticket_no, c.title, c.priority, c.ai_is_suspicious, c.created_at, cat.name AS category_name, d.name AS department_name
    FROM complaints c JOIN categories cat ON cat.id = c.category_id JOIN departments d ON d.id = c.department_id
    WHERE c.status = 'pending' ORDER BY FIELD(c.priority,'critical','high','medium','low'), c.created_at ASC LIMIT 8")->fetch_all(MYSQLI_ASSOC);

// Trend last 6 months
$trend = $conn->query("SELECT DATE_FORMAT(created_at,'%b %Y') AS month, COUNT(*) AS cnt FROM complaints
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH) GROUP BY DATE_FORMAT(created_at,'%Y-%m') ORDER BY DATE_FORMAT(created_at,'%Y-%m')")->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Admin Dashboard';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="container-fluid px-4 py-4">
  <h3 class="fw-bold mb-1">Admin Dashboard</h3>
  <p class="text-muted mb-4">Citywide overview of FixMyCity complaint activity.</p>

  <div class="row g-3 mb-4">
    <div class="col-md-2 col-6"><div class="stat-card teal"><i class="bi bi-list-check stat-icon"></i><h3><?= (int)$stats['total'] ?></h3><small>Total</small></div></div>
    <div class="col-md-2 col-6"><div class="stat-card amber"><i class="bi bi-hourglass-split stat-icon"></i><h3><?= (int)$stats['pending'] ?></h3><small>Pending</small></div></div>
    <div class="col-md-2 col-6"><div class="stat-card blue"><i class="bi bi-arrow-repeat stat-icon"></i><h3><?= (int)$stats['in_progress'] ?></h3><small>In Progress</small></div></div>
    <div class="col-md-2 col-6"><div class="stat-card green"><i class="bi bi-check-circle stat-icon"></i><h3><?= (int)$stats['resolved'] ?></h3><small>Resolved</small></div></div>
    <div class="col-md-2 col-6"><div class="stat-card red"><i class="bi bi-x-circle stat-icon"></i><h3><?= (int)$stats['rejected'] ?></h3><small>Rejected</small></div></div>
    <div class="col-md-2 col-6"><div class="stat-card red"><i class="bi bi-flag stat-icon"></i><h3><?= (int)$stats['flagged'] ?></h3><small>AI Flagged</small></div></div>
  </div>

  <div class="row g-4 mb-4">
    <div class="col-lg-5">
      <div class="card"><div class="card-header">Complaint Status Distribution</div>
        <div class="card-body"><canvas id="statusChart" height="230"></canvas></div>
      </div>
    </div>
    <div class="col-lg-7">
      <div class="card"><div class="card-header">Complaints Trend (6 Months)</div>
        <div class="card-body"><canvas id="trendChart" height="230"></canvas></div>
      </div>
    </div>
  </div>

  <div class="row g-4">
    <div class="col-lg-5">
      <div class="card">
        <div class="card-header">Department Load</div>
        <div class="card-body">
          <?php foreach ($deptLoad as $d): $pct = $d['total'] ? round($d['resolved']/$d['total']*100) : 0; ?>
            <div class="mb-3">
              <div class="d-flex justify-content-between small mb-1"><span><?= e($d['name']) ?></span><span><?= (int)$d['resolved'] ?>/<?= (int)$d['total'] ?> resolved</span></div>
              <div class="progress" style="height:8px;"><div class="progress-bar bg-success" style="width:<?= $pct ?>%"></div></div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
    <div class="col-lg-7">
      <div class="card">
        <div class="card-header d-flex justify-content-between">
          Pending Assignment
          <a href="complaints.php?status=pending" class="small">View All &rarr;</a>
        </div>
        <div class="card-body p-0">
          <?php if (!$unassigned): ?>
            <p class="text-muted text-center py-4 mb-0">Nothing waiting on assignment. 🎉</p>
          <?php else: ?>
          <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
              <thead><tr><th>Ticket</th><th>Title</th><th>Dept.</th><th>Priority</th><th></th></tr></thead>
              <tbody>
              <?php foreach ($unassigned as $c): ?>
                <tr>
                  <td class="fw-semibold small"><?= e($c['ticket_no']) ?></td>
                  <td class="small"><?= e($c['title']) ?> <?php if ($c['ai_is_suspicious']): ?><i class="bi bi-flag-fill text-danger"></i><?php endif; ?></td>
                  <td class="small"><?= e($c['department_name']) ?></td>
                  <td><span class="badge <?= priorityBadgeClass($c['priority']) ?> text-capitalize"><?= e($c['priority']) ?></span></td>
                  <td><a href="complaint_detail.php?id=<?= $c['id'] ?>" class="btn btn-sm btn-outline-fmc">Assign</a></td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</div>
<script>
new Chart(document.getElementById('statusChart'), {
  type: 'doughnut',
  data: {
    labels: ['Pending','In Progress','Resolved','Rejected'],
    datasets: [{ data: [<?= (int)$stats['pending'] ?>, <?= (int)$stats['in_progress'] ?>, <?= (int)$stats['resolved'] ?>, <?= (int)$stats['rejected'] ?>],
      backgroundColor: ['#6c757d','#ffc107','#198754','#dc3545'] }]
  }
});
new Chart(document.getElementById('trendChart'), {
  type: 'bar',
  data: {
    labels: <?= json_encode(array_column($trend,'month')) ?>,
    datasets: [{ label: 'New Complaints', data: <?= json_encode(array_map('intval', array_column($trend,'cnt'))) ?>, backgroundColor: '#1c7c82' }]
  },
  options: { scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
});
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
