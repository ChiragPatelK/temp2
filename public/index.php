<?php
/**
 * TrueReward Central Front Controller (Phase 4: Core Loyalty Functionality).
 */
declare(strict_types=1);

use App\Controllers\Admin\AdminAnalyticsController;
use App\Controllers\Admin\AdminEnhancementsController;
use App\Controllers\Admin\AdminLoyaltyController;
use App\Controllers\Admin\AdminPortalController;
use App\Controllers\AuthController;
use App\Controllers\Customer\CustomerEnhancementsController;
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
use App\Models\BadgeChallengeModel;
use App\Models\BatchModel;
use App\Models\CampaignModel;
use App\Models\ClaimModel;
use App\Models\FeedbackModel;
use App\Models\FraudEventModel;
use App\Models\LedgerModel;
use App\Models\MembershipModel;
use App\Models\ProductCodeModel;
use App\Models\ProductModel;
use App\Models\RateLimitModel;
use App\Models\RedemptionModel;
use App\Models\RewardModel;
use App\Models\UserModel;
use App\Services\AdminAnalyticsService;
use App\Services\AuthService;
use App\Services\BatchCodeService;
use App\Services\ClaimService;
use App\Services\CryptoCodeService;
use App\Services\FeedbackService;
use App\Services\FraudReviewService;
use App\Services\GamificationService;
use App\Services\LedgerService;
use App\Services\MembershipService;
use App\Services\QrCodeSvgService;
use App\Services\RecommendationService;
use App\Services\RewardService;

$config = require dirname(__DIR__) . '/app/Core/bootstrap.php';
Response::sendSecurityHeaders();
$isLocalEnv = strtolower(trim((string)($config['app']['env'] ?? 'local'))) === 'local';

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
    $userMessage = 'Application security configuration is incomplete or unsafe for this environment. Please contact the administrator.';
    if ($isLocalEnv) {
        $envFile = dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env';
        if (!is_file($envFile)) {
            $userMessage = 'Application security configuration is incomplete or unsafe for this environment. '
                . 'No .env file was found at the project root (' . $envFile . '). '
                . 'Copy .env.example to .env at the project root and set three independent 64-character hex keys for APP_IP_HASH_KEY, CODE_HMAC_KEY, and CODE_ENCRYPTION_KEY.';
        } else {
            $userMessage = 'Application security configuration is incomplete or unsafe for this environment. ' . $e->getMessage();
        }
    }
    Response::error(
        500,
        'Configuration Error',
        $userMessage
    );
    exit;
}

