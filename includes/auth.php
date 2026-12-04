<?php
/**
 * UniSwap - Authentication and Authorization Guards
 * Manages user sessions, role checks, and student verification states
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';

// Configure secure session cookies
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_samesite', 'Lax');
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        ini_set('session.cookie_secure', '1');
    }
    session_start();
}

/**
 * Check if the user is currently logged in
 */
function is_logged_in(): bool {
    return !empty($_SESSION['user_id']);
}

/**
 * Retrieve current logged in user details
 */
function current_user(?PDO $pdo = null): ?array {
    if (!is_logged_in()) {
        return null;
    }

    $db = $pdo ?? get_db();
    $userId = (int)$_SESSION['user_id'];

    $stmt = $db->prepare("SELECT id, full_name, email, phone, role, university_id_no, course, year, hostel_or_area, city, avatar, email_verified, verification_status, is_blocked, upi_id, created_at FROM users WHERE id = ? LIMIT 1");
    $stmt->execute([$userId]);
    $user = $stmt->fetch();

    if (!$user || $user['is_blocked']) {
        // If user was deleted or blocked mid-session, log them out
        session_unset();
        session_destroy();
        return null;
    }

    return $user;
}

/**
 * Check if current user is an admin
 */
function is_admin(): bool {
    return !empty($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin';
}

/**
 * Check if current user is a fully verified student
 */
function is_verified_student(?PDO $pdo = null): bool {
    if (is_admin()) {
        return true;
    }
    $user = current_user($pdo);
    return $user && $user['verification_status'] === 'verified' && (int)$user['email_verified'] === 1;
}

/**
 * Guard: Require user to be logged in
 */
function require_login(string $redirectUrl = ''): void {
    if (!is_logged_in()) {
        $target = $redirectUrl ?: ($_SERVER['REQUEST_URI'] ?? '');
        $loginUrl = BASE_URL . '/auth/login.php';
        if ($target) {
            $loginUrl .= '?redirect=' . urlencode($target);
        }
        header("Location: " . $loginUrl);
        exit;
    }
}

/**
 * Guard: Require user to be a verified student or admin
 */
function require_verified_student(?PDO $pdo = null): void {
    require_login();

    if (is_admin()) {
        return;
    }

    $user = current_user($pdo);
    if (!$user || $user['verification_status'] !== 'verified') {
        $_SESSION['flash_warning'] = 'Student ID verification is required to perform this action. Please upload your student ID card.';
        header("Location: " . BASE_URL . '/student/verification.php');
        exit;
    }
}

/**
 * API Guard: Require authenticated non-blocked user or terminate with HTTP 401 JSON
 */
function require_api_user(?PDO $pdo = null, string $unauthMsg = 'Unauthorized'): array {
    $user = current_user($pdo);
    if (!$user) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => $unauthMsg]);
        exit;
    }
    return $user;
}

/**
 * Guard: Require user to have admin role
 */
function require_admin(): void {
    require_login();

    if (!is_admin()) {
        http_response_code(403);
        die('<div style="font-family:sans-serif;padding:40px;max-width:600px;margin:50px auto;background:#fff5f5;border:1px solid #feb2b2;border-radius:8px;">' .
            '<h2 style="color:#c53030;">403 - Admin Access Restricted</h2>' .
            '<p style="color:#4a5568;">You do not have administrative privileges to access this area.</p>' .
            '<a href="' . BASE_URL . '/index.php" style="display:inline-block;padding:10px 18px;background:#3182ce;color:#fff;text-decoration:none;border-radius:6px;">Return to Home</a>' .
            '</div>');
    }
}

/**
 * Guard: Require guest (non-logged-in) status (for login/register pages)
 */
function require_guest(): void {
    if (is_logged_in()) {
        if (is_admin()) {
            header("Location: " . BASE_URL . '/admin/dashboard.php');
        } else {
            header("Location: " . BASE_URL . '/student/dashboard.php');
        }
        exit;
    }
}

/**
 * Rate Limiting for Login Attempts
 */
function check_login_rate_limit(string $email): array {
    $key = 'login_attempts_' . md5(strtolower(trim($email)));
    $attempts = $_SESSION[$key] ?? ['count' => 0, 'locked_until' => 0];

    if ($attempts['locked_until'] > time()) {
        $remaining = ceil(($attempts['locked_until'] - time()) / 60);
        return [
            'allowed' => false,
            'message' => "Too many failed login attempts. Account temporarily locked. Please try again in {$remaining} minutes."
        ];
    }

    return ['allowed' => true, 'attempts' => $attempts['count']];
}

function record_failed_login(string $email): void {
    $key = 'login_attempts_' . md5(strtolower(trim($email)));
    $attempts = $_SESSION[$key] ?? ['count' => 0, 'locked_until' => 0];

    $attempts['count']++;
    if ($attempts['count'] >= MAX_LOGIN_ATTEMPTS) {
        $attempts['locked_until'] = time() + (LOGIN_LOCKOUT_MINUTES * 60);
    }
    $_SESSION[$key] = $attempts;
}

function clear_login_attempts(string $email): void {
    $key = 'login_attempts_' . md5(strtolower(trim($email)));
    unset($_SESSION[$key]);
}
