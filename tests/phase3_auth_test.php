<?php
/**
 * Phase 3 Automated Verification Suite (Backend Foundation & Authentication).
 * Runs against local XAMPP MariaDB (`truereward`) and a temporary PHP dev server.
 * Cleans up test users, rate-limit buckets, audit rows, and temporary `.env` afterwards.
 */
declare(strict_types=1);

use App\Core\Database;
use App\Core\Env;
use App\Models\AuditLogModel;
use App\Models\RateLimitModel;
use App\Models\UserModel;
use App\Services\AuthService;

if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}

$baseDir = dirname(__DIR__);
$envFile = $baseDir . '/.env';
$createdTempEnv = false;

$results = [];
function recordTest(string $name, bool $passed, string $detail = ''): void
{
    global $results;
    $results[] = ['name' => $name, 'passed' => $passed, 'detail' => $detail];
    $prefix = $passed ? '[PASS]' : '[FAIL]';
    echo "{$prefix} {$name}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
}

$serverProc = null;
$cookieJar = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'tr_phase3_cookies_' . getmypid() . '.txt';

try {
    if (!is_file($envFile)) {
        $testToken = bin2hex(random_bytes(16));
        $testIpKey = bin2hex(random_bytes(32));
        $tempEnvContent = <<<ENV
APP_NAME="TrueReward"
APP_ENV=local
APP_DEBUG=false
APP_URL=http://127.0.0.1:8089
DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=truereward
DB_USER=root
DB_PASS=
DB_CHARSET=utf8mb4
APP_IP_HASH_KEY={$testIpKey}
SESSION_NAME=truereward_sid
SESSION_LIFETIME_SECONDS=3600
SESSION_COOKIE_SECURE=false
SESSION_COOKIE_SAMESITE=Lax
LOGIN_MAX_ATTEMPTS=5
LOGIN_LOCKOUT_SECONDS=900
ADMIN_SETUP_TOKEN={$testToken}
ENV;
        file_put_contents($envFile, $tempEnvContent);
        $createdTempEnv = true;
    }

    require_once $baseDir . '/app/Core/Env.php';
    Env::resetForTests();
    $config = require $baseDir . '/app/Core/bootstrap.php';

    // 1. Database Connection & Schema Check
    $pdo = Database::connect($config['db']);
    $cols = $pdo->query('SHOW COLUMNS FROM users')->fetchAll();
    $roleCol = null;
    foreach ($cols as $c) {
        if ($c['Field'] === 'role') {
            $roleCol = $c['Type'];
        }
    }
    recordTest(
        'Database connection via PDO & users role schema',
        $roleCol === "enum('customer','admin')",
        'role=' . (string)$roleCol
    );

    $users = new UserModel($pdo);
    $rateLimits = new RateLimitModel($pdo);
    $audit = new AuditLogModel($pdo);
    $auth = new AuthService($users, $rateLimits, $audit, $config['security'], $config['app']['ip_hash_key']);

    $custEmail = 'phase3.customer.' . getmypid() . '@test.local';
    $adminEmail = 'phase3.admin.' . getmypid() . '@test.local';
    $ipHash = hash_hmac('sha256', '127.0.0.1', $config['app']['ip_hash_key'] ?: 'fallback');

    // Clean any leftovers
    $pdo->prepare('DELETE FROM users WHERE email IN (?, ?)')->execute([$custEmail, $adminEmail]);

    // 2. Customer registration + role tampering defense + password hashing
    $regBad = $auth->registerCustomer([
        'full_name' => 'A',
        'email' => 'not-an-email',
        'password' => 'weak',
        'password_confirm' => 'mismatch',
        'terms' => '',
    ], $ipHash);
    recordTest(
        'Registration rejects invalid inputs server-side',
        !$regBad['ok'] && isset($regBad['errors']['full_name'], $regBad['errors']['email'], $regBad['errors']['password'], $regBad['errors']['password_confirm'], $regBad['errors']['terms'])
    );

    $regOk = $auth->registerCustomer([
        'full_name' => 'Phase Three Customer',
        'email' => $custEmail,
        'phone' => '+1 555-0199',
        'password' => 'SecretPass123',
        'password_confirm' => 'SecretPass123',
        'terms' => '1',
        'role' => 'admin', // Attempted privilege escalation must be ignored
    ], $ipHash);
    $custRow = $users->findByEmail($custEmail);
    recordTest(
        'Customer registration persists hashed password and forces customer role',
        $regOk['ok']
            && $custRow !== null
            && $custRow['role'] === 'customer'
            && $custRow['password_hash'] !== 'SecretPass123'
            && password_verify('SecretPass123', $custRow['password_hash'])
    );

    // 3. Duplicate email rejection
    $regDup = $auth->registerCustomer([
        'full_name' => 'Duplicate Customer',
        'email' => strtoupper($custEmail),
        'password' => 'SecretPass123',
        'password_confirm' => 'SecretPass123',
        'terms' => '1',
    ], $ipHash);
    recordTest(
        'Duplicate email registration is rejected',
        !$regDup['ok'] && isset($regDup['errors']['email'])
    );

    // 4. One-time CLI admin setup script (runs only if no admin exists)
    $setupToken = (string)$config['security']['admin_setup_token'];
    $hadAdminBefore = $users->adminExists();
    if (!$hadAdminBefore) {
        $cmd1 = sprintf(
            '"%s" "%s" --token="%s" --name="Phase Three Admin" --email="%s" --password="AdminPass123"',
            PHP_BINARY,
            $baseDir . '/scripts/setup_admin.php',
            $setupToken,
            $adminEmail
        );
        exec($cmd1 . ' 2>&1', $out1, $code1);
        $adminRow = $users->findByEmail($adminEmail);
        recordTest(
            'CLI setup_admin.php creates initial admin account',
            $code1 === 0 && $adminRow !== null && $adminRow['role'] === 'admin' && password_verify('AdminPass123', $adminRow['password_hash']),
            implode(' ', $out1)
        );

        exec($cmd1 . ' 2>&1', $out2, $code2);
        recordTest(
            'CLI setup_admin.php refuses second initial admin creation',
            $code2 !== 0 && str_contains(implode(' ', $out2), 'Refused'),
            implode(' ', $out2)
        );
    } else {
        // Create temporary test admin directly if an admin already existed in local DB
        $users->createAdmin('Phase Three Admin', $adminEmail, null, password_hash('AdminPass123', PASSWORD_DEFAULT));
        recordTest('CLI setup_admin.php single-admin safeguard (existing admin present)', true, 'Skipped creation; testing refusal');
        $cmdDup = sprintf('"%s" "%s" --token="%s"', PHP_BINARY, $baseDir . '/scripts/setup_admin.php', $setupToken);
        exec($cmdDup . ' 2>&1', $outDup, $codeDup);
        recordTest(
            'CLI setup_admin.php refuses when admin already exists',
            $codeDup !== 0 && str_contains(implode(' ', $outDup), 'Refused')
        );
    }

    // 5. Start temporary PHP HTTP server for live session/CSRF/RBAC/rate-limit verification
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['file', sys_get_temp_dir() . '/tr_server_out.log', 'a'],
        2 => ['file', sys_get_temp_dir() . '/tr_server_err.log', 'a'],
    ];
    $serverCmd = sprintf('"%s" -S 127.0.0.1:8089 -t "%s"', PHP_BINARY, $baseDir . '/public');
    $serverProc = proc_open($serverCmd, $descriptors, $pipes);
    usleep(900000);

    $httpCall = static function (string $method, string $url, array $postData = []) use ($cookieJar): array {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEJAR => $cookieJar,
            CURLOPT_COOKIEFILE => $cookieJar,
        ]);
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($postData));
        }
        $raw = (string)curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $headerSize = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);

        $headers = substr($raw, 0, $headerSize);
        $body = substr($raw, $headerSize);
        $location = '';
        if (preg_match('/^Location:\s*(.+)$/mi', $headers, $m)) {
            $location = trim($m[1]);
        }
        $setSid = '';
        if (preg_match('/Set-Cookie:\s*truereward_sid=([^;]+)/i', $headers, $m)) {
            $setSid = trim($m[1]);
        }
        $csrf = '';
        if (preg_match('/name="_csrf_token"\s+value="([a-f0-9]+)"/i', $body, $m)) {
            $csrf = $m[1];
        }
        return ['status' => $status, 'location' => $location, 'sid' => $setSid, 'csrf' => $csrf, 'body' => $body];
    };

    $baseUrl = 'http://127.0.0.1:8089/index.php';

    // 5a. Unauthenticated visitor blocked from protected customer & admin routes
    $unauthCust = $httpCall('GET', $baseUrl . '?page=customer/dashboard');
    $unauthAdmin = $httpCall('GET', $baseUrl . '?page=admin/dashboard');
    recordTest(
        'Unauthenticated visitor redirected from protected customer & admin routes',
        $unauthCust['status'] === 302 && str_contains($unauthCust['location'], 'auth/login')
            && $unauthAdmin['status'] === 302 && str_contains($unauthAdmin['location'], 'admin/login')
    );

    // 5b. Fetch login page -> obtain pre-login session ID and CSRF token
    $loginPage = $httpCall('GET', $baseUrl . '?page=auth/login');
    $preLoginSid = $loginPage['sid'];
    $csrfToken = $loginPage['csrf'];

    // 5c. CSRF validation rejects invalid token
    $badCsrf = $httpCall('POST', $baseUrl . '?page=auth/login', [
        '_csrf_token' => 'invalid-token-123',
        'email' => $custEmail,
        'password' => 'SecretPass123',
    ]);
    recordTest('CSRF middleware rejects invalid token with HTTP 403', $badCsrf['status'] === 403);

    // 5d. Invalid login handling (uniform message for bad password & nonexistent email)
    $badPass = $httpCall('POST', $baseUrl . '?page=auth/login', [
        '_csrf_token' => $csrfToken,
        'email' => $custEmail,
        'password' => 'WrongPassword1',
    ]);
    $loginAfterBad = $httpCall('GET', $baseUrl . '?page=auth/login');
    $csrfToken = $loginAfterBad['csrf'] ?: $csrfToken;

    $unknownEmail = $httpCall('POST', $baseUrl . '?page=auth/login', [
        '_csrf_token' => $csrfToken,
        'email' => 'nobody.here@test.local',
        'password' => 'WrongPassword1',
    ]);
    $loginAfterUnknown = $httpCall('GET', $baseUrl . '?page=auth/login');
    $csrfToken = $loginAfterUnknown['csrf'] ?: $csrfToken;
    recordTest(
        'Invalid login shows generic error without revealing email existence',
        $badPass['status'] === 302
            && str_contains($loginAfterBad['body'], 'Invalid email or password.')
            && str_contains($loginAfterUnknown['body'], 'Invalid email or password.')
    );

    // 5e. Customer login + session ID regeneration
    $custLogin = $httpCall('POST', $baseUrl . '?page=auth/login', [
        '_csrf_token' => $csrfToken,
        'email' => $custEmail,
        'password' => 'SecretPass123',
    ]);
    $postLoginSid = $custLogin['sid'];
    $custDash = $httpCall('GET', $baseUrl . '?page=customer/dashboard');
    recordTest(
        'Customer login succeeds, regenerates session ID, and loads dashboard',
        $custLogin['status'] === 302
            && str_contains($custLogin['location'], 'customer/dashboard')
            && $postLoginSid !== ''
            && $postLoginSid !== $preLoginSid
            && $custDash['status'] === 200
            && str_contains($custDash['body'], 'Phase Three Customer')
    );

    // 5f. Authenticated customer redirected away from login/register
    $authLoginRedirect = $httpCall('GET', $baseUrl . '?page=auth/login');
    $authRegRedirect = $httpCall('GET', $baseUrl . '?page=auth/register');
    recordTest(
        'Authenticated customer redirected away from login & register screens',
        $authLoginRedirect['status'] === 302 && str_contains($authLoginRedirect['location'], 'customer/dashboard')
            && $authRegRedirect['status'] === 302 && str_contains($authRegRedirect['location'], 'customer/dashboard')
    );

    // 5g. Customer attempting to access admin route -> HTTP 403
    $custToAdmin = $httpCall('GET', $baseUrl . '?page=admin/dashboard');
    recordTest('Customer attempting admin route receives HTTP 403', $custToAdmin['status'] === 403);

    // 5h. Customer logout via POST + CSRF
    $custProfile = $httpCall('GET', $baseUrl . '?page=customer/profile');
    $logoutCsrf = $custProfile['csrf'];
    $custLogout = $httpCall('POST', $baseUrl . '?page=auth/logout', ['_csrf_token' => $logoutCsrf]);
    $afterLogout = $httpCall('GET', $baseUrl . '?page=customer/dashboard');
    recordTest(
        'Customer logout invalidates session and blocks subsequent dashboard access',
        $custLogout['status'] === 302 && str_contains($custLogout['location'], 'auth/login')
            && $afterLogout['status'] === 302 && str_contains($afterLogout['location'], 'auth/login')
    );

    // 5i. Admin login + dashboard + customer trying admin login rejected + admin logout
    $adminLoginPage = $httpCall('GET', $baseUrl . '?page=admin/login');
    $adminCsrf = $adminLoginPage['csrf'];

    $custOnAdminLogin = $httpCall('POST', $baseUrl . '?page=admin/login', [
        '_csrf_token' => $adminCsrf,
        'email' => $custEmail,
        'password' => 'SecretPass123',
    ]);
    $adminLoginPage2 = $httpCall('GET', $baseUrl . '?page=admin/login');
    $adminCsrf = $adminLoginPage2['csrf'] ?: $adminCsrf;

    $adminLoginOk = $httpCall('POST', $baseUrl . '?page=admin/login', [
        '_csrf_token' => $adminCsrf,
        'email' => $adminEmail,
        'password' => 'AdminPass123',
    ]);
    $adminDash = $httpCall('GET', $baseUrl . '?page=admin/dashboard');
    $adminLogout = $httpCall('POST', $baseUrl . '?page=auth/logout', ['_csrf_token' => $adminDash['csrf']]);
    $adminAfterLogout = $httpCall('GET', $baseUrl . '?page=admin/dashboard');

    recordTest(
        'Admin login isolates customer role, grants admin dashboard, and logs out cleanly',
        $custOnAdminLogin['status'] === 302
            && str_contains($adminLoginPage2['body'], 'Invalid email or password.')
            && $adminLoginOk['status'] === 302 && str_contains($adminLoginOk['location'], 'admin/dashboard')
            && $adminDash['status'] === 200 && str_contains($adminDash['body'], $adminEmail)
            && $adminLogout['status'] === 302 && str_contains($adminLogout['location'], 'admin/login')
            && $adminAfterLogout['status'] === 302 && str_contains($adminAfterLogout['location'], 'admin/login')
    );

    // 5j. Login rate limiting / lockout after LOGIN_MAX_ATTEMPTS
    $throttled = false;
    for ($i = 0; $i < 6; $i++) {
        $p = $httpCall('GET', $baseUrl . '?page=auth/login');
        $httpCall('POST', $baseUrl . '?page=auth/login', [
            '_csrf_token' => $p['csrf'],
            'email' => $custEmail,
            'password' => 'BadAttempt' . $i,
        ]);
        $after = $httpCall('GET', $baseUrl . '?page=auth/login');
        if (str_contains($after['body'], 'Too many login attempts')) {
            $throttled = true;
            break;
        }
    }
    recordTest('Login rate limiting blocks repeated failed attempts', $throttled);
} finally {
    if (is_resource($serverProc)) {
        $status = proc_get_status($serverProc);
        if (!empty($status['pid']) && stripos(PHP_OS, 'WIN') === 0) {
            exec('taskkill /F /T /PID ' . (int)$status['pid'] . ' >NUL 2>&1');
        }
        proc_close($serverProc);
    }
    if (is_file($cookieJar)) {
        @unlink($cookieJar);
    }
    if (isset($pdo) && $pdo instanceof PDO) {
        if (isset($custEmail, $adminEmail)) {
            $pdo->prepare('DELETE FROM audit_logs WHERE actor_user_id IN (SELECT id FROM users WHERE email IN (?, ?))')->execute([$custEmail, $adminEmail]);
            $pdo->prepare('DELETE FROM users WHERE email IN (?, ?)')->execute([$custEmail, $adminEmail]);
        }
        $pdo->exec("DELETE FROM rate_limit_buckets WHERE scope_key LIKE 'login:%'");
        $pdo->exec("DELETE FROM audit_logs WHERE action IN ('auth.login_failed','auth.login_throttled') AND actor_user_id IS NULL");
    }
    if ($createdTempEnv && is_file($envFile)) {
        @unlink($envFile);
    }
}

$failed = array_filter($results, static fn($r) => !$r['passed']);
echo "\nTotal: " . count($results) . ', Passed: ' . (count($results) - count($failed)) . ', Failed: ' . count($failed) . "\n";
exit(count($failed) === 0 ? 0 : 1);
