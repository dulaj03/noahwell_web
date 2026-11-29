<?php
/**
 * Run database migrations for noahvelle_web
 */
require_once __DIR__ . '/../config/config.php';

try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";charset=utf8mb4",
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
        ]
    );

    // Ensure database exists
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `" . DB_WEB_NAME . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE `" . DB_WEB_NAME . "`");
    echo "Using database: " . DB_WEB_NAME . "\n";

    $sql = file_get_contents(__DIR__ . '/schema_web.sql');
    $pdo->exec($sql);
    echo "Schema successfully executed!\n";

    // Verify created tables
    $stmt = $pdo->query("SHOW TABLES FROM `" . DB_WEB_NAME . "`");
    $tables = $stmt->fetchAll(PDO::FETCH_COLUMN);
    echo "Created tables in " . DB_WEB_NAME . ":\n";
    foreach ($tables as $t) {
        echo "  - $t\n";
    }

} catch (Exception $e) {
    echo "Migration Failed: " . $e->getMessage() . "\n";
    exit(1);
}
