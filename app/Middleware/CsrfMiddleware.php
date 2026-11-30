<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;

/**
 * Validates CSRF token on all state-changing POST requests.
 */
final class CsrfMiddleware
{
    public static function verify(): callable
    {
        return static function (Request $request, callable $next): void {
            if ($request->method() === 'POST') {
                $token = $request->post('_csrf_token');
                if (!Session::verifyCsrfToken($token)) {
                    $fallback = Session::role() === 'admin' ? 'index.php?page=admin/dashboard' : 'index.php?page=auth/login';
                    Response::error(
                        403,
                        'Invalid Security Token',
                        'Your form security token is missing or expired. Please go back, refresh the page, and try again.',
                        $fallback
                    );
                    return;
                }
            }
            $next($request);
        };
    }
}
