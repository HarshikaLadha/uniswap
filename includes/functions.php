<?php
/**
 * UniSwap - Core Helper Utilities
 * Sanitization, formatting, secure file upload, GD image manipulation, and notifications
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';

/**
 * Escape output for safe HTML rendering (XSS Prevention)
 */
function e(?string $string): string {
    return htmlspecialchars($string ?? '', ENT_QUOTES, 'UTF-8');
}

/**
 * Log internal exception details and return a user-safe error string
 */
function safe_error_message(Throwable $e, string $fallback = 'An unexpected error occurred. Please try again.'): string {
    $logDir = __DIR__ . '/../logs';
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0755, true);
    }
    $entry = sprintf("[%s] %s in %s:%d\n", date('Y-m-d H:i:s'), $e->getMessage(), $e->getFile(), $e->getLine());
    @file_put_contents($logDir . '/error.log', $entry, FILE_APPEND);

    return (defined('DEV_MODE') && DEV_MODE) ? ($fallback . ': ' . $e->getMessage()) : $fallback;
}

/**
 * Validate redirect target against open-redirect payloads
 */
function safe_redirect_url(?string $target, string $fallback): string {
    $target = trim((string)$target);
    if ($target === '') {
        return $fallback;
    }
    // Allow internal root-relative paths (reject protocol-relative '//' or '/\')
    if ($target[0] === '/' && !preg_match('#^/[\\\\/]#', $target)) {
        return $target;
    }
    // Allow explicit same-origin BASE_URL targets
    if (defined('BASE_URL') && str_starts_with($target, BASE_URL . '/')) {
        return $target;
    }
    return $fallback;
}

/**
 * Neutralize spreadsheet formula injection payloads in CSV export cells
 */
function csv_safe_cell(mixed $value): string {
    $str = (string)($value ?? '');
    if ($str !== '' && preg_match('/^[=+\-@\t\r]/', $str)) {
        return "'" . $str;
    }
    return $str;
}

/**
 * Render Bootstrap 5 pagination links preserving current query parameters
 */
function render_pagination(int $page, int $totalPages, array $queryParams = []): string {
    if ($totalPages <= 1) {
        return '';
    }
    unset($queryParams['page']);
    $buildUrl = static function (int $targetPage) use ($queryParams): string {
        $params = array_merge($queryParams, ['page' => $targetPage]);
        return '?' . http_build_query($params);
    };

    $html = '<nav aria-label="Page navigation" class="mt-3 d-flex justify-content-center"><ul class="pagination pagination-sm mb-0">';
    $html .= '<li class="page-item ' . ($page <= 1 ? 'disabled' : '') . '"><a class="page-link" href="' . e($buildUrl(max(1, $page - 1))) . '">&laquo; Prev</a></li>';
    for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++) {
        $active = $i === $page ? 'active' : '';
        $html .= '<li class="page-item ' . $active . '"><a class="page-link" href="' . e($buildUrl($i)) . '">' . $i . '</a></li>';
    }
    $html .= '<li class="page-item ' . ($page >= $totalPages ? 'disabled' : '') . '"><a class="page-link" href="' . e($buildUrl(min($totalPages, $page + 1))) . '">Next &raquo;</a></li>';
    $html .= '</ul></nav>';
    return $html;
}

/**
 * Generate full URL for application path
 */
function url(string $path = ''): string {
    $path = ltrim($path, '/');
    return BASE_URL . ($path ? '/' . $path : '');
}

/**
 * Generate asset URL
 */
function asset(string $path): string {
    $path = ltrim($path, '/');
    return BASE_URL . '/' . $path;
}

/**
 * Format Indian Rupee currency with standard symbol and comma separators
 */
function format_price(float|int|string|null $amount): string {
    $val = (float)($amount ?? 0);
    return '₹' . number_format($val, 0, '.', ',');
}

/**
 * Format payment method slug as a readable badge label
 */
function format_payment_method(string $method): string {
    return match($method) {
        'razorpay'       => 'Razorpay',
        'upi_qr'         => 'UPI QR',
        'cash_on_meetup' => 'Cash on Meetup',
        default          => ucwords(str_replace('_', ' ', $method))
    };
}

/**
 * Convert datetime string to human-readable relative time
 */
function time_ago(string|int|null $datetime): string {
    if (!$datetime) {
        return 'Unknown';
    }

    $timestamp = is_numeric($datetime) ? (int)$datetime : strtotime($datetime);
    if (!$timestamp) {
        return 'Recently';
    }

    $diff = time() - $timestamp;

    if ($diff < 60) {
        return 'Just now';
    } elseif ($diff < 3600) {
        $mins = floor($diff / 60);
        return $mins . ' min' . ($mins > 1 ? 's' : '') . ' ago';
    } elseif ($diff < 86400) {
        $hours = floor($diff / 3600);
        return $hours . ' hour' . ($hours > 1 ? 's' : '') . ' ago';
    } elseif ($diff < 172800) {
        return 'Yesterday';
    } elseif ($diff < 604800) {
        $days = floor($diff / 86400);
        return $days . ' days ago';
    } else {
        return date('M j, Y', $timestamp);
    }
}

