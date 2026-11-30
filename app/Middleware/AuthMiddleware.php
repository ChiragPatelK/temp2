<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;

/**
 * Requires an authenticated session before accessing protected routes.
 */
final class AuthMiddleware
{
    public static function handle(string $loginPage = 'auth/login'): callable
    {
        return static function (Request $request, callable $next) use ($loginPage): void {
            if (!Session::isAuthenticated()) {
                Session::flash('error', 'Please sign in to access this page.');
                Response::redirect('index.php?page=' . str_replace('%2F', '/', rawurlencode($loginPage)));
                return;
            }
            $next($request);
        };
    }
}