try {
    $pdo = Database::connect($config['db']);
} catch (\Throwable $e) {
    $dbMessage = 'Database service is temporarily unavailable. Please try again shortly.';
    if ($isLocalEnv && str_starts_with($e->getMessage(), 'Database configuration is incomplete:')) {
        $dbMessage = $e->getMessage() . ' Check DB_HOST, DB_PORT, DB_NAME, DB_USER, and DB_PASS in your project root .env file.';
    }
    Response::error(503, 'Service Unavailable', $dbMessage);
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
$membershipsModel = new MembershipModel($pdo);
$campaignsModel = new CampaignModel($pdo);
$badgeChallengeModel = new BadgeChallengeModel($pdo);
$feedbackModel = new FeedbackModel($pdo);

// Services
$authService = new AuthService($users, $rateLimits, $audit, $config['security'], $config['app']['ip_hash_key']);
$ledgerService = new LedgerService($ledger);
$membershipService = new MembershipService($membershipsModel, $ledger);
$gamificationService = new GamificationService($badgeChallengeModel, $ledger);
$recommendationService = new RecommendationService($rewards, $claims, $ledger);
$feedbackService = new FeedbackService($feedbackModel, $gamificationService, $audit);
$fraudReviewService = new FraudReviewService($fraudEvents, $audit, $pdo);
$batchCodeService = new BatchCodeService($pdo, $batches, $productCodes, $cryptoService, $audit);
$qrSvgService = new QrCodeSvgService();
$claimService = new ClaimService(
    $pdo,
    $productCodes,
    $claims,
    $ledger,
    $rateLimits,
    $fraudEvents,
    $cryptoService,
    $config['security'],
    $config['loyalty'],
    $campaignsModel,
    $membershipService,
    $gamificationService
);
$rewardService = new RewardService($pdo, $rewards, $redemptions, $ledger, $audit, $config['loyalty']);

// Controllers
$authController = new AuthController($authService, $config['session']);
$customerLoyalty = new CustomerLoyaltyController(
    $claimService,
    $ledgerService,
    $rewardService,
    $rewards,
    $redemptions,
    $membershipService,
    $recommendationService,
    $campaignsModel,
    $gamificationService,
    $config['loyalty']
);
$customerEnhancements = new CustomerEnhancementsController(
    $ledgerService,
    $membershipService,
    $campaignsModel,
    $gamificationService,
    $feedbackModel,
    $feedbackService,
    $config['loyalty']
);
$adminLoyalty = new AdminLoyaltyController($products, $batches, $productCodes, $rewards, $redemptions, $batchCodeService, $qrSvgService, $rewardService, $audit);
$adminEnhancements = new AdminEnhancementsController(
    $campaignsModel,
    $products,
    $membershipsModel,
    $fraudEvents,
    $fraudReviewService,
    $feedbackModel,
    $feedbackService,
    $users,
    $audit,
    $config['loyalty']
);
$adminAnalyticsService = new AdminAnalyticsService($pdo);
$adminAnalytics = new AdminAnalyticsController($adminAnalyticsService, $audit);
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
$router->post('customer/verify',       [$customerLoyalty, 'verifyOnly'],        $customerPostGuards);
$router->get('customer/claim-result',  [$customerLoyalty, 'showClaimResult'],   $customerGuards);
$router->get('customer/wallet',        [$customerLoyalty, 'wallet'],            $customerGuards);
$router->get('customer/rewards',       [$customerLoyalty, 'rewards'],           $customerGuards);
$router->get('customer/reward-redeem', [$customerLoyalty, 'showRewardPreview'], $customerGuards);
$router->post('customer/redemptions',  [$customerLoyalty, 'submitRedemption'],  $customerPostGuards);
$router->get('customer/redemptions',   [$customerLoyalty, 'redemptions'],       $customerGuards);

// Phase 5 Customer Enhancement Routes
$router->get('customer/campaigns',         [$customerEnhancements, 'campaigns'],        $customerGuards);
$router->get('customer/tiers',             [$customerEnhancements, 'tiers'],            $customerGuards);
$router->get('customer/badges-challenges', [$customerEnhancements, 'badgesChallenges'], $customerGuards);
$router->get('customer/feedback',          [$customerEnhancements, 'showFeedback'],     $customerGuards);
$router->post('customer/feedback',         [$customerEnhancements, 'submitFeedback'],   $customerPostGuards);

// Remaining Customer profile view
$router->get('customer/profile', static function (Request $req) use ($customerPortal): void {
    $customerPortal->show($req, 'customer/profile.php', ['view' => 'customer/profile.php', 'nav' => 'profile', 'title' => 'Profile & Settings']);
}, $customerGuards);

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

// Phase 5 & Phase 6 Admin Routes
$router->get('admin/dashboard',        [$adminAnalytics, 'dashboard'],          $adminGuards);
$router->get('admin/analytics/export', [$adminAnalytics, 'exportCsv'],          $adminGuards);
$router->get('admin/audit-log',        [$adminAnalytics, 'auditLog'],           $adminGuards);
$router->get('admin/campaigns',        [$adminEnhancements, 'campaigns'],      $adminGuards);
$router->post('admin/campaigns/save',  [$adminEnhancements, 'saveCampaign'],   $adminPostGuards);
$router->get('admin/fraud',            [$adminEnhancements, 'fraud'],          $adminGuards);
$router->post('admin/fraud/review',    [$adminEnhancements, 'reviewFraud'],    $adminPostGuards);
$router->get('admin/feedback',         [$adminEnhancements, 'feedback'],       $adminGuards);
$router->post('admin/feedback/toggle', [$adminEnhancements, 'toggleFeedback'], $adminPostGuards);
$router->get('admin/customers',        [$adminEnhancements, 'customers'],      $adminGuards);

$router->dispatch($request);
