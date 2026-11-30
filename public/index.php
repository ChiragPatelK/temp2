<?php
/**
 * TrueReward Phase 2 Front-Controller Demo Router.
 * Renders frontend views with static sample data only (no DB or auth logic yet).
 */
declare(strict_types=1);

define('TR_BASE_PATH', dirname(__DIR__));

require_once TR_BASE_PATH . '/app/Views/components/icons.php';
require_once TR_BASE_PATH . '/app/Views/components/ui.php';

$data = require TR_BASE_PATH . '/app/Views/sample_data.php';

$page = $_GET['page'] ?? '';
if ($page === '') {
    $uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $scriptDir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
    if ($scriptDir !== '' && strpos($uriPath, $scriptDir) === 0) {
        $uriPath = substr($uriPath, strlen($scriptDir));
    }
    $page = trim($uriPath, '/');
}
if ($page === '' || $page === 'index.php') {
    $page = 'customer/dashboard';
}

$routes = [
    // Auth
    'auth/register'               => ['view' => 'auth/register.php',               'layout' => 'auth',     'title' => 'Create Account'],
    'auth/login'                  => ['view' => 'auth/login.php',                  'layout' => 'auth',     'title' => 'Customer Sign In'],
    'admin/login'                 => ['view' => 'admin/login.php',                 'layout' => 'auth',     'title' => 'Admin Portal Sign In'],

    // Customer Portal (15 screens total including register + login)
    'customer/dashboard'          => ['view' => 'customer/dashboard.php',          'layout' => 'customer', 'nav' => 'home',    'title' => 'Home Dashboard'],
    'customer/scan'               => ['view' => 'customer/scan.php',               'layout' => 'customer', 'nav' => 'scan',    'title' => 'Scan Product QR', 'qr' => true],
    'customer/claim-manual'       => ['view' => 'customer/claim_manual.php',       'layout' => 'customer', 'nav' => 'scan',    'title' => 'Enter Product Code'],
    'customer/claim-result'       => ['view' => 'customer/claim_result.php',       'layout' => 'customer', 'nav' => 'scan',    'title' => 'Code Verification Result'],
    'customer/wallet'             => ['view' => 'customer/wallet.php',             'layout' => 'customer', 'nav' => 'profile', 'title' => 'Points Wallet'],
    'customer/rewards'            => ['view' => 'customer/rewards.php',            'layout' => 'customer', 'nav' => 'rewards', 'title' => 'Rewards Catalogue'],
    'customer/reward-redeem'      => ['view' => 'customer/reward_redeem.php',      'layout' => 'customer', 'nav' => 'rewards', 'title' => 'Confirm Redemption'],
    'customer/redemptions'        => ['view' => 'customer/redemptions.php',        'layout' => 'customer', 'nav' => 'rewards', 'title' => 'Redemption Tracking'],
    'customer/campaigns'          => ['view' => 'customer/campaigns.php',          'layout' => 'customer', 'nav' => 'home',    'title' => 'Bonus Campaigns'],
    'customer/tiers'              => ['view' => 'customer/tiers.php',              'layout' => 'customer', 'nav' => 'profile', 'title' => 'Membership Levels'],
    'customer/badges-challenges'  => ['view' => 'customer/badges_challenges.php',  'layout' => 'customer', 'nav' => 'profile', 'title' => 'Badges & Challenges'],
    'customer/feedback'           => ['view' => 'customer/feedback.php',           'layout' => 'customer', 'nav' => 'profile', 'title' => 'Product Feedback'],
    'customer/profile'            => ['view' => 'customer/profile.php',            'layout' => 'customer', 'nav' => 'profile', 'title' => 'Profile & Settings'],

    // Admin Portal (13 screens total including admin/login)
    'admin/dashboard'             => ['view' => 'admin/dashboard.php',             'layout' => 'admin',    'nav' => 'dashboard', 'title' => 'Admin Dashboard', 'subtitle' => 'Loyalty operations, batch code velocity & suspicious activity overview', 'charts' => true],
    'admin/products'              => ['view' => 'admin/products.php',              'layout' => 'admin',    'nav' => 'products',  'title' => 'Products Management', 'subtitle' => 'Configure factory-manufactured SKUs and base claim points'],
    'admin/batches'               => ['view' => 'admin/batches.php',               'layout' => 'admin',    'nav' => 'products',  'title' => 'Product Batches Management', 'subtitle' => 'Track factory production runs, expiry dates, and recalls'],
    'admin/codes'                 => ['view' => 'admin/codes.php',                 'layout' => 'admin',    'nav' => 'codes',     'title' => 'Product-Code Generation & Management', 'subtitle' => 'HMAC-SHA-256 lookup + AES-256-GCM recoverable packaging codes'],
    'admin/codes-export'          => ['view' => 'admin/codes_export.php',          'layout' => 'admin',    'nav' => 'codes',     'title' => 'CSV Export & Print QR Sheet', 'subtitle' => 'Audited factory printing and label export interface'],
    'admin/rewards'               => ['view' => 'admin/rewards.php',               'layout' => 'admin',    'nav' => 'rewards',   'title' => 'Rewards Management', 'subtitle' => 'Manage reward inventory, points costs, and tier eligibility'],
    'admin/redemptions'           => ['view' => 'admin/redemptions.php',           'layout' => 'admin',    'nav' => 'rewards',   'title' => 'Reward Redemption Management', 'subtitle' => 'Review pending requests, fulfill approved rewards, or issue refunds'],
    'admin/campaigns'             => ['view' => 'admin/campaigns.php',             'layout' => 'admin',    'nav' => 'campaigns', 'title' => 'Campaign Management', 'subtitle' => 'Configure smart bonus windows and targeted SKUs'],
    'admin/customers'             => ['view' => 'admin/customers.php',             'layout' => 'admin',    'nav' => 'customers', 'title' => 'Customer Management', 'subtitle' => 'Inspect customer balances, tiers, and account statuses'],
    'admin/fraud'                 => ['view' => 'admin/fraud.php',                 'layout' => 'admin',    'nav' => 'fraud',     'title' => 'Fraud Monitoring & Review Queue', 'subtitle' => 'Review flagged anomalies without automated bans'],
    'admin/feedback'              => ['view' => 'admin/feedback.php',              'layout' => 'admin',    'nav' => 'feedback',  'title' => 'Feedback & Reviews Management', 'subtitle' => 'Moderate verified-claim customer product reviews'],
    'admin/audit-log'             => ['view' => 'admin/audit_log.php',             'layout' => 'admin',    'nav' => 'audit',     'title' => 'Audit Log', 'subtitle' => 'Immutable security, export, reprint, and administrative trail'],
];

if (!isset($routes[$page])) {
    http_response_code(404);
    $page = 'customer/dashboard';
}

$route = $routes[$page];
$pageTitle = $route['title'];
$pageSubtitle = $route['subtitle'] ?? '';
$activeNav = $route['nav'] ?? '';
$loadQrScanner = !empty($route['qr']);
$loadCharts = !empty($route['charts']);

ob_start();
require TR_BASE_PATH . '/app/Views/' . $route['view'];
$content = ob_get_clean();

require TR_BASE_PATH . '/app/Views/layouts/' . $route['layout'] . '_layout.php';
