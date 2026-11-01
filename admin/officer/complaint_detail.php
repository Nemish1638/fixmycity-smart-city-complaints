<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
requireRole(['officer']);
$user = currentUser();

$id = (int)($_GET['id'] ?? 0);
$stmt = $conn->prepare("SELECT c.*, cat.name AS category_name, d.name AS department_name, u.name AS citizen_name, u.email AS citizen_email
    FROM complaints c JOIN categories cat ON cat.id = c.category_id JOIN departments d ON d.id = c.department_id JOIN users u ON u.id = c.citizen_id
    WHERE c.id = ? AND c.assigned_officer_id = ?");
$stmt->bind_param('ii', $id, $user['id']);
$stmt->execute();
$complaint = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$complaint) { http_response_code(404); die('<h3 style="font-family:sans-serif;padding:40px;">Complaint not found or not assigned to you.</h3>'); }

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    if (isset($_POST['update_status'])) {
        $newStatus = $_POST['status'] ?? '';
        $remarks = trim($_POST['remarks'] ?? '');
        if (!in_array($newStatus, ['in_progress','resolved','rejected'], true)) {
            $errors[] = 'Invalid status.';
        } elseif ($newStatus === 'resolved' && empty($_FILES['resolution_image']['name'])) {
            $errors[] = 'Please upload a resolution photo before marking as resolved.';
        } else {
            $resolutionData = null;

            if ($newStatus === 'resolved') {
                $filename = handleImageUpload($_FILES['resolution_image'], UPLOAD_RESOLUTION_DIR, 'resolution');
                if (!$filename) {
                    $errors[] = 'Resolution image upload failed. Please use JPG/PNG/WEBP under 8MB.';
                } else {
                    // ---- AI Verification: compare resolution photo against original complaint photo/category ----
                    $ai = callAiVerification(
                        UPLOAD_RESOLUTION_DIR . $filename,
                        $complaint['category_name'],
                        'resolution',
                        UPLOAD_COMPLAINT_DIR . $complaint['image_path']
                    );
                    $matchScore = $ai['match_score'] ?? $ai['confidence'] ?? null;
                    $verified = !empty($ai['verified']) ? 1 : 0;
                    $aiRaw = json_encode($ai);

                    $ins = $conn->prepare("INSERT INTO resolutions (complaint_id, officer_id, resolution_image, remarks, ai_match_score, ai_verified, ai_raw_response) VALUES (?, ?, ?, ?, ?, ?, ?)");
                    $ins->bind_param('iissdis', $id, $user['id'], $filename, $remarks, $matchScore, $verified, $aiRaw);
                    $ins->execute();
                    $ins->close();

                    $resolutionData = ['match_score' => $matchScore, 'verified' => $verified, 'ai' => $ai];
                }
            }

            if (!$errors) {
                $upd = $conn->prepare("UPDATE complaints SET status = ? WHERE id = ?");
                $upd->bind_param('si', $newStatus, $id);
                $upd->execute();
                $upd->close();

                $logRemark = $remarks;
                if ($resolutionData && $resolutionData['match_score'] !== null) {
                    $logRemark .= sprintf(' (AI match score: %.1f%%, %s)', $resolutionData['match_score'], $resolutionData['verified'] ? 'verified' : 'flagged for review');
                }
                logStatusChange($conn, $id, $newStatus, $logRemark ?: null, $user['id']);

                notifyUser(
                    $conn, $complaint['citizen_id'], $id,
                    "Your complaint {$complaint['ticket_no']} status changed to \"" . str_replace('_',' ',$newStatus) . "\"." . ($remarks ? " Officer remarks: {$remarks}" : ''),
                    true,
                    "FixMyCity - Complaint {$complaint['ticket_no']} Update"
                );

                setFlash('success', 'Complaint status updated successfully.');
                header('Location: complaint_detail.php?id=' . $id);
                exit;
            }
        }
    }
}

// reload resolutions after any POST
$resStmt = $conn->prepare("SELECT r.*, u.name AS officer_name FROM resolutions r JOIN users u ON u.id = r.officer_id WHERE complaint_id = ? ORDER BY created_at DESC");
$resStmt->bind_param('i', $id);
$resStmt->execute();
$resolutions = $resStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$resStmt->close();

$logStmt = $conn->prepare("SELECT l.*, u.name AS updated_by_name FROM complaint_status_log l LEFT JOIN users u ON u.id = l.updated_by WHERE complaint_id = ? ORDER BY created_at ASC");
$logStmt->bind_param('i', $id);
$logStmt->execute();
$logs = $logStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$logStmt->close();

