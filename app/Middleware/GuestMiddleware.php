<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;

/**
 * Redirects authenticated users away from login/register screens for their role.
 */
final class GuestMiddleware
{
    public static function handle(string $targetRole = 'customer'): callable
    {
        return static function (Request $request, callable $next) use ($targetRole): void {
            if (Session::isAuthenticated()) {
                $role = Session::role();
                if ($role === 'admin' && $targetRole === 'admin') {
                    Response::redirect('index.php?page=admin/dashboard');
                    return;
                }
                if ($role === 'customer' && $targetRole === 'customer') {
                    Response::redirect('index.php?page=customer/dashboard');
                    return;
                }
            }
            $next($request);
        };
    }
}
