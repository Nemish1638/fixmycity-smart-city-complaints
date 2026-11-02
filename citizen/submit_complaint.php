<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
requireRole(['citizen']);
$user = currentUser();

$categories = $conn->query("SELECT c.id, c.name, c.department_id, d.name AS dept_name FROM categories c JOIN departments d ON d.id = c.department_id ORDER BY d.name, c.name")->fetch_all(MYSQLI_ASSOC);

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $title = trim($_POST['title'] ?? '');
    $categoryId = (int)($_POST['category_id'] ?? 0);
    $description = trim($_POST['description'] ?? '');
    $lat = $_POST['latitude'] ?? '';
    $lng = $_POST['longitude'] ?? '';
    $address = trim($_POST['address'] ?? '');

    if (strlen($title) < 5) $errors[] = 'Please enter a descriptive title (min 5 characters).';
    if (!$categoryId) $errors[] = 'Please select a complaint category.';
    if (strlen($description) < 15) $errors[] = 'Please describe the issue in more detail (min 15 characters).';
    if ($lat === '' || $lng === '') $errors[] = 'Please select the issue location on the map.';
    if (empty($_FILES['image']['name'])) $errors[] = 'Please upload a photo of the issue.';

    $category = null;
    if ($categoryId) {
        $cstmt = $conn->prepare("SELECT id, name, department_id FROM categories WHERE id = ?");
        $cstmt->bind_param('i', $categoryId);
        $cstmt->execute();
        $category = $cstmt->get_result()->fetch_assoc();
        $cstmt->close();
        if (!$category) $errors[] = 'Invalid category selected.';
    }

    $filename = null;
    if (!$errors) {
        $filename = handleImageUpload($_FILES['image'], UPLOAD_COMPLAINT_DIR, 'complaint');
        if (!$filename) $errors[] = 'Image upload failed. Please upload a JPG/PNG/WEBP under 8MB.';
    }

    if (!$errors) {
        // ---- AI Verification via Python YOLO microservice ----
        $ai = callAiVerification(UPLOAD_COMPLAINT_DIR . $filename, $category['name'], 'complaint');
        $heatmapFilename = persistAiHeatmap($ai, UPLOAD_COMPLAINT_DIR);
        if ($heatmapFilename) $ai['heatmap_path'] = $heatmapFilename;
        unset($ai['heatmap_base64']);
        $aiLabel = $ai['label'] ?? null;
        $aiConfidence = $ai['confidence'] ?? null;
        $aiSeverity = $ai['severity'] ?? 'medium';
        $aiSuspicious = !empty($ai['is_suspicious']) ? 1 : 0;
        $aiRaw = json_encode($ai);

        // Priority: derive initial priority from AI severity (officer/admin can override)
        $priority = $aiSeverity;

        $ticketNo = generateTicketNo($conn);

        $stmt = $conn->prepare("INSERT INTO complaints
            (ticket_no, citizen_id, category_id, department_id, title, description, image_path, latitude, longitude, address, status, priority, ai_label, ai_confidence, ai_severity, ai_is_suspicious, ai_raw_response)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param(
            'siisssssssssdsis',
            $ticketNo, $user['id'], $categoryId, $category['department_id'],
            $title, $description, $filename, $lat, $lng, $address,
            $priority, $aiLabel, $aiConfidence, $aiSeverity, $aiSuspicious, $aiRaw
        );
        $stmt->execute();
        $complaintId = $stmt->insert_id;
        $stmt->close();

        logStatusChange($conn, $complaintId, 'pending', 'Complaint submitted by citizen.' . ($aiSuspicious ? ' ⚠ Flagged by AI for manual review.' : ''), $user['id']);

        // Notify all admins so they can assign it
        $admins = $conn->query("SELECT id FROM users WHERE role='admin'");
        while ($a = $admins->fetch_assoc()) {
            notifyUser($conn, $a['id'], $complaintId, "New complaint #{$ticketNo} submitted: {$title}");
        }

        setFlash('success', "Complaint submitted successfully! Your ticket number is {$ticketNo}." . (!$ai['success'] ? ' (AI verification service was unavailable — it will be reviewed manually.)' : ''));
        header('Location: ' . BASE_URL . '/citizen/track_complaint.php?id=' . $complaintId);
        exit;
    }
}

