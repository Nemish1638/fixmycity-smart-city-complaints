<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
requireRole(['admin']);
$admin = currentUser();

$id = (int)($_GET['id'] ?? 0);
$stmt = $conn->prepare("SELECT c.*, cat.name AS category_name, d.name AS department_name, cz.name AS citizen_name, cz.email AS citizen_email, o.name AS officer_name
    FROM complaints c
    JOIN categories cat ON cat.id = c.category_id
    JOIN departments d ON d.id = c.department_id
    JOIN users cz ON cz.id = c.citizen_id
    LEFT JOIN users o ON o.id = c.assigned_officer_id
    WHERE c.id = ?");
$stmt->bind_param('i', $id);
$stmt->execute();
$complaint = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$complaint) { http_response_code(404); die('<h3 style="font-family:sans-serif;padding:40px;">Complaint not found.</h3>'); }

$aiDetails = json_decode($complaint['ai_raw_response'] ?? '', true) ?: [];
$damageMetrics = $aiDetails['damage_metrics'] ?? [];
$heatmapPath = $aiDetails['heatmap_path'] ?? null;

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    if (isset($_POST['assign_officer'])) {
        $officerId = (int)($_POST['officer_id'] ?? 0);
        $priority = $_POST['priority'] ?? $complaint['priority'];

        $ostmt = $conn->prepare("SELECT id, name FROM users WHERE id = ? AND role='officer' AND department_id = ?");
        $ostmt->bind_param('ii', $officerId, $complaint['department_id']);
        $ostmt->execute();
        $officer = $ostmt->get_result()->fetch_assoc();
        $ostmt->close();

        if (!$officer) {
            $errors[] = 'Please select a valid officer from this department.';
        } else {
            $newStatus = $complaint['status'] === 'pending' ? 'assigned' : $complaint['status'];
            $upd = $conn->prepare("UPDATE complaints SET assigned_officer_id = ?, status = ?, priority = ? WHERE id = ?");
            $upd->bind_param('issi', $officerId, $newStatus, $priority, $id);
            $upd->execute();
            $upd->close();

            logStatusChange($conn, $id, $newStatus, "Assigned to officer {$officer['name']} by admin.", $admin['id']);
            notifyUser($conn, $officerId, $id, "You have been assigned a new complaint: {$complaint['ticket_no']} - {$complaint['title']}", true, "FixMyCity - New Complaint Assigned");
            notifyUser($conn, $complaint['citizen_id'], $id, "Your complaint {$complaint['ticket_no']} has been assigned to {$officer['name']}.", true, "FixMyCity - Complaint Assigned");

            setFlash('success', "Complaint assigned to {$officer['name']}.");
            header('Location: complaint_detail.php?id=' . $id);
            exit;
        }
    } elseif (isset($_POST['reject_complaint'])) {
        $reason = trim($_POST['reject_reason'] ?? 'Rejected by admin.');
        $upd = $conn->prepare("UPDATE complaints SET status = 'rejected' WHERE id = ?");
        $upd->bind_param('i', $id);
        $upd->execute();
        $upd->close();
        logStatusChange($conn, $id, 'rejected', $reason, $admin['id']);
        notifyUser($conn, $complaint['citizen_id'], $id, "Your complaint {$complaint['ticket_no']} was rejected. Reason: {$reason}", true, "FixMyCity - Complaint Rejected");
        setFlash('info', 'Complaint rejected.');
        header('Location: complaint_detail.php?id=' . $id);
        exit;
    }
}

$officers = null;
$ostmt = $conn->prepare("SELECT id, name FROM users WHERE role='officer' AND department_id = ? AND status='active' ORDER BY name");
$ostmt->bind_param('i', $complaint['department_id']);
$ostmt->execute();
$officers = $ostmt->get_result()->fetch_all(MYSQLI_ASSOC);
$ostmt->close();

$logStmt = $conn->prepare("SELECT l.*, u.name AS updated_by_name FROM complaint_status_log l LEFT JOIN users u ON u.id = l.updated_by WHERE complaint_id = ? ORDER BY created_at ASC");
$logStmt->bind_param('i', $id);
$logStmt->execute();
$logs = $logStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$logStmt->close();

$resStmt = $conn->prepare("SELECT r.*, u.name AS officer_name FROM resolutions r JOIN users u ON u.id = r.officer_id WHERE complaint_id = ? ORDER BY created_at DESC");
$resStmt->bind_param('i', $id);
$resStmt->execute();
$resolutions = $resStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$resStmt->close();

