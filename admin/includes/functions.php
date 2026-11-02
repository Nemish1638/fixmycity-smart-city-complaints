<?php
/**
 * FixMyCity - Shared Utility Functions
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/mail.php';

/** Generate a unique, human-readable complaint ticket number, e.g. FMC-2026-00042 */
function generateTicketNo(mysqli $conn): string {
    $year = date('Y');
    $result = $conn->query("SELECT COUNT(*) AS cnt FROM complaints WHERE YEAR(created_at) = $year");
    $row = $result->fetch_assoc();
    $next = (int)$row['cnt'] + 1;
    return sprintf('FMC-%s-%05d', $year, $next);
}

/** Insert a row into complaint_status_log (drives the tracking timeline) */
function logStatusChange(mysqli $conn, int $complaintId, string $status, ?string $remarks, ?int $updatedBy): void {
    $stmt = $conn->prepare("INSERT INTO complaint_status_log (complaint_id, status, remarks, updated_by) VALUES (?, ?, ?, ?)");
    $stmt->bind_param('issi', $complaintId, $status, $remarks, $updatedBy);
    $stmt->execute();
    $stmt->close();
}

/** Create an in-app notification and (optionally) email it */
function notifyUser(mysqli $conn, int $userId, ?int $complaintId, string $message, bool $email = false, string $subject = ''): void {
    $stmt = $conn->prepare("INSERT INTO notifications (user_id, complaint_id, message) VALUES (?, ?, ?)");
    $stmt->bind_param('iis', $userId, $complaintId, $message);
    $stmt->execute();
    $stmt->close();

    if ($email) {
        $u = $conn->prepare("SELECT name, email FROM users WHERE id = ?");
        $u->bind_param('i', $userId);
        $u->execute();
        $user = $u->get_result()->fetch_assoc();
        $u->close();
        if ($user) {
            $body = emailTemplate($subject ?: 'Update on your complaint', "<p>Hi {$user['name']},</p><p>{$message}</p>");
            sendMail($user['email'], $user['name'], $subject ?: 'FixMyCity Notification', $body);
        }
    }
}

/** Flash message helpers (session-based, one-time display) */
function setFlash(string $type, string $message): void {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}
function getFlash(): ?array {
    if (!empty($_SESSION['flash'])) {
        $f = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $f;
    }
    return null;
}

/** Validate & store an uploaded image, returns the stored filename or null on failure */
function handleImageUpload(array $file, string $destDir, string $prefix = 'img'): ?string {
    if (!isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) return null;
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    if (!isset($allowed[$mime])) return null;
    if ($file['size'] > 8 * 1024 * 1024) return null; // 8MB cap

    $ext = $allowed[$mime];
    $filename = $prefix . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    if (!is_dir($destDir) && !mkdir($destDir, 0775, true)) return null;
    $destPath = rtrim($destDir, '/') . '/' . $filename;
    if (!move_uploaded_file($file['tmp_name'], $destPath)) return null;
    return $filename;
}


/** Persist an AI-generated JPEG heatmap and return its relative filename. */
function persistAiHeatmap(array $ai, string $destDir): ?string {
    $encoded = $ai['heatmap_base64'] ?? null;
    if (!is_string($encoded) || $encoded === '') return null;
    $bytes = base64_decode($encoded, true);
    if ($bytes === false || strlen($bytes) < 100) return null;
    if (!is_dir($destDir) && !mkdir($destDir, 0775, true)) return null;
    $filename = 'heatmap_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.jpg';
    return file_put_contents(rtrim($destDir, '/') . '/' . $filename, $bytes) === false ? null : $filename;
}

/**
 * Call the Python YOLO AI microservice to analyze a complaint or resolution image.
 * Returns an associative array with keys: label, confidence, severity, is_suspicious
 * Falls back to a safe "unavailable" response if the service can't be reached,
 * so the rest of the app never breaks because AI service is offline.
 */
function callAiVerification(string $imagePath, string $categoryName, string $mode = 'complaint', ?string $compareImagePath = null): array {
    $payload = [
        'image_path'   => $imagePath,
        'category'     => $categoryName,
        'mode'         => $mode, // 'complaint' or 'resolution'
        'compare_path' => $compareImagePath,
    ];

    if (!AI_SERVICE_URL) {
        return [
            'success' => false, 'label' => null, 'confidence' => null,
            'severity' => 'medium', 'is_suspicious' => 0, 'match_score' => null,
            'verified' => 0, 'message' => 'AI service is not configured — flagged for manual review.',
        ];
    }

    $ch = curl_init(AI_SERVICE_URL . '/analyze');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 90,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode($payload),
    ]);
    $response = curl_exec($ch);
    $error = curl_error($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($error || !$response || $httpCode < 200 || $httpCode >= 300) {
        return [
            'success' => false,
            'label' => null,
            'confidence' => null,
            'severity' => 'medium',
            'is_suspicious' => 0,
            'match_score' => null,
            'verified' => 0,
            'message' => 'AI service unavailable — flagged for manual review.',
        ];
    }

    $data = json_decode($response, true);
    if (!is_array($data)) {
        return ['success' => false, 'message' => 'AI service returned invalid response.'];
    }
    $data['success'] = true;
    return $data;
}

/** Escape helper for output */
function e(?string $str): string {
    return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8');
}

/** Badge color helper for complaint status (Bootstrap classes) */
function statusBadgeClass(string $status): string {
    return match ($status) {
        'pending' => 'bg-secondary',
        'assigned' => 'bg-info text-dark',
        'in_progress' => 'bg-warning text-dark',
        'resolved' => 'bg-success',
        'rejected' => 'bg-danger',
        default => 'bg-secondary',
    };
}

function priorityBadgeClass(string $priority): string {
    return match ($priority) {
        'low' => 'bg-success',
        'medium' => 'bg-info text-dark',
        'high' => 'bg-warning text-dark',
        'critical' => 'bg-danger',
        default => 'bg-secondary',
    };
}
