<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
requireRole(['citizen']);
$user = currentUser();

$id = (int)($_GET['id'] ?? 0);
$stmt = $conn->prepare("SELECT c.*, cat.name AS category_name, d.name AS department_name, o.name AS officer_name
    FROM complaints c
    JOIN categories cat ON cat.id = c.category_id
    JOIN departments d ON d.id = c.department_id
    LEFT JOIN users o ON o.id = c.assigned_officer_id
    WHERE c.id = ? AND c.citizen_id = ?");
$stmt->bind_param('ii', $id, $user['id']);
$stmt->execute();
$complaint = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$complaint) {
    http_response_code(404);
    die('<h3 style="font-family:sans-serif;padding:40px;">Complaint not found.</h3>');
}

$aiDetails = json_decode($complaint['ai_raw_response'] ?? '', true) ?: [];
$damageMetrics = $aiDetails['damage_metrics'] ?? [];
$heatmapPath = $aiDetails['heatmap_path'] ?? null;

// Status log timeline
$logStmt = $conn->prepare("SELECT l.*, u.name AS updated_by_name FROM complaint_status_log l LEFT JOIN users u ON u.id = l.updated_by WHERE complaint_id = ? ORDER BY created_at ASC");
$logStmt->bind_param('i', $id);
$logStmt->execute();
$logs = $logStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$logStmt->close();

// Resolution (if any)
$resStmt = $conn->prepare("SELECT r.*, u.name AS officer_name FROM resolutions r JOIN users u ON u.id = r.officer_id WHERE complaint_id = ? ORDER BY created_at DESC LIMIT 1");
$resStmt->bind_param('i', $id);
$resStmt->execute();
$resolution = $resStmt->get_result()->fetch_assoc();
$resStmt->close();

// Existing feedback
$fbStmt = $conn->prepare("SELECT * FROM feedback WHERE complaint_id = ?");
$fbStmt->bind_param('i', $id);
$fbStmt->execute();
$feedback = $fbStmt->get_result()->fetch_assoc();
$fbStmt->close();

$fbError = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_feedback'])) {
    verifyCsrf();
    $rating = (int)($_POST['rating'] ?? 0);
    $comments = trim($_POST['comments'] ?? '');
    if ($complaint['status'] !== 'resolved') {
        $fbError = 'Feedback can only be submitted once the complaint is resolved.';
    } elseif ($rating < 1 || $rating > 5) {
        $fbError = 'Please select a rating.';
    } elseif ($feedback) {
        $fbError = 'You have already submitted feedback for this complaint.';
    } else {
        $ins = $conn->prepare("INSERT INTO feedback (complaint_id, citizen_id, rating, comments) VALUES (?, ?, ?, ?)");
        $ins->bind_param('iiis', $id, $user['id'], $rating, $comments);
        $ins->execute();
        $ins->close();
        setFlash('success', 'Thank you for your feedback!');
        header('Location: track_complaint.php?id=' . $id);
        exit;
    }
}

