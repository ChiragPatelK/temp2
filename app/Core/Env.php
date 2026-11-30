<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Lightweight .env file loader (no external dependencies required).
 */
final class Env
{
    private static array $vars = [];
    private static bool $loaded = false;

    public static function load(string $envPath): void
    {
        if (self::$loaded) {
            return;
        }
        self::$loaded = true;

        if (!is_file($envPath) || !is_readable($envPath)) {
            return;
        }

        $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return;
        }

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }
            $pos = strpos($trimmed, '=');
            if ($pos === false) {
                continue;
            }
            $key = trim(substr($trimmed, 0, $pos));
            $val = trim(substr($trimmed, $pos + 1));

            if ($key === '') {
                continue;
            }

            if (
                (str_starts_with($val, '"') && str_ends_with($val, '"')) ||
                (str_starts_with($val, "'") && str_ends_with($val, "'"))
            ) {
                $val = substr($val, 1, -1);
            }

            self::$vars[$key] = $val;
        }
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        if (array_key_exists($key, self::$vars)) {
            return self::$vars[$key];
        }
        $serverVal = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);
        if ($serverVal !== false && $serverVal !== null && $serverVal !== '') {
            return (string)$serverVal;
        }
        return $default;
    }

    public static function getInt(string $key, int $default): int
    {
        $val = self::get($key);
        if ($val === null || !is_numeric($val)) {
            return $default;
        }
        return (int)$val;
    }

    public static function getBool(string $key, bool $default): bool
    {
        $val = self::get($key);
        if ($val === null) {
            return $default;
        }
        return in_array(strtolower($val), ['1', 'true', 'yes', 'on'], true);
    }

    public static function resetForTests(): void
    {
        self::$vars = [];
        self::$loaded = false;
    }
}
