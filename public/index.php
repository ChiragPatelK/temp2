<?php
/**
 * TrueReward Central Front Controller (Phase 3: Backend Foundation & Authentication).
 */
declare(strict_types=1);

use App\Controllers\Admin\AdminPortalController;
use App\Controllers\AuthController;
use App\Controllers\Customer\CustomerPortalController;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Core\Session;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\GuestMiddleware;
use App\Middleware\RoleMiddleware;
use App\Models\AuditLogModel;
use App\Models\RateLimitModel;
use App\Models\UserModel;
use App\Services\AuthService;

$config = require dirname(__DIR__) . '/app/Core/bootstrap.php';

try {
    Request::assertValidIpHashKey((string)($config['app']['ip_hash_key'] ?? ''));
    Session::start($config['session']);
} catch (\RuntimeException $e) {
    error_log('[TrueReward Config] Startup configuration check failed: ' . $e->getMessage());
    Response::error(
        500,
        'Configuration Error',
        'Application security configuration is incomplete or unsafe for this environment. Please contact the administrator.'
    );
    exit;
}

try {
    $pdo = Database::connect($config['db']);
} catch (\Throwable $e) {
    Response::error(503, 'Service Unavailable', 'Database service is temporarily unavailable. Please try again shortly.');
    exit;
}

$users = new UserModel($pdo);
$rateLimits = new RateLimitModel($pdo);
$audit = new AuditLogModel($pdo);

$authService = new AuthService(
    $users,
    $rateLimits,
    $audit,
    $config['security'],
    $config['app']['ip_hash_key']
);

$authController = new AuthController($authService, $config['session']);
$customerPortal = new CustomerPortalController();
$adminPortal = new AdminPortalController();

$router = new Router();

// Default landing redirect based on authenticated role
$request = Request::fromGlobals($config['app']['ip_hash_key']);
if ($request->method() === 'GET' && ($request->query('page') === null || $request->query('page') === '') && $request->page() === 'auth/login') {
    if (Session::role() === 'admin') {
        Response::redirect('index.php?page=admin/dashboard');
        exit;
    }
    if (Session::role() === 'customer') {
        Response::redirect('index.php?page=customer/dashboard');
        exit;
    }
}

// Guest / Authentication Routes
$router->get('auth/register', [$authController, 'showRegister'], [GuestMiddleware::handle('customer')]);
$router->post('auth/register', [$authController, 'register'], [CsrfMiddleware::verify(), GuestMiddleware::handle('customer')]);

$router->get('auth/login', [$authController, 'showCustomerLogin'], [GuestMiddleware::handle('customer')]);
$router->post('auth/login', [$authController, 'loginCustomer'], [CsrfMiddleware::verify(), GuestMiddleware::handle('customer')]);

$router->get('admin/login', [$authController, 'showAdminLogin'], [GuestMiddleware::handle('admin')]);
$router->post('admin/login', [$authController, 'loginAdmin'], [CsrfMiddleware::verify(), GuestMiddleware::handle('admin')]);

$router->post('auth/logout', [$authController, 'logout'], [CsrfMiddleware::verify()]);

// Protected Customer Portal Routes (Role: customer)
$customerGuards = [AuthMiddleware::handle('auth/login'), RoleMiddleware::requireRole('customer', $audit)];
$customerPages = [
    'customer/dashboard'         => ['view' => 'customer/dashboard.php',         'nav' => 'home',    'title' => 'Home Dashboard'],
    'customer/scan'              => ['view' => 'customer/scan.php',              'nav' => 'scan',    'title' => 'Scan Product QR', 'qr' => true],
    'customer/claim-manual'      => ['view' => 'customer/claim_manual.php',      'nav' => 'scan',    'title' => 'Enter Product Code'],
    'customer/claim-result'      => ['view' => 'customer/claim_result.php',      'nav' => 'scan',    'title' => 'Code Verification Result'],
    'customer/wallet'            => ['view' => 'customer/wallet.php',            'nav' => 'profile', 'title' => 'Points Wallet'],
    'customer/rewards'           => ['view' => 'customer/rewards.php',           'nav' => 'rewards', 'title' => 'Rewards Catalogue'],
    'customer/reward-redeem'     => ['view' => 'customer/reward_redeem.php',     'nav' => 'rewards', 'title' => 'Confirm Redemption'],
    'customer/redemptions'       => ['view' => 'customer/redemptions.php',       'nav' => 'rewards', 'title' => 'Redemption Tracking'],
    'customer/campaigns'         => ['view' => 'customer/campaigns.php',         'nav' => 'home',    'title' => 'Bonus Campaigns'],
    'customer/tiers'             => ['view' => 'customer/tiers.php',             'nav' => 'profile', 'title' => 'Membership Levels'],
    'customer/badges-challenges' => ['view' => 'customer/badges_challenges.php', 'nav' => 'profile', 'title' => 'Badges & Challenges'],
    'customer/feedback'          => ['view' => 'customer/feedback.php',          'nav' => 'profile', 'title' => 'Product Feedback'],
    'customer/profile'           => ['view' => 'customer/profile.php',           'nav' => 'profile', 'title' => 'Profile & Settings'],
];
foreach ($customerPages as $pageKey => $meta) {
    $router->get($pageKey, static function (Request $req) use ($customerPortal, $meta): void {
        $customerPortal->show($req, $meta['view'], $meta);
    }, $customerGuards);
}

