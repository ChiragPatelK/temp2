<?php
declare(strict_types=1);

namespace App\Core;

/**
 * HTTP response & safe error rendering helper.
 */
final class Response
{
    public static function sendSecurityHeaders(): void
    {
        if (!headers_sent()) {
            header('X-Content-Type-Options: nosniff');
            header('X-Frame-Options: SAMEORIGIN');
            header('Referrer-Policy: strict-origin-when-cross-origin');
            header('Permissions-Policy: camera=(self), geolocation=()');
        }
    }

    public static function csvCell(string $value): string
    {
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $value;
        }
        return $value;
    }

    public static function redirect(string $url, int $status = 302): void
    {
        if (!headers_sent()) {
            header('Location: ' . $url, true, $status);
        }
    }

    public static function error(int $statusCode, string $title, string $message, string $backUrl = 'index.php?page=auth/login'): void
    {
        if (!headers_sent()) {
            http_response_code($statusCode);
        }

        $safeTitle = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeMsg = htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeBack = htmlspecialchars($backUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        echo <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>{$safeTitle} — TrueReward</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="assets/css/truereward.css" rel="stylesheet">
</head>
<body class="bg-tr-page">
  <main class="tr-auth-shell">
    <section class="tr-auth-card tr-card p-4 text-center" role="alert">
      <div class="tr-badge tr-badge-danger mb-3">HTTP {$statusCode}</div>
      <h1 class="h4 fw-bold mb-2">{$safeTitle}</h1>
      <p class="small text-tr-muted mb-4">{$safeMsg}</p>
      <a href="{$safeBack}" class="btn btn-tr-primary w-100">Return</a>
    </section>
  </main>
</body>
</html>
HTML;
    }
}
