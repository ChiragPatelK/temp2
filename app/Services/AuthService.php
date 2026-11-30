<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Request;
use App\Core\Session;
use App\Models\AuditLogModel;
use App\Models\RateLimitModel;
use App\Models\UserModel;

/**
 * Handles registration validation, password hashing, login throttling, and session auth.
 */
final class AuthService
{
    private UserModel $users;
    private RateLimitModel $rateLimits;
    private AuditLogModel $audit;
    private array $securityConfig;
    private string $ipHashKey;
    private string $dummyHash;

    public function __construct(
        UserModel $users,
        RateLimitModel $rateLimits,
        AuditLogModel $audit,
        array $securityConfig,
        string $ipHashKey
    ) {
        $this->users = $users;
        $this->rateLimits = $rateLimits;
        $this->audit = $audit;
        $this->securityConfig = $securityConfig;
        Request::assertValidIpHashKey($ipHashKey);
        $this->ipHashKey = $ipHashKey;
        // Pre-computed bcrypt hash so non-existent email checks still run password_verify
        $this->dummyHash = '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';
    }

    /**
     * @return array{ok: bool, errors: array<string, string>, user_id?: int}
     */
    public function registerCustomer(array $input, string $ipHash): array
    {
        $fullName = trim((string)($input['full_name'] ?? ''));
        $email = mb_strtolower(trim((string)($input['email'] ?? '')));
        $phone = trim((string)($input['phone'] ?? ''));
        $password = (string)($input['password'] ?? '');
        $passwordConfirm = (string)($input['password_confirm'] ?? '');
        $terms = (string)($input['terms'] ?? '');

        $errors = [];

        if (mb_strlen($fullName) < 2 || mb_strlen($fullName) > 120) {
            $errors['full_name'] = 'Full name must be between 2 and 120 characters.';
        }

        if ($email === '' || mb_strlen($email) > 191 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'Please enter a valid email address.';
        }

        if ($phone !== '' && (!preg_match('/^[0-9+\-\s()]{6,30}$/', $phone))) {
            $errors['phone'] = 'Phone number may contain digits, spaces, +, -, or parentheses (6-30 characters).';
        }

        if (strlen($password) < 8 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
            $errors['password'] = 'Password must be at least 8 characters and include at least one letter and one number.';
        }

        if ($password !== $passwordConfirm) {
            $errors['password_confirm'] = 'Password confirmation does not match.';
        }

        if (!in_array($terms, ['1', 'on', 'true'], true)) {
            $errors['terms'] = 'You must agree to the terms before creating an account.';
        }

        if (!empty($errors)) {
            return ['ok' => false, 'errors' => $errors];
        }

        if ($this->users->emailExists($email)) {
            $errors['email'] = 'An account with this email address already exists.';
            return ['ok' => false, 'errors' => $errors];
        }

        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        $userId = $this->users->createCustomer($fullName, $email, $phone !== '' ? $phone : null, $passwordHash);

        $this->audit->record(
            $userId,
            'customer',
            'auth.register',
            'users',
            $userId,
            ['channel' => 'web'],
            $ipHash
        );

        return ['ok' => true, 'errors' => [], 'user_id' => $userId];
    }

    /**
     * Authenticates a user for a specific portal role ('customer' or 'admin').
     * Never reveals whether an email exists or has a different role.
     *
     * @return array{ok: bool, error?: string, rate_limited?: bool, user?: array}
     */
    public function login(string $email, string $password, string $requiredRole, string $ipHash): array
    {
        $normalizedEmail = mb_strtolower(trim($email));
        if ($normalizedEmail === '' || $password === '') {
            return ['ok' => false, 'error' => 'Please enter both your email address and password.'];
        }

        $maxAttempts = max(1, (int)($this->securityConfig['login_max_attempts'] ?? 5));
        $lockoutSeconds = max(60, (int)($this->securityConfig['login_lockout_seconds'] ?? 900));
        $windowSeconds = $lockoutSeconds;

        $emailDigest = hash_hmac('sha256', $normalizedEmail, $this->ipHashKey);
        $ipBucket = 'login:ip:' . substr($ipHash, 0, 48);
        $emailBucket = 'login:email:' . substr($emailDigest, 0, 48);

        if ($this->rateLimits->isBlocked($ipBucket) || $this->rateLimits->isBlocked($emailBucket)) {
            $this->audit->record(
                null,
                'system',
                'auth.login_throttled',
                'users',
                null,
                ['portal_role' => $requiredRole],
                $ipHash
            );
            return [
                'ok' => false,
                'rate_limited' => true,
                'error' => 'Too many login attempts. Please wait a few minutes before trying again.',
            ];
        }

        $user = $this->users->findByEmail($normalizedEmail);
        $hashToCheck = $user !== null ? (string)$user['password_hash'] : $this->dummyHash;
        $passwordMatches = password_verify($password, $hashToCheck);

        $isLocked = false;
        if ($user !== null && !empty($user['locked_until'])) {
            $lockedTs = strtotime((string)$user['locked_until']);
            if ($lockedTs !== false && $lockedTs > time()) {
                $isLocked = true;
            }
        }

        $roleMatches = $user !== null && ($user['role'] ?? '') === $requiredRole;
        $isActive = $user !== null && ($user['status'] ?? '') === 'active';

        if ($user === null || !$passwordMatches || !$roleMatches || !$isActive || $isLocked) {
            $ipBlockedNow = $this->rateLimits->hit($ipBucket, $windowSeconds, $maxAttempts * 3, $lockoutSeconds);
            $emailBlockedNow = $this->rateLimits->hit($emailBucket, $windowSeconds, $maxAttempts, $lockoutSeconds);

            if ($user !== null && !$isLocked) {
                $this->users->recordLoginFailure((int)$user['id'], $maxAttempts, $lockoutSeconds);
            }

            $this->audit->record(
                $user !== null ? (int)$user['id'] : null,
                $user !== null ? (string)$user['role'] : 'system',
                'auth.login_failed',
                'users',
                $user !== null ? (int)$user['id'] : null,
                ['portal_role' => $requiredRole, 'locked_or_throttled' => ($isLocked || $ipBlockedNow || $emailBlockedNow)],
                $ipHash
            );

            if ($isLocked || $ipBlockedNow || $emailBlockedNow) {
                return [
                    'ok' => false,
                    'rate_limited' => true,
                    'error' => 'Too many login attempts. Please wait a few minutes before trying again.',
                ];
            }

            return ['ok' => false, 'error' => 'Invalid email or password.'];
        }

        // Successful authentication
        $this->rateLimits->clear($emailBucket);
        $this->users->recordLoginSuccess((int)$user['id']);
        Session::setAuthenticatedUser($user);

        $this->audit->record(
            (int)$user['id'],
            (string)$user['role'],
            'auth.login_success',
            'users',
            (int)$user['id'],
            ['portal_role' => $requiredRole],
            $ipHash
        );

        return ['ok' => true, 'user' => $user];
    }

    public function logout(string $ipHash): void
    {
        $user = Session::user();
        if ($user !== null) {
            $this->audit->record(
                (int)$user['id'],
                (string)$user['role'],
                'auth.logout',
                'users',
                (int)$user['id'],
                [],
                $ipHash
            );
        }
        Session::invalidate();
    }
}
