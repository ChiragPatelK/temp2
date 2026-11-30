<?php
/**
 * TrueReward Central Front Controller (Phase 4: Core Loyalty Functionality).
 */
declare(strict_types=1);

use App\Controllers\Admin\AdminLoyaltyController;
use App\Controllers\Admin\AdminPortalController;
use App\Controllers\AuthController;
use App\Controllers\Customer\CustomerLoyaltyController;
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
use App\Models\BatchModel;
use App\Models\ClaimModel;
use App\Models\FraudEventModel;
use App\Models\LedgerModel;
use App\Models\ProductCodeModel;
use App\Models\ProductModel;
use App\Models\RateLimitModel;
use App\Models\RedemptionModel;
use App\Models\RewardModel;
use App\Models\UserModel;
use App\Services\AuthService;
use App\Services\BatchCodeService;
use App\Services\ClaimService;
use App\Services\CryptoCodeService;
use App\Services\LedgerService;
use App\Services\QrCodeSvgService;
use App\Services\RewardService;

$config = require dirname(__DIR__) . '/app/Core/bootstrap.php';

try {
    Request::assertValidIpHashKey((string)($config['app']['ip_hash_key'] ?? ''));
    $cryptoService = new CryptoCodeService(
        (string)($config['crypto']['code_hmac_key'] ?? ''),
        (string)($config['crypto']['code_encryption_key'] ?? ''),
        (int)($config['crypto']['code_key_version'] ?? 1)
    );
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

// Models
$users = new UserModel($pdo);
$rateLimits = new RateLimitModel($pdo);
$audit = new AuditLogModel($pdo);
$products = new ProductModel($pdo);
$batches = new BatchModel($pdo);
$productCodes = new ProductCodeModel($pdo);
$claims = new ClaimModel($pdo);
$ledger = new LedgerModel($pdo);
$rewards = new RewardModel($pdo);
$redemptions = new RedemptionModel($pdo);
$fraudEvents = new FraudEventModel($pdo);

// Services
$authService = new AuthService($users, $rateLimits, $audit, $config['security'], $config['app']['ip_hash_key']);
$ledgerService = new LedgerService($ledger);
$batchCodeService = new BatchCodeService($pdo, $batches, $productCodes, $cryptoService, $audit);
$qrSvgService = new QrCodeSvgService();
$claimService = new ClaimService($pdo, $productCodes, $claims, $ledger, $rateLimits, $fraudEvents, $cryptoService, $config['security']);
$rewardService = new RewardService($pdo, $rewards, $redemptions, $ledger, $audit);

// Controllers
$authController = new AuthController($authService, $config['session']);
$customerLoyalty = new CustomerLoyaltyController($claimService, $ledgerService, $rewardService, $rewards, $redemptions);
$adminLoyalty = new AdminLoyaltyController($products, $batches, $productCodes, $rewards, $redemptions, $batchCodeService, $qrSvgService, $rewardService, $audit);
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
$customerPostGuards = [CsrfMiddleware::verify(), AuthMiddleware::handle('auth/login'), RoleMiddleware::requireRole('customer', $audit)];

$router->get('customer/dashboard',     [$customerLoyalty, 'dashboard'],         $customerGuards);
$router->get('customer/scan',          [$customerLoyalty, 'showScan'],          $customerGuards);
$router->get('customer/claim-manual',  [$customerLoyalty, 'showManualClaim'],   $customerGuards);
$router->post('customer/claims',       [$customerLoyalty, 'submitClaim'],       $customerPostGuards);
$router->get('customer/claim-result',  [$customerLoyalty, 'showClaimResult'],   $customerGuards);
$router->get('customer/wallet',        [$customerLoyalty, 'wallet'],            $customerGuards);
$router->get('customer/rewards',       [$customerLoyalty, 'rewards'],           $customerGuards);
$router->get('customer/reward-redeem', [$customerLoyalty, 'showRewardPreview'], $customerGuards);
$router->post('customer/redemptions',  [$customerLoyalty, 'submitRedemption'],  $customerPostGuards);
$router->get('customer/redemptions',   [$customerLoyalty, 'redemptions'],       $customerGuards);

// Remaining Phase 5-6 Customer screens (still sample data)
$customerSamplePages = [
    'customer/campaigns'         => ['view' => 'customer/campaigns.php',         'nav' => 'home',    'title' => 'Bonus Campaigns'],
    'customer/tiers'             => ['view' => 'customer/tiers.php',             'nav' => 'profile', 'title' => 'Membership Levels'],
    'customer/badges-challenges' => ['view' => 'customer/badges_challenges.php', 'nav' => 'profile', 'title' => 'Badges & Challenges'],
    'customer/feedback'          => ['view' => 'customer/feedback.php',          'nav' => 'profile', 'title' => 'Product Feedback'],
    'customer/profile'           => ['view' => 'customer/profile.php',           'nav' => 'profile', 'title' => 'Profile & Settings'],
];
foreach ($customerSamplePages as $pageKey => $meta) {
    $router->get($pageKey, static function (Request $req) use ($customerPortal, $meta): void {
        $customerPortal->show($req, $meta['view'], $meta);
    }, $customerGuards);
}

// Protected Admin Portal Routes (Role: admin)
$adminGuards = [AuthMiddleware::handle('admin/login'), RoleMiddleware::requireRole('admin', $audit)];
$adminPostGuards = [CsrfMiddleware::verify(), AuthMiddleware::handle('admin/login'), RoleMiddleware::requireRole('admin', $audit)];

$router->get('admin/products',       [$adminLoyalty, 'products'],              $adminGuards);
$router->post('admin/products/save', [$adminLoyalty, 'saveProduct'],           $adminPostGuards);
$router->get('admin/batches',        [$adminLoyalty, 'batches'],               $adminGuards);
$router->post('admin/batches/create',[$adminLoyalty, 'createBatch'],           $adminPostGuards);
$router->post('admin/batches/status',[$adminLoyalty, 'updateBatchStatus'],     $adminPostGuards);
$router->get('admin/codes',          [$adminLoyalty, 'codes'],                 $adminGuards);
$router->post('admin/codes/generate',[$adminLoyalty, 'generateCodes'],         $adminPostGuards);
$router->post('admin/codes/block',   [$adminLoyalty, 'toggleCodeBlock'],       $adminPostGuards);
$router->get('admin/codes-export',   [$adminLoyalty, 'codesExport'],           $adminGuards);
$router->post('admin/codes-export',  [$adminLoyalty, 'handleExportOrReprint'], $adminPostGuards);
$router->get('admin/rewards',        [$adminLoyalty, 'rewards'],               $adminGuards);
$router->post('admin/rewards/save',  [$adminLoyalty, 'saveReward'],            $adminPostGuards);
$router->get('admin/redemptions',    [$adminLoyalty, 'redemptions'],           $adminGuards);
$router->post('admin/redemptions/status', [$adminLoyalty, 'transitionRedemption'], $adminPostGuards);

// Remaining Phase 5-6 Admin screens (still sample data)
$adminSamplePages = [
    'admin/dashboard' => ['view' => 'admin/dashboard.php', 'nav' => 'dashboard', 'title' => 'Admin Dashboard', 'subtitle' => 'Loyalty operations, batch code velocity & suspicious activity overview', 'charts' => true],
    'admin/campaigns' => ['view' => 'admin/campaigns.php', 'nav' => 'campaigns', 'title' => 'Campaign Management', 'subtitle' => 'Configure smart bonus windows and targeted SKUs'],
    'admin/customers' => ['view' => 'admin/customers.php', 'nav' => 'customers', 'title' => 'Customer Management', 'subtitle' => 'Inspect customer balances, tiers, and account statuses'],
    'admin/fraud'     => ['view' => 'admin/fraud.php',     'nav' => 'fraud',     'title' => 'Fraud Monitoring & Review Queue', 'subtitle' => 'Review flagged anomalies without automated bans'],
    'admin/feedback'  => ['view' => 'admin/feedback.php',  'nav' => 'feedback',  'title' => 'Feedback & Reviews Management', 'subtitle' => 'Moderate verified-claim customer product reviews'],
    'admin/audit-log' => ['view' => 'admin/audit_log.php', 'nav' => 'audit',     'title' => 'Audit Log', 'subtitle' => 'Immutable security, export, reprint, and administrative trail'],
];
foreach ($adminSamplePages as $pageKey => $meta) {
    $router->get($pageKey, static function (Request $req) use ($adminPortal, $meta): void {
        $adminPortal->show($req, $meta['view'], $meta);
    }, $adminGuards);
}

$router->dispatch($request);
