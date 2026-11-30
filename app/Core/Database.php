<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;
use RuntimeException;

/**
 * Reusable PDO database connection factory enforcing prepared statements.
 */
final class Database
{
    private static ?PDO $instance = null;

    public static function connect(array $dbConfig): PDO
    {
        if (self::$instance !== null) {
            return self::$instance;
        }

        $host = $dbConfig['host'] ?? '127.0.0.1';
        $port = (int)($dbConfig['port'] ?? 3306);
        $name = $dbConfig['name'] ?? 'truereward';
        $charset = $dbConfig['charset'] ?? 'utf8mb4';
        $user = $dbConfig['user'] ?? 'root';
        $pass = $dbConfig['pass'] ?? '';

        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $host, $port, $name, $charset);

        try {
            $pdo = new PDO($dsn, $user, $pass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            self::$instance = $pdo;
            return $pdo;
        } catch (PDOException $e) {
            error_log('[TrueReward DB] Connection failed: ' . $e->getMessage());
            throw new RuntimeException('Database service is temporarily unavailable.');
        }
    }

    public static function setInstance(?PDO $pdo): void
    {
        self::$instance = $pdo;
    }
}