// Protected Admin Portal Routes (Role: admin)
$adminGuards = [AuthMiddleware::handle('admin/login'), RoleMiddleware::requireRole('admin', $audit)];
$adminPages = [
    'admin/dashboard'    => ['view' => 'admin/dashboard.php',    'nav' => 'dashboard', 'title' => 'Admin Dashboard', 'subtitle' => 'Loyalty operations, batch code velocity & suspicious activity overview', 'charts' => true],
    'admin/products'     => ['view' => 'admin/products.php',     'nav' => 'products',  'title' => 'Products Management', 'subtitle' => 'Configure factory-manufactured SKUs and base claim points'],
    'admin/batches'      => ['view' => 'admin/batches.php',      'nav' => 'products',  'title' => 'Product Batches Management', 'subtitle' => 'Track factory production runs, expiry dates, and recalls'],
    'admin/codes'        => ['view' => 'admin/codes.php',        'nav' => 'codes',     'title' => 'Product-Code Generation & Management', 'subtitle' => 'HMAC-SHA-256 lookup + AES-256-GCM recoverable packaging codes'],
    'admin/codes-export' => ['view' => 'admin/codes_export.php', 'nav' => 'codes',     'title' => 'CSV Export & Print QR Sheet', 'subtitle' => 'Audited factory printing and label export interface'],
    'admin/rewards'      => ['view' => 'admin/rewards.php',      'nav' => 'rewards',   'title' => 'Rewards Management', 'subtitle' => 'Manage reward inventory, points costs, and tier eligibility'],
    'admin/redemptions'  => ['view' => 'admin/redemptions.php',  'nav' => 'rewards',   'title' => 'Reward Redemption Management', 'subtitle' => 'Review pending requests, fulfill approved rewards, or issue refunds'],
    'admin/campaigns'    => ['view' => 'admin/campaigns.php',    'nav' => 'campaigns', 'title' => 'Campaign Management', 'subtitle' => 'Configure smart bonus windows and targeted SKUs'],
    'admin/customers'    => ['view' => 'admin/customers.php',    'nav' => 'customers', 'title' => 'Customer Management', 'subtitle' => 'Inspect customer balances, tiers, and account statuses'],
    'admin/fraud'        => ['view' => 'admin/fraud.php',        'nav' => 'fraud',     'title' => 'Fraud Monitoring & Review Queue', 'subtitle' => 'Review flagged anomalies without automated bans'],
    'admin/feedback'     => ['view' => 'admin/feedback.php',     'nav' => 'feedback',  'title' => 'Feedback & Reviews Management', 'subtitle' => 'Moderate verified-claim customer product reviews'],
    'admin/audit-log'    => ['view' => 'admin/audit_log.php',    'nav' => 'audit',     'title' => 'Audit Log', 'subtitle' => 'Immutable security, export, reprint, and administrative trail'],
];
foreach ($adminPages as $pageKey => $meta) {
    $router->get($pageKey, static function (Request $req) use ($adminPortal, $meta): void {
        $adminPortal->show($req, $meta['view'], $meta);
    }, $adminGuards);
}

$router->dispatch($request);
