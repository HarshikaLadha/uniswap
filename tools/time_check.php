<?php
/**
 * TEMPORARY DIAGNOSTIC SCRIPT - DELETE AFTER VERIFYING!
 * Confirms PHP and MySQL session timezones and clocks match (Asia/Kolkata, +05:30).
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';

header('Content-Type: text/html; charset=utf-8');

$phpTz   = date_default_timezone_get();
$phpTs   = time();
$phpTime = date('Y-m-d H:i:s', $phpTs);

$db = get_db();
$row = $db->query("
    SELECT NOW() AS mysql_now,
           UTC_TIMESTAMP() AS mysql_utc,
           @@session.time_zone AS session_tz,
           @@global.time_zone AS global_tz
")->fetch();

$mysqlTs = strtotime($row['mysql_now']);
$diffSec = abs($phpTs - $mysqlTs);
$matched = ($diffSec <= 2);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>UniSwap Timezone Diagnostic</title>
    <style>
        body { font-family: system-ui, -apple-system, sans-serif; max-width: 680px; margin: 40px auto; padding: 0 16px; color: #0f172a; }
        .warn { background: #fef2f2; border: 2px solid #ef4444; color: #991b1b; padding: 14px 18px; border-radius: 10px; margin-bottom: 20px; font-weight: 600; }
        .ok   { background: #ecfdf5; border: 1px solid #10b981; color: #065f46; padding: 12px 16px; border-radius: 8px; margin-bottom: 16px; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { text-align: left; padding: 10px 12px; border-bottom: 1px solid #e2e8f0; }
        th { background: #f8fafc; width: 42%; }
        code { background: #f1f5f9; padding: 2px 6px; border-radius: 4px; }
    </style>
</head>
<body>
    <div class="warn">
        SECURITY WARNING: This is a temporary diagnostic page (<code>tools/time_check.php</code>). Delete it immediately after verifying!
    </div>

    <div class="<?= $matched ? 'ok' : 'warn' ?>">
        Status: <strong><?= $matched ? 'MATCHED' : 'MISMATCH' ?></strong> (Clock difference: <?= (int)$diffSec ?>s)
    </div>

    <table>
        <tr><th>PHP Timezone</th><td><code><?= htmlspecialchars($phpTz, ENT_QUOTES, 'UTF-8') ?></code></td></tr>
        <tr><th>PHP Current Time</th><td><code><?= htmlspecialchars($phpTime, ENT_QUOTES, 'UTF-8') ?></code> (epoch: <?= (int)$phpTs ?>)</td></tr>
        <tr><th>MySQL NOW()</th><td><code><?= htmlspecialchars($row['mysql_now'], ENT_QUOTES, 'UTF-8') ?></code></td></tr>
        <tr><th>MySQL UTC_TIMESTAMP()</th><td><code><?= htmlspecialchars($row['mysql_utc'], ENT_QUOTES, 'UTF-8') ?></code></td></tr>
        <tr><th>MySQL @@session.time_zone</th><td><code><?= htmlspecialchars($row['session_tz'], ENT_QUOTES, 'UTF-8') ?></code></td></tr>
        <tr><th>MySQL @@global.time_zone</th><td><code><?= htmlspecialchars($row['global_tz'], ENT_QUOTES, 'UTF-8') ?></code></td></tr>
    </table>
</body>
</html>