/**
 * Flash message management (Bootstrap Toast / Alert friendly)
 */
function flash(string $type, string $message): void {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $_SESSION['flash_messages'][] = [
        'type'    => $type, // success, danger, warning, info
        'message' => $message
    ];
}

function get_flashes(): array {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $flashes = $_SESSION['flash_messages'] ?? [];
    unset($_SESSION['flash_messages']);
    return $flashes;
}

function consume_flash(string $key): ?string {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (!empty($_SESSION[$key])) {
        $msg = (string)$_SESSION[$key];
        unset($_SESSION[$key]);
        return $msg;
    }
    return null;
}

function flash_success(): ?string {
    return consume_flash('flash_success');
}

function flash_error(): ?string {
    return consume_flash('flash_error');
}

function flash_warning(): ?string {
    return consume_flash('flash_warning');
}

/**
 * Secure file upload handler with finfo MIME verification and safe renaming
 */
function handle_file_upload(
    array $file,
    string $targetSubdir,
    array $allowedMimeTypes,
    int $maxBytes = UPLOAD_MAX_BYTES
): array {
    if (!isset($file['error']) || is_array($file['error'])) {
        return ['success' => false, 'error' => 'Invalid file upload parameters.'];
    }

    switch ($file['error']) {
        case UPLOAD_ERR_OK:
            break;
        case UPLOAD_ERR_NO_FILE:
            return ['success' => false, 'error' => 'No file was uploaded.'];
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            return ['success' => false, 'error' => 'Uploaded file exceeds maximum allowed size.'];
        default:
            return ['success' => false, 'error' => 'Unknown upload error occurred.'];
    }

    if ($file['size'] > $maxBytes) {
        $maxMb = round($maxBytes / (1024 * 1024), 1);
        return ['success' => false, 'error' => "File size exceeds limit of {$maxMb}MB."];
    }

    // Verify true MIME type via finfo
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $realMime = $finfo->file($file['tmp_name']);

    if (!array_key_exists($realMime, $allowedMimeTypes)) {
        return [
            'success' => false,
            'error'   => 'Invalid file format. Detected: ' . htmlspecialchars($realMime) . '. Allowed types: ' . implode(', ', array_values($allowedMimeTypes))
        ];
    }

    $extension = $allowedMimeTypes[$realMime];
    $randomName = bin2hex(random_bytes(16)) . '.' . $extension;

    $baseUploadDir = realpath(__DIR__ . '/../uploads');
    if (!$baseUploadDir) {
        @mkdir(__DIR__ . '/../uploads', 0755, true);
        $baseUploadDir = realpath(__DIR__ . '/../uploads');
    }

    $destDirectory = $baseUploadDir . DIRECTORY_SEPARATOR . trim($targetSubdir, '/\\');
    if (!is_dir($destDirectory)) {
        @mkdir($destDirectory, 0755, true);
    }

    $destinationPath = $destDirectory . DIRECTORY_SEPARATOR . $randomName;

    if (!move_uploaded_file($file['tmp_name'], $destinationPath)) {
        return ['success' => false, 'error' => 'Failed to save uploaded file to destination.'];
    }

    $relativePath = 'uploads/' . trim($targetSubdir, '/') . '/' . $randomName;

    return [
        'success'       => true,
        'relative_path' => $relativePath,
        'full_path'     => $destinationPath,
        'filename'      => $randomName,
        'extension'     => $extension,
        'mime'          => $realMime,
        'size'          => $file['size']
    ];
}

/**
 * Generate a compressed image and thumbnail using GD library
 */