$pageTitle = 'Submit Complaint';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="container-fluid px-4 py-4">
  <h3 class="fw-bold mb-4"><i class="bi bi-plus-circle"></i> Report a New Issue</h3>

  <?php foreach ($errors as $err): ?><div class="alert alert-danger"><?= e($err) ?></div><?php endforeach; ?>

  <form method="POST" enctype="multipart/form-data">
    <?= csrfField() ?>
    <div class="row g-4">
      <div class="col-lg-7">
        <div class="card mb-4">
          <div class="card-header">Issue Details</div>
          <div class="card-body">
            <div class="mb-3">
              <label class="form-label">Title</label>
              <input type="text" name="title" class="form-control" placeholder="e.g. Large pothole near bus stop" value="<?= e($_POST['title'] ?? '') ?>" required>
            </div>
            <div class="mb-3">
              <label class="form-label">Category</label>
              <select name="category_id" class="form-select" required>
                <option value="">-- Select Category --</option>
                <?php $lastDept = null; foreach ($categories as $cat): ?>
                  <?php if ($lastDept !== $cat['dept_name']): if ($lastDept !== null) echo '</optgroup>'; echo '<optgroup label="'.e($cat['dept_name']).'">'; $lastDept = $cat['dept_name']; endif; ?>
                  <option value="<?= $cat['id'] ?>" <?= (($_POST['category_id'] ?? '') == $cat['id']) ? 'selected' : '' ?>><?= e($cat['name']) ?></option>
                <?php endforeach; if ($categories) echo '</optgroup>'; ?>
              </select>
            </div>
            <div class="mb-3">
              <label class="form-label">Description</label>
              <textarea name="description" class="form-control" rows="4" placeholder="Describe the issue in detail..." required><?= e($_POST['description'] ?? '') ?></textarea>
            </div>
          </div>
        </div>

        <div class="card">
          <div class="card-header">Upload Photo Evidence</div>
          <div class="card-body">
            <div id="imgPreview" class="img-preview-box mb-3" onclick="document.getElementById('imageInput').click()">
              <div class="text-center text-muted"><i class="bi bi-camera fs-1"></i><p class="mb-0">Click to upload a photo</p></div>
            </div>
            <input type="file" id="imageInput" name="image" accept="image/jpeg,image/png,image/webp" class="form-control" required>
            <small class="text-muted">Your photo will be analyzed by our AI system (YOLO) to verify the issue and estimate severity.</small>
          </div>
        </div>
      </div>

      <div class="col-lg-5">
        <div class="card">
          <div class="card-header">Pin Location on Map</div>
          <div class="card-body">
            <div id="complaintMap"></div>
            <div class="row mt-3">
              <div class="col-6">
                <label class="form-label small">Latitude</label>
                <input type="text" id="latitude" name="latitude" class="form-control form-control-sm" readonly required value="<?= e($_POST['latitude'] ?? '') ?>">
              </div>
              <div class="col-6">
                <label class="form-label small">Longitude</label>
                <input type="text" id="longitude" name="longitude" class="form-control form-control-sm" readonly required value="<?= e($_POST['longitude'] ?? '') ?>">
              </div>
            </div>
            <div class="mt-2">
              <label class="form-label small">Address</label>
              <input type="text" id="address" name="address" class="form-control form-control-sm" placeholder="Auto-filled from map, editable" value="<?= e($_POST['address'] ?? '') ?>">
            </div>
            <small class="text-muted d-block mt-2"><i class="bi bi-info-circle"></i> Click on the map or drag the pin to set the exact location.</small>
          </div>
        </div>
      </div>
    </div>

    <div class="d-flex justify-content-end mt-4 mb-5">
      <button type="submit" class="btn btn-fmc btn-lg px-5"><i class="bi bi-send"></i> Submit Complaint</button>
    </div>
  </form>
</div>

<script>
  window.addEventListener('load', function () {
    if (typeof initLocationPicker === 'function') initLocationPicker('complaintMap', 'latitude', 'longitude', 'address');
  });
  window.addEventListener('load', function () {
    if (typeof bindImagePreview === 'function') bindImagePreview('imageInput', 'imgPreview');
  });
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
