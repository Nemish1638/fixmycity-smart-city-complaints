<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
requireRole(['officer']);
$user = currentUser();

// Status breakdown
$stmt = $conn->prepare("SELECT status, COUNT(*) AS cnt FROM complaints WHERE assigned_officer_id = ? GROUP BY status");
$stmt->bind_param('i', $user['id']);
$stmt->execute();
$statusRows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();
$statusData = ['pending'=>0,'assigned'=>0,'in_progress'=>0,'resolved'=>0,'rejected'=>0];
foreach ($statusRows as $r) $statusData[$r['status']] = (int)$r['cnt'];

// Resolutions over last 6 months
$stmt = $conn->prepare("SELECT DATE_FORMAT(updated_at,'%b %Y') AS month, COUNT(*) AS cnt FROM complaints
  WHERE assigned_officer_id = ? AND status='resolved' AND updated_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
  GROUP BY DATE_FORMAT(updated_at,'%Y-%m') ORDER BY DATE_FORMAT(updated_at,'%Y-%m')");
$stmt->bind_param('i', $user['id']);
$stmt->execute();
$monthRows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Avg AI match score for own resolutions
$stmt = $conn->prepare("SELECT AVG(ai_match_score) AS avg_score, AVG(ai_verified)*100 AS verified_pct, COUNT(*) AS total FROM resolutions WHERE officer_id = ?");
$stmt->bind_param('i', $user['id']);
$stmt->execute();
$aiStats = $stmt->get_result()->fetch_assoc();
$stmt->close();

$pageTitle = 'My Reports';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="container-fluid px-4 py-4">
  <h3 class="fw-bold mb-4"><i class="bi bi-bar-chart"></i> My Performance Reports</h3>

  <div class="row g-3 mb-4">
    <div class="col-md-4">
      <div class="stat-card teal"><i class="bi bi-check-circle stat-icon"></i><h3><?= (int)($aiStats['total'] ?? 0) ?></h3><small>Resolutions Submitted</small></div>
    </div>
    <div class="col-md-4">
      <div class="stat-card blue"><i class="bi bi-robot stat-icon"></i><h3><?= $aiStats['avg_score'] !== null ? number_format($aiStats['avg_score'],1).'%' : '—' ?></h3><small>Avg AI Match Score</small></div>
    </div>
    <div class="col-md-4">
      <div class="stat-card green"><i class="bi bi-patch-check stat-icon"></i><h3><?= $aiStats['verified_pct'] !== null ? number_format($aiStats['verified_pct'],0).'%' : '—' ?></h3><small>AI-Verified Resolutions</small></div>
    </div>
  </div>

  <div class="row g-4">
    <div class="col-lg-6">
      <div class="card"><div class="card-header">Complaint Status Breakdown</div>
        <div class="card-body"><canvas id="statusChart" height="220"></canvas></div>
      </div>
    </div>
    <div class="col-lg-6">
      <div class="card"><div class="card-header">Resolutions Over Time</div>
        <div class="card-body"><canvas id="trendChart" height="220"></canvas></div>
      </div>
    </div>
  </div>
</div>
<script>
new Chart(document.getElementById('statusChart'), {
  type: 'doughnut',
  data: {
    labels: ['Pending','Assigned','In Progress','Resolved','Rejected'],
    datasets: [{
      data: [<?= $statusData['pending'] ?>, <?= $statusData['assigned'] ?>, <?= $statusData['in_progress'] ?>, <?= $statusData['resolved'] ?>, <?= $statusData['rejected'] ?>],
      backgroundColor: ['#6c757d','#0dcaf0','#ffc107','#198754','#dc3545']
    }]
  }
});
new Chart(document.getElementById('trendChart'), {
  type: 'line',
  data: {
    labels: <?= json_encode(array_column($monthRows,'month')) ?>,
    datasets: [{
      label: 'Resolved Complaints',
      data: <?= json_encode(array_map('intval', array_column($monthRows,'cnt'))) ?>,
      borderColor: '#14555a', backgroundColor: 'rgba(20,85,90,0.15)', fill: true, tension: 0.3
    }]
  },
  options: { scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
});
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
