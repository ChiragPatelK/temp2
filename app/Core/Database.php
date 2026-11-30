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

        $host = trim((string)($dbConfig['host'] ?? ''));
        $port = (int)($dbConfig['port'] ?? 3306);
        $name = trim((string)($dbConfig['name'] ?? ''));
        $charset = trim((string)($dbConfig['charset'] ?? 'utf8mb4'));
        $user = trim((string)($dbConfig['user'] ?? ''));
        $pass = (string)($dbConfig['pass'] ?? '');

        $missing = [];
        if ($host === '') {
            $missing[] = 'DB_HOST';
        }
        if ($port <= 0) {
            $missing[] = 'DB_PORT';
        }
        if ($name === '') {
            $missing[] = 'DB_NAME';
        }
        if ($user === '') {
            $missing[] = 'DB_USER';
        }
        if ($charset === '') {
            $charset = 'utf8mb4';
        }
        if ($missing !== []) {
            $message = 'Database configuration is incomplete: missing or invalid ' . implode(', ', $missing) . '.';
            error_log('[TrueReward DB] ' . $message);
            throw new \RuntimeException($message);
        }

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
