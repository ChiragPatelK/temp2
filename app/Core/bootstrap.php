<?php
declare(strict_types=1);

use App\Core\Env;

if (!defined('TR_BASE_PATH')) {
    define('TR_BASE_PATH', dirname(__DIR__, 2));
}

spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $relative = substr($class, strlen($prefix));
    $path = TR_BASE_PATH . '/app/' . str_replace('\\', '/', $relative) . '.php';
    if (is_file($path)) {
        require_once $path;
    }
});

Env::load(TR_BASE_PATH . '/.env');

if (!function_exists('tr_csrf_field')) {
    function tr_csrf_field(): string
    {
        $token = htmlspecialchars(\App\Core\Session::csrfToken(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return '<input type="hidden" name="_csrf_token" value="' . $token . '">';
    }
}

if (!function_exists('tr_old')) {
    function tr_old(string $key, string $default = ''): string
    {
        return \App\Core\Session::old($key, $default);
    }
}

return require TR_BASE_PATH . '/config/app.php';
