<?php
/**
 * UniSwap - Authorized Secure File Server
 * Safely streams sensitive documents (Student ID Cards, Purchase Invoices)
 * Enforces strict role and ownership authentication checks
 */

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

require_login();

$type = $_GET['type'] ?? '';
$id = (int)($_GET['id'] ?? 0);

if (!$id || !in_array($type, ['id_card', 'proof'], true)) {
    http_response_code(400);
    die('Bad request: Missing or invalid document parameters.');
}

$currentUser = current_user();
$isAdmin = is_admin();
$db = get_db();

$filePath = null;

if ($type === 'id_card') {
    $stmt = $db->prepare("SELECT user_id, id_card_image FROM student_verifications WHERE id = ? LIMIT 1");
    $stmt->execute([$id]);
    $doc = $stmt->fetch();

    if (!$doc) {
        http_response_code(404);
        die('Document record not found.');
    }

    // Access permitted only to the owner student or administrator
    if (!$isAdmin && (int)$doc['user_id'] !== (int)$currentUser['id']) {
        http_response_code(403);
        die('Access denied: You do not have permission to view this student ID card.');
    }

    $filePath = __DIR__ . '/' . $doc['id_card_image'];
} elseif ($type === 'proof') {
    $stmt = $db->prepare("
        SELECT p.file_path, pr.seller_id
        FROM purchase_proofs p
        JOIN products pr ON p.product_id = pr.id
        WHERE p.id = ?
        LIMIT 1
    ");
    $stmt->execute([$id]);
    $doc = $stmt->fetch();

    if (!$doc) {
        http_response_code(404);
        die('Purchase proof document not found.');
    }

    // Access permitted to product seller or admin
    if (!$isAdmin && (int)$doc['seller_id'] !== (int)$currentUser['id']) {
        http_response_code(403);
        die('Access denied: You do not have permission to view this purchase proof.');
    }

    $filePath = __DIR__ . '/' . $doc['file_path'];
}

$allowedRoot = realpath(__DIR__ . '/uploads/' . ($type === 'id_card' ? 'id_cards' : 'proofs'));
$resolvedFile = $filePath ? realpath($filePath) : false;

if (!$allowedRoot || !$resolvedFile || !str_starts_with($resolvedFile, $allowedRoot . DIRECTORY_SEPARATOR) || !is_file($resolvedFile)) {
    http_response_code(404);
    die('The requested file does not exist on disk.');
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mimeType = $finfo->file($resolvedFile) ?: 'application/octet-stream';

header('Content-Type: ' . $mimeType);
header('Content-Length: ' . filesize($resolvedFile));
header('Content-Disposition: inline; filename="' . basename($resolvedFile) . '"');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; img-src 'self'; object-src 'self'");
header('Cache-Control: private, max-age=3600');

readfile($resolvedFile);
exit;
