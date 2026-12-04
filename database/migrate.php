<?php
/**
 * UniSwap - Database Migrator & Seed Importer
 */

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('Forbidden: CLI execution only.');
}

$host = '127.0.0.1';
$port = '3306';
$user = 'root';
$pass = '';
$dbName = 'uniswap';

echo "Attempting to connect to MySQL server at {$host}:{$port}...\n";

try {
    // Connect without database name first
    $pdo = new PDO("mysql:host={$host};port={$port};charset=utf8mb4", $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
    ]);
    echo "Connected to MySQL successfully.\n";

    // Create database if not exists
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;");
    echo "Database `{$dbName}` ensured.\n";

    // Reconnect to uniswap database
    $pdo = new PDO("mysql:host={$host};port={$port};dbname={$dbName};charset=utf8mb4", $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
    ]);

    // Import schema.sql
    echo "Importing schema.sql...\n";
    $schemaSql = file_get_contents(__DIR__ . '/schema.sql');
    $pdo->exec($schemaSql);
    echo "schema.sql executed successfully.\n";

    // Import seed.sql
    echo "Importing seed.sql...\n";
    $seedSql = file_get_contents(__DIR__ . '/seed.sql');
    $pdo->exec($seedSql);
    echo "seed.sql executed successfully.\n";

    // Verify row counts
    $tables = ['users', 'categories', 'products', 'product_images', 'purchase_proofs', 'product_history', 'orders', 'reviews'];
    foreach ($tables as $t) {
        $count = $pdo->query("SELECT COUNT(*) FROM `{$t}`")->fetchColumn();
        echo "Table `{$t}`: {$count} rows.\n";
    }

    echo "\nDatabase migration and seed completed successfully!\n";

} catch (Exception $e) {
    echo "Database Migration Error: " . $e->getMessage() . "\n";
    exit(1);
}
