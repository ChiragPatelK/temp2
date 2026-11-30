<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Models\AuditLogModel;

/**
 * Strictly enforces customer vs. admin role authorization on protected routes.
 */
final class RoleMiddleware
{
    public static function requireRole(string $requiredRole, ?AuditLogModel $audit = null): callable
    {
        return static function (Request $request, callable $next) use ($requiredRole, $audit): void {
            $user = Session::user();
            if ($user === null || ($user['role'] ?? '') !== $requiredRole) {
                if ($audit !== null && $user !== null) {
                    $audit->record(
                        (int)$user['id'],
                        (string)$user['role'],
                        'auth.forbidden_route',
                        'route',
                        null,
                        ['attempted_page' => $request->page(), 'required_role' => $requiredRole],
                        $request->ipHash()
                    );
                }
                $backUrl = ($user !== null && ($user['role'] ?? '') === 'admin')
                    ? 'index.php?page=admin/dashboard'
                    : 'index.php?page=customer/dashboard';
                if ($user === null) {
                    $backUrl = $requiredRole === 'admin' ? 'index.php?page=admin/login' : 'index.php?page=auth/login';
                }
                Response::error(
                    403,
                    'Access Denied',
                    'You do not have permission to access this area.',
                    $backUrl
                );
                return;
            }
            $next($request);
        };
    }
}
