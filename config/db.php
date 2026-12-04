<?php
/**
 * UniSwap - Database Connection Handler (PDO)
 * Strict prepared statements, UTF8mb4, exception mode
 */

require_once __DIR__ . '/config.php';

function get_db(): PDO {
    static $pdo = null;

    if ($pdo === null) {
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            DB_HOST,
            DB_PORT,
            DB_NAME,
            DB_CHARSET
        );

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false
        ];

        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
            $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");
            $pdo->exec("SET time_zone = '+05:30'");
        } catch (PDOException $e) {
            $logMessage = sprintf("[%s] DB Connection Error: %s\n", date('Y-m-d H:i:s'), $e->getMessage());
            @file_put_contents(__DIR__ . '/../logs/error.log', $logMessage, FILE_APPEND);

            if (defined('DEV_MODE') && DEV_MODE) {
                die('<div style="font-family:sans-serif;padding:30px;background:#fff5f5;border-left:5px solid #e53e3e;margin:40px auto;max-width:800px;border-radius:8px;">' .
                    '<h2 style="color:#c53030;margin-top:0;">Database Connection Failed</h2>' .
                    '<p style="color:#4a5568;">Could not connect to MySQL database <strong>' . htmlspecialchars(DB_NAME) . '</strong> at <strong>' . htmlspecialchars(DB_HOST) . '</strong>.</p>' .
                    '<p style="color:#718096;font-size:14px;">Error: ' . htmlspecialchars($e->getMessage()) . '</p>' .
                    '<p style="color:#2b6cb0;font-size:14px;">Make sure your MySQL / MariaDB server in XAMPP is started and <code>database/schema.sql</code> has been imported.</p>' .
                    '</div>');
            } else {
                http_response_code(500);
                die('System is temporarily unavailable. Please try again later.');
            }
        }
    }

    return $pdo;
}

// Make PDO instance directly available as $db variable if required
$db = get_db();