$pageTitle = 'Manage - ' . $complaint['ticket_no'];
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
            <div class="col-sm-6"><strong>Citizen:</strong> <?= e($complaint['citizen_name']) ?></div>
            <div class="col-sm-6"><strong>Category:</strong> <?= e($complaint['category_name']) ?></div>
            <div class="col-sm-6 mt-2"><strong>Priority:</strong> <span class="badge <?= priorityBadgeClass($complaint['priority']) ?> text-capitalize"><?= e($complaint['priority']) ?></span></div>
            <div class="col-sm-6 mt-2"><strong>Address:</strong> <?= e($complaint['address']) ?></div>
          </div>
          <p><?= nl2br(e($complaint['description'])) ?></p>
          <img src="<?= UPLOAD_COMPLAINT_URL . e($complaint['image_path']) ?>" class="img-fluid rounded mb-2" style="max-height:320px;">

          <?php if ($complaint['ai_confidence'] !== null): ?>
          <div class="mt-2 p-3 rounded" style="background:#f7f9f9;">
            <strong><i class="bi bi-robot"></i> AI Verification (Citizen Photo)</strong>
            <div class="mt-2 d-flex flex-wrap gap-2">
              <span class="ai-badge <?= $complaint['ai_confidence'] >= 70 ? 'high' : ($complaint['ai_confidence'] >= 40 ? 'medium' : 'low') ?>">Confidence: <?= number_format($complaint['ai_confidence'],1) ?>%</span>
              <span class="ai-badge medium">Detected: <?= e($complaint['ai_label'] ?? 'N/A') ?></span>
              <span class="ai-badge medium">Severity: <?= e(ucfirst($complaint['ai_severity'] ?? 'N/A')) ?></span>
              <?php if ($complaint['ai_is_suspicious']): ?><span class="ai-badge low"><i class="bi bi-flag"></i> Flagged suspicious — verify carefully</span><?php endif; ?>
            </div>
          </div>
          <?php endif; ?>
        </div>
      </div>

      <div id="trackMap" class="card mb-4"><div class="card-body p-0"><div id="officerMap"></div></div></div>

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
        <div class="card-header">Update Status</div>
        <div class="card-body">
          <form method="POST" enctype="multipart/form-data" id="statusForm">
            <?= csrfField() ?>
            <div class="mb-3">
              <label class="form-label">New Status</label>
              <select name="status" id="statusSelect" class="form-select" required onchange="document.getElementById('resImgWrap').style.display = this.value==='resolved' ? 'block' : 'none';">
                <option value="">-- Select --</option>
                <?php if ($complaint['status'] === 'assigned'): ?><option value="in_progress">Mark In Progress</option><?php endif; ?>
                <option value="resolved">Mark Resolved</option>
                <option value="rejected">Reject Complaint</option>
              </select>
            </div>
            <div class="mb-3">
              <label class="form-label">Remarks</label>
              <textarea name="remarks" class="form-control" rows="3" placeholder="Add notes for the citizen..."></textarea>
            </div>
            <div class="mb-3" id="resImgWrap" style="display:none;">
              <label class="form-label">Resolution Photo (required for Resolved)</label>
              <div id="resImgPreview" class="img-preview-box mb-2" onclick="document.getElementById('resImgInput').click()">
                <div class="text-center text-muted"><i class="bi bi-camera fs-1"></i><p class="mb-0">Click to upload</p></div>
              </div>
              <input type="file" id="resImgInput" name="resolution_image" accept="image/jpeg,image/png,image/webp" class="form-control">
              <small class="text-muted">This photo will be AI-analyzed to verify the issue is actually fixed.</small>
            </div>
            <button type="submit" name="update_status" class="btn btn-fmc w-100">Save Update</button>
          </form>
        </div>
      </div>
      <?php endif; ?>

      <?php foreach ($resolutions as $res): ?>
      <div class="card mb-3">
        <div class="card-header">Resolution Submitted</div>
        <div class="card-body">
          <img src="<?= UPLOAD_RESOLUTION_URL . e($res['resolution_image']) ?>" class="img-fluid rounded mb-2" style="max-height:220px;">
          <p class="small mb-2"><?= nl2br(e($res['remarks'])) ?></p>
          <?php if ($res['ai_match_score'] !== null): ?>
            <span class="ai-badge <?= $res['ai_verified'] ? 'high' : 'low' ?>">
              <i class="bi bi-robot"></i> AI Match: <?= number_format($res['ai_match_score'],1) ?>% — <?= $res['ai_verified'] ? 'Verified' : 'Needs review' ?>
            </span>
          <?php endif; ?>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>
<script>
  window.addEventListener('load', function () {
    if (typeof showSingleLocation === 'function') showSingleLocation('officerMap', <?= (float)$complaint['latitude'] ?>, <?= (float)$complaint['longitude'] ?>, <?= json_encode($complaint['title']) ?>);
  });
  window.addEventListener('load', function () {
    if (typeof bindImagePreview === 'function') bindImagePreview('resImgInput', 'resImgPreview');
  });
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
