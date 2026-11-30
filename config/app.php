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
        'claim_max_attempts_per_user_15m' => Env::getInt('CLAIM_MAX_ATTEMPTS_PER_USER_15M', 15),
        'claim_max_invalid_per_user_15m' => Env::getInt('CLAIM_MAX_INVALID_PER_USER_15M', 5),
        'claim_max_attempts_per_ip_15m' => Env::getInt('CLAIM_MAX_ATTEMPTS_PER_IP_15M', 30),
        'velocity_flag_claims_per_hour' => Env::getInt('VELOCITY_FLAG_CLAIMS_PER_HOUR', 10),
        'admin_setup_token' => Env::get('ADMIN_SETUP_TOKEN', ''),
    ],
    'crypto' => [
        'code_hmac_key' => Env::get('CODE_HMAC_KEY', ''),
        'code_encryption_key' => Env::get('CODE_ENCRYPTION_KEY', ''),
        'code_key_version' => Env::getInt('CODE_KEY_VERSION', 1),
    ],
    'loyalty' => [
        'campaign_stacking_enabled' => Env::getBool('CAMPAIGN_STACKING_ENABLED', false),
        'points_expiry_days' => max(0, Env::getInt('POINTS_EXPIRY_DAYS', 0)),
        'points_expiry_warning_days' => max(1, Env::getInt('POINTS_EXPIRY_WARNING_DAYS', 30)),
    ],
];