$pageTitle = 'Complaint - ' . $complaint['ticket_no'];
require_once __DIR__ . '/../includes/header.php';
?>
<div class="container-fluid px-4 py-4">
  <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <h3 class="fw-bold mb-0"><?= e($complaint['ticket_no']) ?> — <?= e($complaint['title']) ?></h3>
    <span class="badge <?= statusBadgeClass($complaint['status']) ?> fs-6 text-capitalize"><?= str_replace('_',' ',e($complaint['status'])) ?></span>
  </div>

  <?php foreach ($errors as $err): ?><div class="alert alert-danger"><?= e($err) ?></div><?php endforeach; ?>

  <div class="row g-4">
    <div class="col-lg-7">
      <div class="card mb-4">
        <div class="card-header">Complaint Details</div>
        <div class="card-body">
          <div class="row mb-3">
            <div class="col-sm-6"><strong>Citizen:</strong> <?= e($complaint['citizen_name']) ?> (<?= e($complaint['citizen_email']) ?>)</div>
            <div class="col-sm-6"><strong>Category:</strong> <?= e($complaint['category_name']) ?></div>
            <div class="col-sm-6 mt-2"><strong>Department:</strong> <?= e($complaint['department_name']) ?></div>
            <div class="col-sm-6 mt-2"><strong>Officer:</strong> <?= $complaint['officer_name'] ? e($complaint['officer_name']) : '<span class="text-muted">Unassigned</span>' ?></div>
          </div>
          <p><?= nl2br(e($complaint['description'])) ?></p>
          <img src="<?= UPLOAD_COMPLAINT_URL . e($complaint['image_path']) ?>" class="img-fluid rounded mb-2" style="max-height:320px;">

          <?php if ($complaint['ai_confidence'] !== null): ?>
          <div class="mt-2 p-3 rounded" style="background:#f7f9f9;">
            <strong><i class="bi bi-robot"></i> AI Verification</strong>
            <div class="mt-2 d-flex flex-wrap gap-2">
              <span class="ai-badge <?= $complaint['ai_confidence'] >= 70 ? 'high' : ($complaint['ai_confidence'] >= 40 ? 'medium' : 'low') ?>">Confidence: <?= number_format($complaint['ai_confidence'],1) ?>%</span>
              <span class="ai-badge medium">Detected: <?= e($complaint['ai_label'] ?? 'N/A') ?></span>
              <span class="ai-badge medium">Severity: <?= e(ucfirst($complaint['ai_severity'] ?? 'N/A')) ?></span>
              <?php if ($complaint['ai_is_suspicious']): ?><span class="ai-badge low"><i class="bi bi-flag"></i> Flagged suspicious</span><?php endif; ?>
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

      <div class="card mb-4"><div class="card-body p-0"><div id="adminMap"></div></div></div>

      <?php foreach ($resolutions as $res): ?>
      <div class="card mb-3">
        <div class="card-header">Resolution by <?= e($res['officer_name']) ?></div>
        <div class="card-body">
          <img src="<?= UPLOAD_RESOLUTION_URL . e($res['resolution_image']) ?>" class="img-fluid rounded mb-2" style="max-height:220px;">
          <p class="small mb-2"><?= nl2br(e($res['remarks'])) ?></p>
          <?php if ($res['ai_match_score'] !== null): ?>
            <span class="ai-badge <?= $res['ai_verified'] ? 'high' : 'low' ?>"><i class="bi bi-robot"></i> AI Match: <?= number_format($res['ai_match_score'],1) ?>% — <?= $res['ai_verified'] ? 'Verified' : 'Needs review' ?></span>
          <?php endif; ?>
        </div>
      </div>
      <?php endforeach; ?>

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

    <div class="col-lg-5">
      <?php if (!in_array($complaint['status'], ['resolved','rejected'], true)): ?>
      <div class="card mb-4">
        <div class="card-header">Assign / Reassign Officer</div>
        <div class="card-body">
          <form method="POST">
            <?= csrfField() ?>
            <div class="mb-3">
              <label class="form-label">Officer (<?= e($complaint['department_name']) ?>)</label>
              <select name="officer_id" class="form-select" required>
                <option value="">-- Select Officer --</option>
                <?php foreach ($officers as $o): ?>
                  <option value="<?= $o['id'] ?>" <?= $complaint['assigned_officer_id']==$o['id']?'selected':'' ?>><?= e($o['name']) ?></option>
                <?php endforeach; ?>
              </select>
              <?php if (!$officers): ?><small class="text-danger">No officers found in this department. Add one from Manage Users.</small><?php endif; ?>
            </div>
            <div class="mb-3">
              <label class="form-label">Priority Override</label>
              <select name="priority" class="form-select">
                <?php foreach (['low','medium','high','critical'] as $p): ?>
                  <option value="<?= $p ?>" <?= $complaint['priority']===$p?'selected':'' ?>><?= ucfirst($p) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <button type="submit" name="assign_officer" class="btn btn-fmc w-100">Assign Complaint</button>
          </form>
        </div>
      </div>

      <div class="card">
        <div class="card-header">Reject Complaint</div>
        <div class="card-body">
          <form method="POST" onsubmit="return confirm('Are you sure you want to reject this complaint?');">
            <?= csrfField() ?>
            <textarea name="reject_reason" class="form-control mb-2" rows="2" placeholder="Reason for rejection..." required></textarea>
            <button type="submit" name="reject_complaint" class="btn btn-outline-danger w-100">Reject</button>
          </form>
        </div>
      </div>
      <?php endif; ?>
    </div>
  </div>
</div>
<script>
  window.addEventListener('load', function () {
    if (typeof showSingleLocation === 'function') showSingleLocation('adminMap', <?= (float)$complaint['latitude'] ?>, <?= (float)$complaint['longitude'] ?>, <?= json_encode($complaint['title']) ?>);
  });
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
