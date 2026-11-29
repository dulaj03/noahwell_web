<?php
/**
 * NOAHVELLE Dual Database Connection Manager
 * Manages connections to:
 * 1. noahvellepandan_pos (POS Catalog, Products, Variations, Inventory)
 * 2. noahvelle_web       (Web Customers, Orders, Reviews, Newsletter)
 */

require_once __DIR__ . '/config.php';

class Database {
    private static ?PDO $posConnection = null;
    private static ?PDO $webConnection = null;

    /**
     * Create or return the PDO connection for a specific database name
     */
    private static function connect(string $dbName): PDO {
        $host = DB_HOST;
        $primaryUser = DB_USER;
        $primaryPass = DB_PASS;

        // Try primary credentials first
        try {
            $dsn = "mysql:host={$host};dbname={$dbName};charset=utf8mb4";
            $pdo = new PDO($dsn, $primaryUser, $primaryPass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            $pdo->exec("SET time_zone = '+05:30'");
            return $pdo;
        } catch (PDOException $e) {
            // Secondary credentials fallback (e.g. POS user)
            $fallbackUser = 'noahvellepandan_pandanlabs';
            $fallbackPass = 'Pandan@2025';

            try {
                $dsn = "mysql:host={$host};dbname={$dbName};charset=utf8mb4";
                $pdo = new PDO($dsn, $fallbackUser, $fallbackPass, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]);
                $pdo->exec("SET time_zone = '+05:30'");
                return $pdo;
            } catch (PDOException $fallbackException) {
                error_log("Database connection failure for [{$dbName}]: " . $e->getMessage());
                throw new Exception("Unable to connect to database [{$dbName}]: " . $e->getMessage());
            }
        }
    }

    /**
     * Get connection to the POS Database (noahvellepandan_pos)
     */
    public static function getPosConnection(): PDO {
        if (self::$posConnection === null) {
            self::$posConnection = self::connect(DB_POS_NAME);
        }
        return self::$posConnection;
    }

    /**
     * Get connection to the Web Database (noahvelle_web)
     */
    public static function getWebConnection(): PDO {
        if (self::$webConnection === null) {
            self::$webConnection = self::connect(DB_WEB_NAME);
        }
        return self::$webConnection;
    }

    /**
     * Default alias: connects to the Web database
     */
    public static function getConnection(): PDO {
        return self::getWebConnection();
    }
}
