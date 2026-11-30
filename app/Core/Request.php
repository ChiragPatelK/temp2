<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Encapsulates incoming HTTP request metadata, query/post parameters, and hashed IP.
 */
final class Request
{
    private string $method;
    private string $page;
    private array $get;
    private array $post;
    private string $ipAddress;
    private string $ipHashKey;

    public function __construct(
        string $method,
        string $page,
        array $get,
        array $post,
        string $ipAddress,
        string $ipHashKey
    ) {
        $this->method = strtoupper($method);
        $this->page = $page;
        $this->get = $get;
        $this->post = $post;
        $this->ipAddress = $ipAddress;
        $this->ipHashKey = $ipHashKey;
    }

    public static function fromGlobals(string $ipHashKey): self
    {
        $page = trim((string)($_GET['page'] ?? ''));
        if ($page === '') {
            $uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
            $scriptDir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
            if ($scriptDir !== '' && str_starts_with($uriPath, $scriptDir)) {
                $uriPath = substr($uriPath, strlen($scriptDir));
            }
            $page = trim($uriPath, '/');
        }
        if ($page === '' || $page === 'index.php') {
            $page = 'auth/login';
        }

        return new self(
            (string)($_SERVER['REQUEST_METHOD'] ?? 'GET'),
            $page,
            $_GET,
            $_POST,
            (string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'),
            $ipHashKey
        );
    }

    public function method(): string
    {
        return $this->method;
    }

    public function page(): string
    {
        return $this->page;
    }

    public function query(string $key, ?string $default = null): ?string
    {
        return isset($this->get[$key]) ? (string)$this->get[$key] : $default;
    }

    public function post(string $key, string $default = ''): string
    {
        return isset($this->post[$key]) ? trim((string)$this->post[$key]) : $default;
    }

    public function allPost(): array
    {
        return $this->post;
    }

    public function ipHash(): string
    {
        $key = $this->ipHashKey !== '' ? $this->ipHashKey : 'truereward-local-fallback-ip-key';
        return hash_hmac('sha256', $this->ipAddress, $key);
    }
}
