<?php
declare(strict_types=1);

use App\Core\Env;

return [
    'app' => [
        'name' => Env::get('APP_NAME', 'TrueReward'),
        'env' => Env::get('APP_ENV', 'local'),
        'debug' => Env::getBool('APP_DEBUG', false),
        'url' => Env::get('APP_URL', 'http://localhost/TrueReward/public'),
        'ip_hash_key' => Env::get('APP_IP_HASH_KEY', ''),
    ],
    'db' => [
        'host' => Env::get('DB_HOST', '127.0.0.1'),
        'port' => Env::getInt('DB_PORT', 3306),
        'name' => Env::get('DB_NAME', 'truereward'),
        'user' => Env::get('DB_USER', 'root'),
        'pass' => Env::get('DB_PASS', ''),
        'charset' => Env::get('DB_CHARSET', 'utf8mb4'),
    ],
    'session' => [
        'app_env' => Env::get('APP_ENV', 'local'),
        'name' => Env::get('SESSION_NAME', 'truereward_sid'),
        'lifetime_seconds' => Env::getInt('SESSION_LIFETIME_SECONDS', 3600),
        'cookie_secure' => Env::getBool('SESSION_COOKIE_SECURE', false),
        'cookie_samesite' => Env::get('SESSION_COOKIE_SAMESITE', 'Lax'),
    ],
    'security' => [
        'login_max_attempts' => Env::getInt('LOGIN_MAX_ATTEMPTS', 5),
        'login_lockout_seconds' => Env::getInt('LOGIN_LOCKOUT_SECONDS', 900),
        'admin_setup_token' => Env::get('ADMIN_SETUP_TOKEN', ''),
    ],
];