function create_thumbnail(string $sourceFile, string $destFile, int $maxWidth = 400, int $maxHeight = 400): bool {
    if (!file_exists($sourceFile) || !extension_loaded('gd')) {
        return false;
    }

    $info = @getimagesize($sourceFile);
    if (!$info) {
        return false;
    }

    $origWidth = $info[0];
    $origHeight = $info[1];
    $mime = $info['mime'];

    // Calculate proportional dimensions
    $ratio = min($maxWidth / $origWidth, $maxHeight / $origHeight);
    $newWidth = (int)round($origWidth * $ratio);
    $newHeight = (int)round($origHeight * $ratio);

    switch ($mime) {
        case 'image/jpeg':
            $srcImg = @imagecreatefromjpeg($sourceFile);
            break;
        case 'image/png':
            $srcImg = @imagecreatefrompng($sourceFile);
            break;
        case 'image/webp':
            $srcImg = @imagecreatefromwebp($sourceFile);
            break;
        default:
            return false;
    }

    if (!$srcImg) {
        return false;
    }

    $thumbImg = imagecreatetruecolor($newWidth, $newHeight);

    // Preserve transparency for PNG and WebP
    if ($mime === 'image/png' || $mime === 'image/webp') {
        imagealphablending($thumbImg, false);
        imagesavealpha($thumbImg, true);
        $transparent = imagecolorallocatealpha($thumbImg, 255, 255, 255, 127);
        imagefilledrectangle($thumbImg, 0, 0, $newWidth, $newHeight, $transparent);
    }

    imagecopyresampled($thumbImg, $srcImg, 0, 0, 0, 0, $newWidth, $newHeight, $origWidth, $origHeight);

    $destDir = dirname($destFile);
    if (!is_dir($destDir)) {
        @mkdir($destDir, 0755, true);
    }

    $saved = false;
    switch ($mime) {
        case 'image/jpeg':
            $saved = imagejpeg($thumbImg, $destFile, 85);
            break;
        case 'image/png':
            $saved = imagepng($thumbImg, $destFile, 7);
            break;
        case 'image/webp':
            $saved = imagewebp($thumbImg, $destFile, 85);
            break;
    }

    imagedestroy($srcImg);
    imagedestroy($thumbImg);

    return $saved;
}

/**
 * Issue a 6-digit OTP using strictly PHP IST timestamps (avoids PHP/MySQL clock skew)
 */
function issue_email_otp(PDO $db, int $userId, string $purpose, int $ttlSeconds = 600): string {
    $db->prepare("UPDATE email_otps SET used = 1 WHERE user_id = ? AND purpose = ? AND used = 0")
       ->execute([$userId, $purpose]);

    $otp = sprintf('%06d', random_int(100000, 999999));
    $otpHash = password_hash($otp, PASSWORD_DEFAULT);
    $nowTs = time();
    $createdAt = date('Y-m-d H:i:s', $nowTs);
    $expiresAt = date('Y-m-d H:i:s', $nowTs + $ttlSeconds);

    $db->prepare("
        INSERT INTO email_otps (user_id, otp_hash, purpose, expires_at, created_at)
        VALUES (?, ?, ?, ?, ?)
    ")->execute([$userId, $otpHash, $purpose, $expiresAt, $createdAt]);

    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['otp_last_sent'] = $nowTs;
    }

    return $otp;
}

/**
 * Log platform activity for auditing
 */
function log_activity(?int $userId, string $action, ?PDO $pdo = null): void {
    try {
        $db = $pdo ?? get_db();
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        $agent = substr($_SERVER['HTTP_USER_AGENT'] ?? 'Unknown', 0, 250);
        $now = date('Y-m-d H:i:s');

        $stmt = $db->prepare("INSERT INTO activity_log (user_id, action, ip, user_agent, created_at) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$userId, $action, $ip, $agent, $now]);
    } catch (Exception $e) {
        // Silently swallow audit logging errors to avoid interrupting user flows
    }
}

/**
 * Send an in-app notification to a user
 */
function create_notification(int $userId, string $type, string $message, ?string $link = null, ?PDO $pdo = null): bool {
    try {
        $db = $pdo ?? get_db();
        $now = date('Y-m-d H:i:s');
        $stmt = $db->prepare("INSERT INTO notifications (user_id, type, message, link, created_at) VALUES (?, ?, ?, ?, ?)");
        return $stmt->execute([$userId, $type, $message, $link, $now]);
    } catch (Exception $e) {
        return false;
    }
}

/**
 * Alias for create_notification
 */
function add_notification(int $userId, string $type, string $message, ?string $link = null, ?PDO $pdo = null): bool {
    return create_notification($userId, $type, $message, $link, $pdo);
}

/**
 * Get count of unread notifications for a user
 */
function get_unread_notifications_count(int $userId, ?PDO $pdo = null): int {
    try {
        $db = $pdo ?? get_db();
        $stmt = $db->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
        $stmt->execute([$userId]);
        return (int)$stmt->fetchColumn();
    } catch (Exception $e) {
        return 0;
    }
}

/**
 * Get count of unread chat messages for a user
 */
function get_unread_messages_count(int $userId, ?PDO $pdo = null): int {
    try {
        $db = $pdo ?? get_db();
        $stmt = $db->prepare("
            SELECT COUNT(m.id)
            FROM messages m
            INNER JOIN conversations c ON m.conversation_id = c.id
            WHERE (c.buyer_id = ? OR c.seller_id = ?)
              AND m.sender_id != ?
              AND m.is_read = 0
        ");
        $stmt->execute([$userId, $userId, $userId]);
        return (int)$stmt->fetchColumn();
    } catch (Exception $e) {
        return 0;
    }
}
