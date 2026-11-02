<?php
/**
 * FixMyCity - Authentication & Role-Based Access Control
 */
if (session_status() === PHP_SESSION_NONE) {
    $publicBase = getenv('FIXMYCITY_BASE_URL') ?: '';
    $secureCookie = str_starts_with($publicBase, 'https://') || (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $secureCookie,
        'httponly' => true,
        'samesite' => $secureCookie ? 'None' : 'Lax',
    ]);
    session_start();
}
require_once __DIR__ . '/../config/db.php';

/** Is anyone logged in? */
function isLoggedIn(): bool {
    return isset($_SESSION['user_id']);
}

/** Current logged-in user's role, or null */
function currentRole(): ?string {
    return $_SESSION['role'] ?? null;
}

/** Full session user array or null */
function currentUser(): ?array {
    if (!isLoggedIn()) return null;
    return [
        'id'    => $_SESSION['user_id'],
        'name'  => $_SESSION['name'],
        'email' => $_SESSION['email'],
        'role'  => $_SESSION['role'],
        'department_id' => $_SESSION['department_id'] ?? null,
    ];
}

/**
 * Restrict a page to one or more roles. Redirects to the appropriate
 * login page if not authenticated, or shows 403 if wrong role.
 */
function requireRole(array $allowedRoles): void {
    $loginMap = [
        'citizen' => '/citizen/login.php',
        'officer' => '/officer/login.php',
        'admin'   => '/admin/login.php',
    ];
    if (!isLoggedIn()) {
        $target = $loginMap[$allowedRoles[0]] ?? '/index.php';
        header('Location: ' . BASE_URL . $target);
        exit;
    }
    if (!in_array(currentRole(), $allowedRoles, true)) {
        http_response_code(403);
        die('<h2 style="font-family:sans-serif;padding:40px;">403 - Access denied for your role.</h2>');
    }
}

/** Log a user in (sets session vars) */
function loginUser(array $user): void {
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['name']    = $user['name'];
    $_SESSION['email']   = $user['email'];
    $_SESSION['role']    = $user['role'];
    $_SESSION['department_id'] = $user['department_id'] ?? null;
}

function logoutUser(): void {
    $_SESSION = [];
    session_destroy();
}

/** CSRF token helpers */
function csrfToken(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}
function csrfField(): string {
    return '<input type="hidden" name="csrf_token" value="' . csrfToken() . '">';
}
function verifyCsrf(): void {
    $token = $_POST['csrf_token'] ?? '';
    if (!$token || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        http_response_code(419);
        die('Session expired or invalid request. Please go back and try again.');
    }
}
