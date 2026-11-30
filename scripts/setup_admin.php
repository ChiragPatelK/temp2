<?php
/**
 * TrueReward One-Time Initial Admin Setup Script (CLI ONLY).
 *
 * Security Rules:
 *   - Must NOT be accessible over HTTP (lives outside public/ and checks PHP_SAPI === 'cli').
 *   - Requires a non-placeholder ADMIN_SETUP_TOKEN configured in `.env`.
 *   - Refuses passing `--password` on the command line (uses hidden interactive prompt or `--password-stdin`).
 *   - Protects initial admin creation with a MySQL advisory lock (GET_LOCK) + InnoDB transaction
 *     so simultaneous executions can never create more than one initial admin.
 *   - Remove or disable ADMIN_SETUP_TOKEN in `.env` (and delete/restrict this file) after setup.
 *
 * Interactive Usage (XAMPP PowerShell / CMD):
 *   C:\xampp\php\php.exe scripts\setup_admin.php
 */
declare(strict_types=1);

use App\Core\Database;
use App\Models\AuditLogModel;
use App\Models\UserModel;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Forbidden: setup_admin.php can only be executed from the command line.\n");
}

$config = require dirname(__DIR__) . '/app/Core/bootstrap.php';

$options = getopt('', ['token:', 'name:', 'email:', 'password:', 'password-stdin']);

if (isset($options['password'])) {
    fwrite(STDERR, "Error: Do not pass passwords via --password command-line arguments. Run interactively for a hidden prompt.\n");
    exit(1);
}

$envToken = (string)($config['security']['admin_setup_token'] ?? '');
if ($envToken === '' || $envToken === 'replace-with-one-time-setup-token' || strlen($envToken) < 16) {
    fwrite(STDERR, "Error: Set a strong ADMIN_SETUP_TOKEN (at least 16 characters) in `.env` before running setup.\n");
    exit(1);
}

$readHiddenInput = static function (string $prompt): string {
    $isTty = function_exists('stream_isatty') && stream_isatty(STDIN);
    if (!$isTty) {
        fwrite(STDERR, "Error: Hidden interactive input cannot be established in a non-interactive terminal. Run interactively in a supported terminal (Windows PowerShell or POSIX TTY with stty) or use the documented `--password-stdin` method.\n");
        exit(1);
    }

    if (PHP_OS_FAMILY === 'Windows') {
        $escapedPrompt = str_replace("'", "''", $prompt);
        $psCmd = sprintf(
            'powershell -NoProfile -Command "$s = Read-Host -Prompt \'%s\' -AsSecureString; $b = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($s); [Runtime.InteropServices.Marshal]::PtrToStringAuto($b)"',
            $escapedPrompt
        );
        $psOut = [];
        $psCode = 1;
        @exec($psCmd, $psOut, $psCode);
        if ($psCode === 0 && !empty($psOut)) {
            return rtrim((string)$psOut[0], "\r\n");
        }
    } else {
        $sttyOut = [];
        $sttyCode = 1;
        @exec('stty -echo 2>/dev/null', $sttyOut, $sttyCode);
        if ($sttyCode === 0) {
            fwrite(STDOUT, $prompt . ': ');
            $line = fgets(STDIN);
            @exec('stty echo 2>/dev/null');
            fwrite(STDOUT, "\n");
            if ($line !== false) {
                return rtrim($line, "\r\n");
            }
        }
    }

    fwrite(STDERR, "Error: Hidden interactive input is unavailable in this environment. Use a supported hidden prompt terminal or the documented `--password-stdin` method.\n");
    exit(1);
};

$suppliedToken = isset($options['token']) ? (string)$options['token'] : $readHiddenInput('Enter ADMIN_SETUP_TOKEN');

if (!hash_equals($envToken, $suppliedToken)) {
    fwrite(STDERR, "Error: Invalid setup token.\n");
    exit(1);
}

try {
    $pdo = Database::connect($config['db']);
} catch (\Throwable $e) {
    fwrite(STDERR, "Error: Unable to connect to database. Check `.env` DB settings and ensure MySQL is running.\n");
    exit(1);
}

