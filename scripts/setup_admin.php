<?php
/**
 * TrueReward One-Time Initial Admin Setup Script (CLI ONLY).
 *
 * Security Rules:
 *   - Must NOT be accessible over HTTP (lives outside public/ and checks PHP_SAPI === 'cli').
 *   - Requires a non-placeholder ADMIN_SETUP_TOKEN configured in `.env`.
 *   - Refuses to run if any admin account already exists in `users`.
 *   - Remove or disable ADMIN_SETUP_TOKEN in `.env` (and delete/restrict this file) after setup.
 *
 * Usage:
 *   C:\xampp\php\php.exe scripts\setup_admin.php --token="<ADMIN_SETUP_TOKEN>" --name="Factory Owner" --email="admin@example.com" --password="<strong-password>"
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

$options = getopt('', ['token:', 'name:', 'email:', 'password:']);

$envToken = (string)($config['security']['admin_setup_token'] ?? '');
if ($envToken === '' || $envToken === 'replace-with-one-time-setup-token' || strlen($envToken) < 16) {
    fwrite(STDERR, "Error: Set a strong ADMIN_SETUP_TOKEN (at least 16 characters) in `.env` before running setup.\n");
    exit(1);
}

$suppliedToken = isset($options['token']) ? (string)$options['token'] : '';
if ($suppliedToken === '') {
    fwrite(STDOUT, 'Enter ADMIN_SETUP_TOKEN: ');
    $suppliedToken = trim((string)fgets(STDIN));
}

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

$password = isset($options['password']) ? (string)$options['password'] : '';
if ($password === '') {
    fwrite(STDOUT, 'Admin Password (min 8 chars, letters + numbers): ');
    $password = trim((string)fgets(STDIN));
}

if (mb_strlen($fullName) < 2 || mb_strlen($fullName) > 120) {
    fwrite(STDERR, "Error: Full name must be between 2 and 120 characters.\n");
    exit(1);
}
if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || mb_strlen($email) > 191) {
    fwrite(STDERR, "Error: Invalid admin email address.\n");
    exit(1);
}
if ($userModel->emailExists($email)) {
    fwrite(STDERR, "Error: A user with that email already exists.\n");
    exit(1);
}
if (strlen($password) < 8 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
    fwrite(STDERR, "Error: Password must be at least 8 characters and include at least one letter and one number.\n");
    exit(1);
}

$hash = password_hash($password, PASSWORD_DEFAULT);
$adminId = $userModel->createAdmin($fullName, $email, null, $hash);

$audit = new AuditLogModel($pdo);
$audit->record($adminId, 'system', 'admin.setup', 'users', $adminId, ['method' => 'cli_one_time_setup'], null);

fwrite(STDOUT, "Success: Initial admin account created (ID: {$adminId}, Email: {$email}).\n");
fwrite(STDOUT, "IMPORTANT: Clear ADMIN_SETUP_TOKEN in `.env` and remove or restrict `scripts/setup_admin.php` now.\n");
exit(0);