$statusOrder = ['pending', 'assigned', 'in_progress', 'resolved'];
$pageTitle = 'Track Complaint - ' . $complaint['ticket_no'];
require_once __DIR__ . '/../includes/header.php';
?>
<div class="container-fluid px-4 py-4">
  <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <h3 class="fw-bold mb-0"><?= e($complaint['ticket_no']) ?> — <?= e($complaint['title']) ?></h3>
    <span class="badge <?= statusBadgeClass($complaint['status']) ?> fs-6 text-capitalize"><?= str_replace('_',' ',e($complaint['status'])) ?></span>
  </div>

  <?php if ($fbError): ?><div class="alert alert-danger"><?= e($fbError) ?></div><?php endif; ?>

  <div class="row g-4">
    <div class="col-lg-7">
      <div class="card mb-4">
        <div class="card-header">Complaint Details</div>
        <div class="card-body">
          <div class="row mb-3">
            <div class="col-sm-6"><strong>Category:</strong> <?= e($complaint['category_name']) ?></div>
            <div class="col-sm-6"><strong>Department:</strong> <?= e($complaint['department_name']) ?></div>
            <div class="col-sm-6 mt-2"><strong>Priority:</strong> <span class="badge <?= priorityBadgeClass($complaint['priority']) ?> text-capitalize"><?= e($complaint['priority']) ?></span></div>
            <div class="col-sm-6 mt-2"><strong>Officer:</strong> <?= $complaint['officer_name'] ? e($complaint['officer_name']) : '<span class="text-muted">Not yet assigned</span>' ?></div>
          </div>
          <p><?= nl2br(e($complaint['description'])) ?></p>
          <?php if ($complaint['image_path']): ?>
            <img src="<?= UPLOAD_COMPLAINT_URL . e($complaint['image_path']) ?>" class="img-fluid rounded" style="max-height:320px;">
          <?php endif; ?>

          <?php if ($complaint['ai_confidence'] !== null): ?>
          <div class="mt-3 p-3 rounded" style="background:#f7f9f9;">
            <strong><i class="bi bi-robot"></i> AI Verification</strong>
            <div class="mt-2 d-flex flex-wrap gap-2">
              <span class="ai-badge <?= $complaint['ai_confidence'] >= 70 ? 'high' : ($complaint['ai_confidence'] >= 40 ? 'medium' : 'low') ?>">
                Confidence: <?= number_format($complaint['ai_confidence'],1) ?>%
              </span>
              <span class="ai-badge medium">Detected: <?= e($complaint['ai_label'] ?? 'N/A') ?></span>
              <span class="ai-badge <?= $complaint['ai_severity'] === 'critical' || $complaint['ai_severity'] === 'high' ? 'low' : 'medium' ?>">Severity: <?= e(ucfirst($complaint['ai_severity'] ?? 'N/A')) ?></span>
              <?php if ($complaint['ai_is_suspicious']): ?><span class="ai-badge low"><i class="bi bi-flag"></i> Flagged for review</span><?php endif; ?>
            </div>
            <?php if (!empty($damageMetrics['available'])): ?>
            <div class="row g-2 mt-2">
              <div class="col-4"><div class="small text-muted">Visible area</div><strong><?= number_format((float)($damageMetrics['area_percent'] ?? 0), 2) ?>%</strong></div>
              <div class="col-4"><div class="small text-muted">Width / height</div><strong><?= number_format((float)($damageMetrics['width_percent'] ?? 0), 1) ?>% / <?= number_format((float)($damageMetrics['height_percent'] ?? 0), 1) ?>%</strong></div>
              <div class="col-4"><div class="small text-muted">Damage score</div><strong><?= number_format((float)($damageMetrics['severity_score'] ?? 0), 0) ?>/100</strong></div>
            </div>
            <small class="text-muted d-block mt-2"><i class="bi bi-info-circle"></i> <?= e($damageMetrics['note'] ?? 'Image-relative estimate') ?></small>
            <?php if ($heatmapPath): ?><img src="<?= UPLOAD_COMPLAINT_URL . e($heatmapPath) ?>" class="img-fluid rounded mt-3" alt="AI damage heatmap overlay"><?php endif; ?>
            <?php endif; ?>
          </div>
          <?php endif; ?>
        </div>
      </div>

      <?php if ($resolution): ?>
      <div class="card mb-4">
        <div class="card-header">Resolution Proof</div>
        <div class="card-body">
          <p class="mb-2"><strong>Officer's remarks:</strong> <?= nl2br(e($resolution['remarks'])) ?></p>
          <img src="<?= UPLOAD_RESOLUTION_URL . e($resolution['resolution_image']) ?>" class="img-fluid rounded mb-2" style="max-height:280px;">
          <?php if ($resolution['ai_match_score'] !== null): ?>
            <div class="d-flex flex-wrap gap-2 mt-2">
              <span class="ai-badge <?= $resolution['ai_verified'] ? 'high' : 'low' ?>">
                <i class="bi bi-robot"></i> AI Match Score: <?= number_format($resolution['ai_match_score'],1) ?>%
                — <?= $resolution['ai_verified'] ? 'Verified resolved' : 'Needs review' ?>
              </span>
            </div>
          <?php endif; ?>
        </div>
      </div>
      <?php endif; ?>

      <?php if ($complaint['status'] === 'resolved'): ?>
      <div class="card">
        <div class="card-header">Your Feedback</div>
        <div class="card-body">
          <?php if ($feedback): ?>
            <p class="mb-1">You rated this resolution:
              <?php for ($i=1;$i<=5;$i++): ?><i class="bi bi-star<?= $i <= $feedback['rating'] ? '-fill text-warning' : '' ?>"></i><?php endfor; ?>
            </p>
            <p class="text-muted mb-0"><?= e($feedback['comments']) ?></p>
          <?php else: ?>
            <form method="POST">
              <?= csrfField() ?>
              <div class="mb-2">
                <label class="form-label">Rate the resolution</label><br>
                <div class="btn-group" role="group">
                  <?php for ($i=1;$i<=5;$i++): ?>
                    <input type="radio" class="btn-check" name="rating" id="r<?= $i ?>" value="<?= $i ?>" required>
                    <label class="btn btn-outline-warning" for="r<?= $i ?>"><?= $i ?> <i class="bi bi-star-fill"></i></label>
                  <?php endfor; ?>
                </div>
              </div>
              <div class="mb-3">
                <textarea name="comments" class="form-control" rows="2" placeholder="Any comments? (optional)"></textarea>
              </div>
              <button type="submit" name="submit_feedback" class="btn btn-fmc">Submit Feedback</button>
            </form>
          <?php endif; ?>
        </div>
      </div>
      <?php endif; ?>
    </div>

    <div class="col-lg-5">
      <div class="card mb-4">
        <div class="card-header">Location</div>
        <div class="card-body">
          <div id="trackMap"></div>
          <p class="text-muted small mt-2 mb-0"><?= e($complaint['address']) ?></p>
        </div>
      </div>

      <div class="card">
        <div class="card-header">Status Timeline</div>
        <div class="card-body">
          <ul class="timeline">
            <?php foreach ($logs as $log): ?>
              <li class="<?= $log['status']==='resolved'?'done':($log['status']==='rejected'?'rejected':'') ?>">
                <div class="fw-semibold text-capitalize"><?= str_replace('_',' ',e($log['status'])) ?></div>
                <?php if ($log['remarks']): ?><div class="small text-muted"><?= e($log['remarks']) ?></div><?php endif; ?>
                <div class="small text-muted"><?= date('d M Y, h:i A', strtotime($log['created_at'])) ?><?= $log['updated_by_name'] ? ' — '.e($log['updated_by_name']) : '' ?></div>
              </li>
            <?php endforeach; ?>
          </ul>
        </div>
      </div>
    </div>
  </div>
</div>
<script>
  window.addEventListener('load', function () {
    if (typeof showSingleLocation === 'function') showSingleLocation('trackMap', <?= (float)$complaint['latitude'] ?>, <?= (float)$complaint['longitude'] ?>, <?= json_encode($complaint['title']) ?>);
  });
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
