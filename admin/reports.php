<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
requireRole(['admin']);

// Category-wise complaint counts
$catData = $conn->query("SELECT cat.name, COUNT(*) AS cnt FROM complaints c JOIN categories cat ON cat.id=c.category_id GROUP BY cat.id ORDER BY cnt DESC LIMIT 10")->fetch_all(MYSQLI_ASSOC);

// Officer performance (resolved count + avg AI match score)
$officerPerf = $conn->query("SELECT u.name, COUNT(c.id) AS assigned, SUM(c.status='resolved') AS resolved,
    (SELECT AVG(r.ai_match_score) FROM resolutions r WHERE r.officer_id = u.id) AS avg_ai_score
    FROM users u LEFT JOIN complaints c ON c.assigned_officer_id = u.id
    WHERE u.role='officer' GROUP BY u.id ORDER BY resolved DESC")->fetch_all(MYSQLI_ASSOC);

// Monthly trend (12 months)
$trend = $conn->query("SELECT DATE_FORMAT(created_at,'%b %Y') AS month, COUNT(*) AS cnt, SUM(status='resolved') AS resolved
    FROM complaints WHERE created_at >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
    GROUP BY DATE_FORMAT(created_at,'%Y-%m') ORDER BY DATE_FORMAT(created_at,'%Y-%m')")->fetch_all(MYSQLI_ASSOC);

// AI effectiveness stats
$aiStats = $conn->query("SELECT
    COUNT(*) AS total_analyzed,
    SUM(ai_is_suspicious=1) AS flagged,
    AVG(ai_confidence) AS avg_confidence,
    SUM(ai_severity='critical') AS critical_count,
    SUM(ai_severity='high') AS high_count
    FROM complaints WHERE ai_confidence IS NOT NULL")->fetch_assoc();

$resolutionAi = $conn->query("SELECT AVG(ai_match_score) AS avg_match, SUM(ai_verified=1) AS verified_count, COUNT(*) AS total FROM resolutions")->fetch_assoc();

// Avg resolution time (hours) per department
$avgTime = $conn->query("SELECT d.name, AVG(TIMESTAMPDIFF(HOUR, c.created_at, c.updated_at)) AS avg_hours
    FROM complaints c JOIN departments d ON d.id=c.department_id WHERE c.status='resolved' GROUP BY d.id")->fetch_all(MYSQLI_ASSOC);

$heatmapPoints = $conn->query("SELECT c.id, c.ticket_no, c.title, c.latitude, c.longitude, c.priority, c.ai_severity, c.ai_confidence, c.status, cat.name AS category_name FROM complaints c JOIN categories cat ON cat.id = c.category_id WHERE c.latitude IS NOT NULL AND c.longitude IS NOT NULL AND cat.name IN ('Pothole', 'Broken Footpath')")->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Reports & Analytics';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="container-fluid px-4 py-4">
  <h3 class="fw-bold mb-4"><i class="bi bi-graph-up"></i> Reports &amp; Analytics</h3>

  <div class="row g-3 mb-4">
    <div class="col-md-3 col-6"><div class="stat-card teal"><i class="bi bi-robot stat-icon"></i><h3><?= (int)($aiStats['total_analyzed'] ?? 0) ?></h3><small>AI-Analyzed Complaints</small></div></div>
    <div class="col-md-3 col-6"><div class="stat-card red"><i class="bi bi-flag stat-icon"></i><h3><?= (int)($aiStats['flagged'] ?? 0) ?></h3><small>AI-Flagged Suspicious</small></div></div>
    <div class="col-md-3 col-6"><div class="stat-card amber"><i class="bi bi-percent stat-icon"></i><h3><?= $aiStats['avg_confidence'] !== null ? number_format($aiStats['avg_confidence'],0).'%' : '—' ?></h3><small>Avg AI Confidence</small></div></div>
    <div class="col-md-3 col-6"><div class="stat-card green"><i class="bi bi-patch-check stat-icon"></i><h3><?= $resolutionAi['total'] ? round($resolutionAi['verified_count']/$resolutionAi['total']*100) : 0 ?>%</h3><small>AI-Verified Resolutions</small></div></div>
  </div>

  <div class="row g-4 mb-4">
    <div class="col-lg-7">
      <div class="card"><div class="card-header">Complaints vs Resolutions (12 Months)</div>
        <div class="card-body"><canvas id="trendChart" height="250"></canvas></div>
      </div>
    </div>
    <div class="col-lg-5">
      <div class="card"><div class="card-header">Top Complaint Categories</div>
        <div class="card-body"><canvas id="catChart" height="250"></canvas></div>
      </div>
    </div>
  </div>

  <div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center"><span><i class="bi bi-thermometer-half"></i> Road & Footpath Damage Heatmap</span><small class="text-muted">Intensity combines location density and AI severity</small></div>
    <div class="card-body"><div id="damageHeatmap" class="map-box" style="height:420px"></div></div>
  </div>

  <div class="row g-4">
    <div class="col-lg-6">
      <div class="card">
        <div class="card-header">Officer Performance</div>
        <div class="card-body p-0">
          <table class="table mb-0 align-middle">
            <thead><tr><th>Officer</th><th>Assigned</th><th>Resolved</th><th>Avg AI Match</th></tr></thead>
            <tbody>
            <?php foreach ($officerPerf as $o): ?>
              <tr>
                <td><?= e($o['name']) ?></td>
                <td><?= (int)$o['assigned'] ?></td>
                <td><?= (int)$o['resolved'] ?></td>
                <td><?= $o['avg_ai_score'] !== null ? number_format($o['avg_ai_score'],1).'%' : '—' ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
    <div class="col-lg-6">
      <div class="card">
        <div class="card-header">Avg Resolution Time by Department (hours)</div>
        <div class="card-body"><canvas id="timeChart" height="220"></canvas></div>
      </div>
    </div>
  </div>
</div>
<script>
window.addEventListener('load', function () {
  const points = <?= json_encode($heatmapPoints, JSON_UNESCAPED_SLASHES) ?>;
  const heatEl = document.getElementById('damageHeatmap');
  if (heatEl && typeof L !== 'undefined') {
    const valid = points.filter(p => Number.isFinite(Number(p.latitude)) && Number.isFinite(Number(p.longitude)));
    const center = valid.length ? [Number(valid[0].latitude), Number(valid[0].longitude)] : [21.1702, 72.8311];
    const map = L.map('damageHeatmap').setView(center, valid.length ? 12 : 13);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution: '&copy; OpenStreetMap contributors', maxZoom: 19 }).addTo(map);
    const heatPoints = valid.map(p => {
      const severity = String(p.ai_severity || p.priority || 'medium');
      const weight = severity === 'critical' ? 1.0 : severity === 'high' ? 0.8 : severity === 'medium' ? 0.55 : 0.3;
      return [Number(p.latitude), Number(p.longitude), weight];
    });
    if (typeof L.heatLayer === 'function' && heatPoints.length) L.heatLayer(heatPoints, { radius: 32, blur: 24, maxZoom: 16, minOpacity: 0.45, gradient: { 0.25: '#2fa860', 0.5: '#e8a33d', 0.75: '#c9791f', 1.0: '#c93a3a' } }).addTo(map);
    valid.forEach(p => {
      const severity = String(p.ai_severity || p.priority || 'medium');
      const color = severity === 'critical' ? '#8f1f1f' : severity === 'high' ? '#c93a3a' : severity === 'medium' ? '#e8a33d' : '#2fa860';
      L.circleMarker([Number(p.latitude), Number(p.longitude)], { radius: 6, color, fillColor: color, fillOpacity: 0.8 }).addTo(map).bindPopup(`<strong>${p.ticket_no}</strong><br>${p.title}<br>Category: ${p.category_name}<br>Severity: ${severity}<br>Confidence: ${p.ai_confidence ?? '—'}%`);
    });
    setTimeout(() => map.invalidateSize(), 150);
  } else if (heatEl) heatEl.innerHTML = '<div class="alert alert-warning m-3">Map library unavailable. Refresh to load hotspot analytics.</div>';

  new Chart(document.getElementById('trendChart'), {
    type: 'bar', data: { labels: <?= json_encode(array_column($trend,'month')) ?>, datasets: [
      { label: 'New Complaints', data: <?= json_encode(array_map('intval', array_column($trend,'cnt'))) ?>, backgroundColor: '#1c7c82' },
      { label: 'Resolved', data: <?= json_encode(array_map('intval', array_column($trend,'resolved'))) ?>, backgroundColor: '#e8a33d' }
    ]}, options: { scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
  });
  new Chart(document.getElementById('catChart'), { type: 'pie', data: { labels: <?= json_encode(array_column($catData,'name')) ?>, datasets: [{ data: <?= json_encode(array_map('intval', array_column($catData,'cnt'))) ?>, backgroundColor: ['#0d3b3e','#14555a','#1c7c82','#e8a33d','#c9791f','#2fa860','#3a6fd6','#c93a3a','#8f1f1f','#6c757d'] }] } });
  new Chart(document.getElementById('timeChart'), { type: 'bar', data: { labels: <?= json_encode(array_column($avgTime,'name')) ?>, datasets: [{ label: 'Avg Hours to Resolve', data: <?= json_encode(array_map(fn($v)=>round((float)$v,1), array_column($avgTime,'avg_hours'))) ?>, backgroundColor: '#14555a' }] }, options: { indexAxis: 'y', scales: { x: { beginAtZero: true } } } });
});
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
