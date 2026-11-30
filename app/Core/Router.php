<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Maps HTTP method + page route to middleware pipeline and controller handler.
 */
final class Router
{
    /** @var array<string, array<string, array{handler: callable, middleware: array}>> */
    private array $routes = [
        'GET' => [],
        'POST' => [],
    ];

    public function get(string $page, callable $handler, array $middleware = []): void
    {
        $this->routes['GET'][$page] = [
            'handler' => $handler,
            'middleware' => $middleware,
        ];
    }

    public function post(string $page, callable $handler, array $middleware = []): void
    {
        $this->routes['POST'][$page] = [
            'handler' => $handler,
            'middleware' => $middleware,
        ];
    }

    public function dispatch(Request $request): void
    {
        $method = $request->method();
        $page = $request->page();

        if (!isset($this->routes[$method][$page])) {
            $fallbackUrl = Session::role() === 'admin'
                ? 'index.php?page=admin/dashboard'
                : (Session::role() === 'customer' ? 'index.php?page=customer/dashboard' : 'index.php?page=auth/login');
            Response::error(404, 'Page Not Found', 'The requested TrueReward route does not exist.', $fallbackUrl);
            return;
        }

        $route = $this->routes[$method][$page];
        $handler = $route['handler'];
        $pipeline = array_reverse($route['middleware']);

        $next = static function (Request $req) use ($handler): void {
            $handler($req);
        };

        foreach ($pipeline as $middleware) {
            $currentNext = $next;
            $next = static function (Request $req) use ($middleware, $currentNext): void {
                $middleware($req, $currentNext);
            };
        }

        $next($request);
    }
}
