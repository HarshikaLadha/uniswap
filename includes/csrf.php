<?php
/**
 * UniSwap - CSRF Protection Layer
 * Generates and validates cryptographic CSRF tokens for POST forms and AJAX requests
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Generate or retrieve current CSRF token
 */
function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Generate hidden input field for forms
 */
function csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

/**
 * Verify CSRF token from POST body or X-CSRF-Token HTTP header
 */
function verify_csrf(): bool {
    $token = $_POST['csrf_token'] ?? null;

    if (!$token) {
        $headers = function_exists('getallheaders') ? getallheaders() : [];
        $token = $headers['X-CSRF-Token'] ?? $headers['x-csrf-token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
    }

    if (!$token || empty($_SESSION['csrf_token'])) {
        return false;
    }

    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Enforce CSRF check or abort request
 */
function require_csrf(): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!verify_csrf()) {
            if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest' ||
                strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false ||
                strpos($_SERVER['REQUEST_URI'] ?? '', '/api/') !== false) {
                http_response_code(403);
                header('Content-Type: application/json');
                echo json_encode([
                    'success' => false,
                    'message' => 'Invalid or expired security token (CSRF). Please refresh the page.'
                ]);
                exit;
            }

            http_response_code(403);
            die('<div style="font-family:sans-serif;padding:30px;max-width:600px;margin:50px auto;border:1px solid #fed7d7;background:#fff5f5;border-radius:8px;">' .
                '<h3 style="color:#c53030;">403 Forbidden - Security Token Mismatch</h3>' .
                '<p style="color:#4a5568;">Your request could not be validated. Please reload the page and submit again.</p>' .
                '<a href="javascript:history.back()" style="display:inline-block;padding:8px 16px;background:#3182ce;color:#fff;text-decoration:none;border-radius:4px;">Go Back</a>' .
                '</div>');
        }
    }
}
