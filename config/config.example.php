<?php
/**
 * UniSwap - Application Configuration Template
 * Copy this file to config.php and fill in your environment values.
 */

// Enforce consistent IST timezone across PHP on every request
date_default_timezone_set('Asia/Kolkata');

// =========================================================================
// 1. HOSTING & DATABASE SETTINGS (Edit these values when deploying)
// =========================================================================

// Keep true on InfinityFree / shared hosting so 6-digit OTPs display on screen
// and write to logs/otp.log (free shared hosts typically block mail() / SMTP).
if (!defined('DEV_MODE')) {
    define('DEV_MODE', true);
}

// MySQL Connection Settings
// Local XAMPP defaults: 127.0.0.1 / 3306 / uniswap / root / ''
// InfinityFree example: sqlXXX.infinityfree.com / 3306 / epiz_XXXXX_uniswap / epiz_XXXXX / your_vpanel_password
define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306');
define('DB_NAME', 'uniswap');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

// Base URL Override (Optional - leave commented out for automatic detection)
// define('BASE_URL', 'https://your-subdomain.infinityfreeapp.com');

if (!defined('BASE_URL')) {
    if (php_sapi_name() === 'cli' || empty($_SERVER['HTTP_HOST'])) {
        define('BASE_URL', '');
    } else {
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
            || (strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        $protocol = $isHttps ? 'https://' : 'http://';
        $host = $_SERVER['HTTP_HOST'];

        $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
        $scriptDir = rtrim($scriptDir, '/');
        $appSubdirs = ['auth', 'student', 'products', 'chat', 'orders', 'admin', 'api', 'database', 'config', 'includes'];
        $lastSegment = basename($scriptDir);
        $basePath = in_array($lastSegment, $appSubdirs, true)
            ? rtrim(str_replace('\\', '/', dirname($scriptDir)), '/')
            : $scriptDir;

        if ($basePath === '/' || $basePath === '.') {
            $basePath = '';
        }

        define('BASE_URL', $protocol . $host . $basePath);
    }
}

// =========================================================================
// 2. APPLICATION META & INTEGRATIONS
// =========================================================================

define('APP_NAME', 'UniSwap');
define('APP_TAGLINE', 'Student-to-Student Second-Hand Marketplace');
define('APP_UNIVERSITY', 'JECRC University, Jaipur');
define('APP_VERSION', '1.0.0');

// Mailer / SMTP Settings (used when DEV_MODE is false)
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587);
define('SMTP_USER', 'your_email@gmail.com');
define('SMTP_PASS', 'your_app_password');
define('SMTP_SECURE', 'tls'); // tls or ssl
define('MAIL_FROM_ADDRESS', 'noreply@uniswap.jecrc.ac.in');
define('MAIL_FROM_NAME', 'UniSwap Campus Marketplace');

// Razorpay Test Gateway Keys
define('RAZORPAY_KEY_ID', 'rzp_test_YourKeyIdHere');
define('RAZORPAY_KEY_SECRET', 'YourKeySecretHere');
define('RAZORPAY_CURRENCY', 'INR');

// File Upload Limits & Parameters
define('UPLOAD_MAX_BYTES', 5 * 1024 * 1024); // 5 MB
define('ALLOWED_IMAGE_TYPES', [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp'
]);
define('ALLOWED_PROOF_TYPES', [
    'image/jpeg'      => 'jpg',
    'image/png'       => 'png',
    'application/pdf' => 'pdf'
]);

// Security & Session Constants
define('SESSION_LIFETIME', 86400); // 24 hours
define('MAX_LOGIN_ATTEMPTS', 5);
define('LOGIN_LOCKOUT_MINUTES', 15);
define('OTP_EXPIRY_MINUTES', 10);
define('OTP_MAX_ATTEMPTS', 5);

// Error Reporting Policy: log everything, display errors only in DEV_MODE
error_reporting(E_ALL);
ini_set('log_errors', '1');
ini_set('error_log', __DIR__ . '/../logs/error.log');
ini_set('display_errors', DEV_MODE ? '1' : '0');