$userModel = new UserModel($pdo);
if ($userModel->adminExists()) {
    fwrite(STDERR, "Refused: An admin account already exists. One-time initial admin setup cannot run again.\n");
    exit(1);
}

$fullName = isset($options['name']) ? trim((string)$options['name']) : '';
if ($fullName === '') {
    fwrite(STDOUT, 'Admin Full Name: ');
    $fullName = trim((string)fgets(STDIN));
}

$email = isset($options['email']) ? mb_strtolower(trim((string)$options['email'])) : '';
if ($email === '') {
    fwrite(STDOUT, 'Admin Email: ');
    $email = mb_strtolower(trim((string)fgets(STDIN)));
}

$isTty = function_exists('stream_isatty') && stream_isatty(STDIN);
if (array_key_exists('password-stdin', $options)) {
    $password = rtrim((string)fgets(STDIN), "\r\n");
    $passwordConfirm = $password;
} elseif ($isTty) {
    $password = $readHiddenInput('Admin Password (min 8 chars, letters + numbers)');
    $passwordConfirm = $readHiddenInput('Confirm Admin Password');
} else {
    fwrite(STDERR, "Error: Hidden interactive input is unavailable on a non-TTY stream. Use a supported hidden prompt terminal or pass `--password-stdin`.\n");
    exit(1);
}

if (mb_strlen($fullName) < 2 || mb_strlen($fullName) > 120) {
    fwrite(STDERR, "Error: Full name must be between 2 and 120 characters.\n");
    exit(1);
}
if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || mb_strlen($email) > 191) {
    fwrite(STDERR, "Error: Invalid admin email address.\n");
    exit(1);
}
if ($password !== $passwordConfirm) {
    fwrite(STDERR, "Error: Password confirmation does not match.\n");
    exit(1);
}
if (strlen($password) < 8 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
    fwrite(STDERR, "Error: Password must be at least 8 characters and include at least one letter and one number.\n");
    exit(1);
}

$lockName = 'truereward_initial_admin_setup';
$lockStmt = $pdo->prepare('SELECT GET_LOCK(:lock_name, 10)');
$lockStmt->execute([':lock_name' => $lockName]);
$lockAcquired = (int)$lockStmt->fetchColumn() === 1;

if (!$lockAcquired) {
    fwrite(STDERR, "Error: Another initial admin setup process is currently running. Please retry.\n");
    exit(1);
}

try {
    $pdo->beginTransaction();

    // Re-check inside transaction + advisory mutex to eliminate TOCTOU race condition
    $checkStmt = $pdo->query("SELECT id FROM users WHERE role = 'admin' LIMIT 1 FOR UPDATE");
    if ($checkStmt->fetch() !== false) {
        $pdo->rollBack();
        fwrite(STDERR, "Refused: An admin account already exists. One-time initial admin setup cannot run again.\n");
        exit(1);
    }

    if ($userModel->emailExists($email)) {
        $pdo->rollBack();
        fwrite(STDERR, "Error: A user with that email already exists.\n");
        exit(1);
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);
    $adminId = $userModel->createAdmin($fullName, $email, null, $hash);

    $audit = new AuditLogModel($pdo);
    $audit->record($adminId, 'system', 'admin.setup', 'users', $adminId, ['method' => 'cli_one_time_setup'], null);

    $pdo->commit();
} catch (\Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, "Error: Initial admin creation failed safely.\n");
    exit(1);
} finally {
    $relStmt = $pdo->prepare('SELECT RELEASE_LOCK(:lock_name)');
    $relStmt->execute([':lock_name' => $lockName]);
}

fwrite(STDOUT, "Success: Initial admin account created (ID: {$adminId}, Email: {$email}).\n");
fwrite(STDOUT, "IMPORTANT: Clear ADMIN_SETUP_TOKEN in `.env` and remove or restrict `scripts/setup_admin.php` now.\n");
exit(0);
