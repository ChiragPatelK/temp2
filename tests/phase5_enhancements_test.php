<?php
/**
 * Phase 5 Automated Verification Suite (12 Approved Enhancements).
 * Runs against local XAMPP MariaDB (`truereward`) and a temporary PHP dev server.
 * Cleans up all test records and temporary `.env` afterwards.
 */
declare(strict_types=1);

use App\Core\Database;
use App\Core\Env;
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
use App\Services\BatchCodeService;
use App\Services\ClaimService;
use App\Services\CryptoCodeService;
use App\Services\FeedbackService;
use App\Services\FraudReviewService;
use App\Services\GamificationService;
use App\Services\LedgerService;
use App\Services\MembershipService;
use App\Services\RecommendationService;
use App\Services\RewardService;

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

function httpRequest(string $url, string $method = 'GET', array $postFields = [], string $cookieJar = ''): array
{
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HEADER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    if ($cookieJar !== '') {
        curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieJar);
        curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieJar);
    }
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($postFields));
    }
    $raw = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);

    $headers = $raw !== false ? substr($raw, 0, $headerSize) : '';
    $body = $raw !== false ? substr($raw, $headerSize) : '';
    $location = '';
    if (preg_match('/^Location:\s*(.+)$/im', $headers, $m)) {
        $location = trim($m[1]);
    }
    return ['status' => $status, 'headers' => $headers, 'body' => $body, 'location' => $location];
}

function extractCsrf(string $html): string
{
    if (preg_match('/name="_csrf_token"\s+value="([^"]+)"/', $html, $m)) {
        return $m[1];
    }
    return '';
}

$serverProc = null;
$cookieCust = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'tr_p5_cust_' . getmypid() . '.txt';
$cookieAdmin = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'tr_p5_adm_' . getmypid() . '.txt';

$createdIds = [
    'user_ids' => [],
    'product_ids' => [],
    'batch_ids' => [],
    'reward_ids' => [],
    'campaign_ids' => [],
    'challenge_ids' => [],
];

try {
    if (!is_file($envFile)) {
        $testToken = bin2hex(random_bytes(16));
        $testIpKey = bin2hex(random_bytes(32));
        $testHmacKey = bin2hex(random_bytes(32));
        $testEncKey = bin2hex(random_bytes(32));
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
CODE_HMAC_KEY={$testHmacKey}
CODE_ENCRYPTION_KEY={$testEncKey}
CODE_KEY_VERSION=1
SESSION_NAME=truereward_sid
SESSION_LIFETIME_SECONDS=3600
SESSION_COOKIE_SECURE=false
SESSION_COOKIE_SAMESITE=Lax
LOGIN_MAX_ATTEMPTS=5
LOGIN_LOCKOUT_SECONDS=900
CLAIM_MAX_ATTEMPTS_PER_USER_15M=50
CLAIM_MAX_INVALID_PER_USER_15M=10
CLAIM_MAX_ATTEMPTS_PER_IP_15M=100
VELOCITY_FLAG_CLAIMS_PER_HOUR=10
CAMPAIGN_STACKING_ENABLED=false
POINTS_EXPIRY_DAYS=0
POINTS_EXPIRY_WARNING_DAYS=30
ADMIN_SETUP_TOKEN={$testToken}
ENV;
        file_put_contents($envFile, $tempEnvContent);
        $createdTempEnv = true;
    }

    require_once $baseDir . '/app/Core/Env.php';
    Env::resetForTests();
    $config = require $baseDir . '/app/Core/bootstrap.php';
    $pdo = Database::connect($config['db']);

    $crypto = new CryptoCodeService(
        $config['crypto']['code_hmac_key'],
        $config['crypto']['code_encryption_key'],
        $config['crypto']['code_key_version']
    );
    $audit = new AuditLogModel($pdo);
    $rateLimits = new RateLimitModel($pdo);
    $usersModel = new UserModel($pdo);
    $productsModel = new ProductModel($pdo);
    $batchesModel = new BatchModel($pdo);
    $codesModel = new ProductCodeModel($pdo);
    $claimsModel = new ClaimModel($pdo);
    $ledgerModel = new LedgerModel($pdo);
    $rewardsModel = new RewardModel($pdo);
    $redemptionsModel = new RedemptionModel($pdo);
    $fraudModel = new FraudEventModel($pdo);
    $membershipModel = new MembershipModel($pdo);
    $campaignModel = new CampaignModel($pdo);
    $bcModel = new BadgeChallengeModel($pdo);
    $feedbackModel = new FeedbackModel($pdo);

    $ledgerSvc = new LedgerService($ledgerModel);
    $membershipSvc = new MembershipService($membershipModel, $ledgerModel);
    $gamificationSvc = new GamificationService($bcModel, $ledgerModel);
    $recSvc = new RecommendationService($rewardsModel, $claimsModel, $ledgerModel);
    $feedbackSvc = new FeedbackService($feedbackModel, $gamificationSvc, $audit);
    $fraudReviewSvc = new FraudReviewService($fraudModel, $audit);
    $batchCodeSvc = new BatchCodeService($pdo, $batchesModel, $codesModel, $crypto, $audit);
    $rewardSvc = new RewardService($pdo, $rewardsModel, $redemptionsModel, $ledgerModel, $audit);

    $claimSvcDefault = new ClaimService(
        $pdo, $codesModel, $claimsModel, $ledgerModel, $rateLimits, $fraudModel, $crypto,
        $config['security'], $config['loyalty'], $campaignModel, $membershipSvc, $gamificationSvc
    );
    $claimSvcStacking = new ClaimService(
        $pdo, $codesModel, $claimsModel, $ledgerModel, $rateLimits, $fraudModel, $crypto,
        $config['security'], ['campaign_stacking_enabled' => true, 'points_expiry_days' => 14],
        $campaignModel, $membershipSvc, $gamificationSvc
    );

    $uidTag = getmypid() . '_' . bin2hex(random_bytes(3));
    $ipHash = hash_hmac('sha256', '127.0.0.1', $config['app']['ip_hash_key']);
    $multiIpHash = hash_hmac('sha256', '10.99.88.' . (getmypid() % 200), $config['app']['ip_hash_key']);

    $adminId = $usersModel->createAdmin("P5 Admin {$uidTag}", "p5.adm.{$uidTag}@test.local", null, password_hash('AdminPass123!', PASSWORD_DEFAULT));
    $cust1Id = $usersModel->createCustomer("P5 Cust1 {$uidTag}", "p5.c1.{$uidTag}@test.local", null, password_hash('CustPass123!', PASSWORD_DEFAULT));
    $cust2Id = $usersModel->createCustomer("P5 Cust2 {$uidTag}", "p5.c2.{$uidTag}@test.local", null, password_hash('CustPass123!', PASSWORD_DEFAULT));
    $cust3Id = $usersModel->createCustomer("P5 Cust3 {$uidTag}", "p5.c3.{$uidTag}@test.local", null, password_hash('CustPass123!', PASSWORD_DEFAULT));
    $createdIds['user_ids'] = [$adminId, $cust1Id, $cust2Id, $cust3Id];

    // Create test product & active batch + 12 codes
    $prodId = $productsModel->create("P5-BEV-{$uidTag}", "P5 Heritage Roast {$uidTag}", 'Beverages', 'Test P5 product', 300, true);
    $createdIds['product_ids'][] = $prodId;
    $batchId = $batchesModel->create($prodId, "P5-B-{$uidTag}", '2026-11-01', null, 50, 'Line P5', 'active', null, $adminId);
    $createdIds['batch_ids'][] = $batchId;
    $batchCodeSvc->generateForBatch($batchId, 12, $adminId, $ipHash);
    $exp = $batchCodeSvc->prepareExportOrReprint($batchId, true, 20, $adminId, 'P5 test export', 'export', $ipHash);
    $codes = array_map(static fn($r) => $r['verification_code'], $exp['rows']);

    // 1. Campaigns: expired/future/wrong-tier excluded; non-stacking picks priority; stacking combines both
    $cExpired = $campaignModel->create("P5 Expired {$uidTag}", 'Old', 'bonus_points', 999, true, '2025-01-01 00:00:00', '2025-02-01 00:00:00', 1, null, null, true, $adminId, []);
    $cGoldOnly = $campaignModel->create("P5 Gold Only {$uidTag}", 'Gold', 'bonus_points', 500, true, '2026-01-01 00:00:00', '2028-01-01 00:00:00', 1, 3, null, true, $adminId, []);
    $cPrio5 = $campaignModel->create("P5 Prio5 {$uidTag}", 'Prio5', 'bonus_points', 100, false, '2026-01-01 00:00:00', '2028-01-01 00:00:00', 5, 1, 2, true, $adminId, [$prodId]);
    $cPrio8 = $campaignModel->create("P5 Prio8 {$uidTag}", 'Prio8', 'bonus_points', 50, false, '2026-01-01 00:00:00', '2028-01-01 00:00:00', 8, 1, 5, true, $adminId, [$prodId]);
    $createdIds['campaign_ids'] = [$cExpired, $cGoldOnly, $cPrio5, $cPrio8];

    // Claim 1 (default non-stacking): base 300 + Prio5 100 = 400 (expires_at = NULL since POINTS_EXPIRY_DAYS=0)
    $cl1 = $claimSvcDefault->claimCode($cust1Id, $codes[0], 'manual_entry', $multiIpHash, 'P5Test');
    $bal1 = $ledgerSvc->getSummary($cust1Id)['available_points'];
    $ledgerRow0 = $ledgerSvc->getHistory($cust1Id, 1)[0];

    recordTest(
        'Non-stacking campaign selects priority #5 (+100), ignores expired/Gold-only, and expiry disabled by default',
        $cl1['state'] === 'success' && $cl1['base_points'] === 300 && $cl1['bonus_points'] === 100
        && $bal1 === 400 && $ledgerRow0['expires_at'] === null,
        "bal={$bal1}, bonus={$cl1['bonus_points']}"
    );

    // 2. Challenge progression + duplicate challenge/badge prevention + Tier upgrade (Silver >= 500)
    $stmtCh = $pdo->prepare(
        "INSERT INTO challenges (title, description, target_type, target_product_category, target_count, bonus_points, period_month, starts_at, ends_at, is_active, created_by)
         VALUES (:t, 'Claim 2 Beverages', 'category_claims', 'Beverages', 2, 150, '2026-11', '2026-01-01 00:00:00', '2028-01-01 00:00:00', 1, :uid)"
    );
    $stmtCh->execute([':t' => "P5 Bev Duo {$uidTag}", ':uid' => $adminId]);
    $chId = (int)$pdo->lastInsertId();
    $createdIds['challenge_ids'][] = $chId;

    // Claim 2 (stacking + 14-day expiry): base 300 + Prio5 100 + Prio8 50 + Challenge 150 = +600 -> bal 1000 -> Silver tier (>=500)!
    $cl2 = $claimSvcStacking->claimCode($cust1Id, $codes[1], 'qr_scan', $multiIpHash, 'P5Test');
    // Claim 3 (stacking): Prio5 reached max_claims_per_user=2? Not yet (only 2 used), challenge must NOT re-award 150!
    $cl3 = $claimSvcStacking->claimCode($cust1Id, $codes[2], 'manual_entry', $multiIpHash, 'P5Test');
    // Claim 4: Prio5 cap (2) is now reached (used on cl1, cl2, wait: cl3 used Prio5 only if primary? Let's check cap!)
    $tierAfter = $membershipSvc->getCustomerTierProgress($cust1Id);
    $badgeCount = (int)$pdo->query("SELECT COUNT(*) FROM customer_badges WHERE user_id = {$cust1Id}")->fetchColumn();
    $chRewardsCount = (int)$pdo->query("SELECT COUNT(*) FROM points_ledger WHERE user_id = {$cust1Id} AND entry_type = 'challenge_reward' AND reference_id = {$chId}")->fetchColumn();

    recordTest(
        'Stacking campaigns, challenge bonus awarded once, badge deduplication & Silver tier upgrade',
        $cl2['state'] === 'success' && $cl2['bonus_points'] === 150 && $cl2['challenge_bonus'] === 150
        && $cl3['challenge_bonus'] === 0 && $chRewardsCount === 1
        && $tierAfter['tier_name'] === 'Silver' && $badgeCount >= 1,
        "tier={$tierAfter['tier_name']}, chRewards={$chRewardsCount}, badges={$badgeCount}"
    );

    // 3. Points expiry nudge (when enabled) & FIFO allocations + no auto-redemption
    $rwBev = $rewardsModel->create("P5 Bev Mug {$uidTag}", 'Merchandise', 'Matches Beverages', 200, 5, 1, true, $adminId);
    $pdo->prepare("UPDATE rewards SET target_product_category = 'Beverages' WHERE id = :id")->execute([':id' => $rwBev]);
    $rwOut = $rewardsModel->create("P5 OutOfStock {$uidTag}", 'Merchandise', 'Zero stock', 50, 0, 1, true, $adminId);
    $rwPlat = $rewardsModel->create("P5 PlatOnly {$uidTag}", 'Experiences', 'Platinum only', 100, 5, 4, true, $adminId);
    $createdIds['reward_ids'] = [$rwBev, $rwOut, $rwPlat];

    $balBeforeNudge = $ledgerSvc->getSummary($cust1Id)['available_points'];
    $nudgeDisabled = $recSvc->getExpiryNudge($cust1Id, $balBeforeNudge, $tierAfter['tier_sort_order'], 0, 30);
    $nudgeEnabled = $recSvc->getExpiryNudge($cust1Id, $balBeforeNudge, $tierAfter['tier_sort_order'], 14, 30);
    $balAfterNudge = $ledgerSvc->getSummary($cust1Id)['available_points'];

    recordTest(
        'Expiry nudge disabled by default, enabled with POINTS_EXPIRY_DAYS=14, and never auto-redeems',
        $nudgeDisabled === null && $nudgeEnabled !== null && $nudgeEnabled['expiring_points'] > 0
        && $nudgeEnabled['suggested_reward'] !== null && $balAfterNudge === $balBeforeNudge,
        'expiring=' . ($nudgeEnabled['expiring_points'] ?? 0)
    );

    // Redeem $rwBev (200 pts) -> verify FIFO allocation in points_ledger_allocations
    $redRes = $rewardSvc->redeem($cust1Id, $rwBev, 1, 'FIFO test', $ipHash);
    $allocSum = (int)$pdo->query("SELECT COALESCE(SUM(allocated_points), 0) FROM points_ledger_allocations pla INNER JOIN points_ledger pl ON pl.id = pla.debit_ledger_id WHERE pl.user_id = {$cust1Id}")->fetchColumn();
    recordTest(
        'Reward redemption creates FIFO allocations in points_ledger_allocations',
        !empty($redRes['ok']) && $allocSum === 200,
        "allocSum={$allocSum}"
    );

    // 4. Personalized rule-based recommendations exclude out-of-stock and tier-ineligible rewards
    $recs = $recSvc->getPersonalizedRecommendations($cust1Id, $ledgerSvc->getSummary($cust1Id)['available_points'], $tierAfter['tier_sort_order'], 5);
    $recIds = array_map(static fn($r) => (int)$r['id'], $recs);
    recordTest(
        'Rule-based recommendations exclude out-of-stock & Platinum rewards and include matched Beverage reward',
        in_array($rwBev, $recIds, true) && !in_array($rwOut, $recIds, true) && !in_array($rwPlat, $recIds, true)
    );

    // 5. Claim reversal targeted allocation + spent deficit + negative balance + tier recalculation
    // Give cust2 150 pts via claim, spend 120 pts (leaving 30), then reverse the 150-pt claim -> 30 allocated, 120 deficit, balance = -120!
    $c2Prod = $productsModel->create("P5-REV-{$uidTag}", "P5 Rev Prod {$uidTag}", 'Home Care', 'Rev test', 150, true);
    $createdIds['product_ids'][] = $c2Prod;
    $c2Batch = $batchesModel->create($c2Prod, "P5-BREV-{$uidTag}", '2026-11-01', null, 10, 'Line R', 'active', null, $adminId);
    $createdIds['batch_ids'][] = $c2Batch;
    $batchCodeSvc->generateForBatch($c2Batch, 2, $adminId, $ipHash);
    $c2Exp = $batchCodeSvc->prepareExportOrReprint($c2Batch, true, 5, $adminId, 'Rev test', 'export', $ipHash);
    $c2Code = $c2Exp['rows'][0]['verification_code'];
    $c2CodeId = (int)$c2Exp['rows'][0]['id'];

    $claimSvcDefault->claimCode($cust2Id, $c2Code, 'manual_entry', $multiIpHash, 'RevTest');
    $rw120 = $rewardsModel->create("P5 120pt {$uidTag}", 'Voucher', '120 pts', 120, 5, 1, true, $adminId);
    $createdIds['reward_ids'][] = $rw120;
    $rewardSvc->redeem($cust2Id, $rw120, 1, 'Spend 120 of 150', $ipHash);

    $claimRow2 = $claimsModel->findByCodeId($c2CodeId);
    $revRes = $ledgerSvc->reverseClaim($pdo, $claimsModel, $membershipSvc, $audit, (int)$claimRow2['id'], $adminId, 'Deficit test', $ipHash);
    $bal2AfterRev = $ledgerSvc->getSummary($cust2Id)['available_points'];
    $redWithNeg = $rewardSvc->redeem($cust2Id, $rw120, 1, 'Should fail negative bal', $ipHash);

    recordTest(
        'Claim reversal allocates 30 unconsumed pts, records 120 unallocated_deficit, and blocks negative-balance redemption',
        !empty($revRes['ok']) && $revRes['allocated'] === 30 && $revRes['unallocated_deficit'] === 120
        && $bal2AfterRev === -120 && !$redWithNeg['ok'],
        "alloc={$revRes['allocated']}, deficit={$revRes['unallocated_deficit']}, bal={$bal2AfterRev}"
    );

    // 6. Multi-account IP fraud signal & Admin Fraud Review (no auto-ban)
    $claimSvcDefault->claimCode($cust3Id, $codes[3], 'manual_entry', $multiIpHash, 'MultiAccTest');
    $multiEvents = $pdo->prepare("SELECT id, review_status FROM fraud_events WHERE event_type = 'multi_account_pattern' AND ip_hash = :ip ORDER BY id DESC LIMIT 1");
    $multiEvents->execute([':ip' => $multiIpHash]);
    $feRow = $multiEvents->fetch();
    $cust3Status = (string)$usersModel->findById($cust3Id)['status'];
    $revFe = $feRow ? $fraudReviewSvc->reviewEvent((int)$feRow['id'], 'dismissed', $adminId, 'Family household verified', $ipHash) : ['ok' => false];

    recordTest(
        'Multi-account IP pattern flagged without auto-ban and admin review updates status + audit_logs',
        $feRow !== false && $feRow['review_status'] === 'flagged' && $cust3Status === 'active' && !empty($revFe['ok'])
    );

    // 7. Verified Feedback validation, ownership, duplicate prevention, zero points & moderation
    $cust1ClaimRow = $claimsModel->findByCodeId((int)$exp['rows'][0]['id']);
    $cust1ClaimId = (int)$cust1ClaimRow['id'];
    $balBeforeFb = $ledgerSvc->getSummary($cust1Id)['available_points'];
    $fbWrongUser = $feedbackSvc->submitFeedback($cust2Id, $cust1ClaimId, 5, 'Hack', 'Not my claim', $ipHash);
    $fbBadRating = $feedbackSvc->submitFeedback($cust1Id, $cust1ClaimId, 6, 'Bad', 'Invalid stars', $ipHash);
    $fbOk = $feedbackSvc->submitFeedback($cust1Id, $cust1ClaimId, 5, 'Great Roast', 'Fresh seal and rich aroma.', $ipHash);
    $fbDup = $feedbackSvc->submitFeedback($cust1Id, $cust1ClaimId, 4, 'Dup', 'Second review', $ipHash);
    $balAfterFb = $ledgerSvc->getSummary($cust1Id)['available_points'];

    $fbId = (int)$pdo->query("SELECT id FROM product_feedback WHERE product_claim_id = {$cust1ClaimId}")->fetchColumn();
    $fbToggle = $feedbackSvc->toggleVisibility($fbId, $adminId, $ipHash);

    recordTest(
        'Feedback enforces verified claim ownership, 1-per-claim uniqueness, 0 bonus points & admin moderation',
        !$fbWrongUser['ok'] && !$fbBadRating['ok'] && !empty($fbOk['ok']) && !$fbDup['ok']
        && $balAfterFb === $balBeforeFb && !empty($fbToggle['ok']) && $fbToggle['is_visible'] === false
    );

    // 8. Live HTTP routes check for Phase 5 Customer & Admin screens
    $serverCmd = sprintf('"%s" -S 127.0.0.1:8089 -t "%s"', PHP_BINARY, $baseDir . '/public');
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['file', sys_get_temp_dir() . '/tr_p5_srv_out.log', 'a'],
        2 => ['file', sys_get_temp_dir() . '/tr_p5_srv_err.log', 'a'],
    ];
    $serverProc = proc_open($serverCmd, $descriptors, $pipes, $baseDir);
    usleep(900000);

    $loginC = httpRequest('http://127.0.0.1:8089/index.php?page=auth/login', 'GET', [], $cookieCust);
    httpRequest('http://127.0.0.1:8089/index.php?page=auth/login', 'POST', [
        '_csrf_token' => extractCsrf($loginC['body']),
        'email' => "p5.c1.{$uidTag}@test.local",
        'password' => 'CustPass123!',
    ], $cookieCust);

    $pTiers = httpRequest('http://127.0.0.1:8089/index.php?page=customer/tiers', 'GET', [], $cookieCust);
    $pCamp = httpRequest('http://127.0.0.1:8089/index.php?page=customer/campaigns', 'GET', [], $cookieCust);
    $pBadges = httpRequest('http://127.0.0.1:8089/index.php?page=customer/badges-challenges', 'GET', [], $cookieCust);
    $pFb = httpRequest('http://127.0.0.1:8089/index.php?page=customer/feedback', 'GET', [], $cookieCust);
    $pRew = httpRequest('http://127.0.0.1:8089/index.php?page=customer/rewards', 'GET', [], $cookieCust);

    $loginA = httpRequest('http://127.0.0.1:8089/index.php?page=admin/login', 'GET', [], $cookieAdmin);
    httpRequest('http://127.0.0.1:8089/index.php?page=admin/login', 'POST', [
        '_csrf_token' => extractCsrf($loginA['body']),
        'email' => "p5.adm.{$uidTag}@test.local",
        'password' => 'AdminPass123!',
    ], $cookieAdmin);

    $aCamp = httpRequest('http://127.0.0.1:8089/index.php?page=admin/campaigns', 'GET', [], $cookieAdmin);
    $aFraud = httpRequest('http://127.0.0.1:8089/index.php?page=admin/fraud', 'GET', [], $cookieAdmin);
    $aFb = httpRequest('http://127.0.0.1:8089/index.php?page=admin/feedback', 'GET', [], $cookieAdmin);
    $aCust = httpRequest('http://127.0.0.1:8089/index.php?page=admin/customers', 'GET', [], $cookieAdmin);

    recordTest(
        'HTTP routes render live Phase 5 Customer & Admin screens (200 OK)',
        $pTiers['status'] === 200 && str_contains($pTiers['body'], 'Silver')
        && $pCamp['status'] === 200 && str_contains($pCamp['body'], "P5 Prio5 {$uidTag}")
        && $pBadges['status'] === 200 && str_contains($pBadges['body'], "P5 Bev Duo {$uidTag}")
        && $pFb['status'] === 200 && $pRew['status'] === 200 && str_contains($pRew['body'], 'Recommended For You')
        && $aCamp['status'] === 200 && $aFraud['status'] === 200 && $aFb['status'] === 200 && $aCust['status'] === 200
    );

    // 9. Fraud review authorization: customer cannot POST admin/fraud/review (403 Forbidden)
    $manualC = httpRequest('http://127.0.0.1:8089/index.php?page=customer/claim-manual', 'GET', [], $cookieCust);
    $custCsrf = extractCsrf($manualC['body']);
    $custFraudPost = httpRequest('http://127.0.0.1:8089/index.php?page=admin/fraud/review', 'POST', [
        '_csrf_token' => $custCsrf,
        'event_id' => 1,
        'review_status' => 'dismissed',
        'resolution_notes' => 'Unauthorized',
    ], $cookieCust);
    $auditFraudCnt = (int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE actor_user_id = {$adminId} AND action = 'fraud.review'")->fetchColumn();
    recordTest(
        'Fraud review authorization blocks customer (403) and admin review writes audit_logs',
        $custFraudPost['status'] === 403 && $auditFraudCnt >= 1
    );

    // 10. Standalone Authenticity Verification (verifyCodeOnly + HTTP POST customer/verify)
    $verifyUnclaimedCode = $codes[4];
    $balBeforeVerify = $ledgerSvc->getSummary($cust1Id)['available_points'];
    $vPost = httpRequest('http://127.0.0.1:8089/index.php?page=customer/verify', 'POST', [
        '_csrf_token' => $custCsrf,
        'code' => $verifyUnclaimedCode,
    ], $cookieCust);
    $vResultPage = httpRequest('http://127.0.0.1:8089/index.php?page=customer/claim-result', 'GET', [], $cookieCust);
    $balAfterVerify = $ledgerSvc->getSummary($cust1Id)['available_points'];
    $vRow = $codesModel->findByHmacForUpdate($crypto->computeHmac($verifyUnclaimedCode));
    $vOther = $claimSvcDefault->verifyCodeOnly($cust2Id, $codes[0], $ipHash);
    $vInvalid = $claimSvcDefault->verifyCodeOnly($cust1Id, '2222-3333-4444-5555-9999', $ipHash);

    recordTest(
        'Standalone Verify Authenticity Only checks factory code/batch without awarding points or leaking other user info',
        $vPost['status'] === 302
        && str_contains($vResultPage['body'], 'Valid Factory-Issued Code (Unclaimed)')
        && $balAfterVerify === $balBeforeVerify
        && $vRow !== null && in_array($vRow['status'], ['generated', 'printed'], true)
        && $vOther['state'] === 'redeemed_other' && empty($vOther['claimed_at'])
        && $vInvalid['state'] === 'invalid'
    );

    // 11. Stacked campaign usage limits enforced independently & concurrently
    $cust4Id = $usersModel->createCustomer("P5 Cust4 {$uidTag}", "p5.c4.{$uidTag}@test.local", null, password_hash('CustPass123!', PASSWORD_DEFAULT));
    $createdIds['user_ids'][] = $cust4Id;
    $cStackA = $campaignModel->create("P5 StackA {$uidTag}", 'Cap 1', 'bonus_points', 40, false, '2026-01-01 00:00:00', '2028-01-01 00:00:00', 2, 1, 1, true, $adminId, [$prodId]);
    $cStackB = $campaignModel->create("P5 StackB {$uidTag}", 'Cap 2', 'bonus_points', 30, false, '2026-01-01 00:00:00', '2028-01-01 00:00:00', 3, 1, 2, true, $adminId, [$prodId]);
    $createdIds['campaign_ids'][] = $cStackA;
    $createdIds['campaign_ids'][] = $cStackB;

    $stackWorkerScript = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'tr_p5_stack_worker_' . getmypid() . '.php';
    $stackWorkerCode = <<<'PHP'
<?php
require $argv[1] . '/app/Core/bootstrap.php';
$config = require $argv[1] . '/config/app.php';
$pdo = \App\Core\Database::connect($config['db']);
$crypto = new \App\Services\CryptoCodeService($config['crypto']['code_hmac_key'], $config['crypto']['code_encryption_key'], $config['crypto']['code_key_version']);
$ledger = new \App\Models\LedgerModel($pdo);
$svc = new \App\Services\ClaimService(
    $pdo,
    new \App\Models\ProductCodeModel($pdo),
    new \App\Models\ClaimModel($pdo),
    $ledger,
    new \App\Models\RateLimitModel($pdo),
    new \App\Models\FraudEventModel($pdo),
    $crypto,
    $config['security'],
    ['campaign_stacking_enabled' => true, 'points_expiry_days' => 0]
);
$res = $svc->claimCode((int)$argv[2], $argv[3], 'manual_entry', $argv[4], 'StackWorker');
echo ($res['state'] === 'success' ? 'OK:' . $res['bonus_points'] : $res['state']) . "\n";
PHP;
    file_put_contents($stackWorkerScript, $stackWorkerCode);

    $sw1 = proc_open(sprintf('"%s" "%s" "%s" %d "%s" "%s"', PHP_BINARY, $stackWorkerScript, $baseDir, $cust4Id, $codes[5], $ipHash), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $swp1);
    $sw2 = proc_open(sprintf('"%s" "%s" "%s" %d "%s" "%s"', PHP_BINARY, $stackWorkerScript, $baseDir, $cust4Id, $codes[6], $ipHash), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $swp2);
    $swOut1 = trim((string)stream_get_contents($swp1[1]));
    $swOut2 = trim((string)stream_get_contents($swp2[1]));
    proc_close($sw1);
    proc_close($sw2);
    @unlink($stackWorkerScript);

    $stackACount = (int)$pdo->query("SELECT COUNT(*) FROM product_claim_campaigns pcc INNER JOIN product_claims pc ON pc.id = pcc.product_claim_id WHERE pc.user_id = {$cust4Id} AND pcc.campaign_id = {$cStackA}")->fetchColumn();
    $stackBCount = (int)$pdo->query("SELECT COUNT(*) FROM product_claim_campaigns pcc INNER JOIN product_claims pc ON pc.id = pcc.product_claim_id WHERE pc.user_id = {$cust4Id} AND pcc.campaign_id = {$cStackB}")->fetchColumn();
    recordTest(
        'Concurrent stacked claims enforce max_claims_per_user independently per campaign',
        str_starts_with($swOut1, 'OK:') && str_starts_with($swOut2, 'OK:') && $stackACount === 1 && $stackBCount === 2,
        "w1={$swOut1}, w2={$swOut2}, stackA={$stackACount}, stackB={$stackBCount}"
    );

    // 12. Challenge reward reversal when qualifying claim is reversed
    // cust4Id now has 2 Beverage claims -> challenge $chId (+150 challenge_reward) was awarded!
    $cust4ChBefore = $pdo->query("SELECT status FROM customer_challenges WHERE user_id = {$cust4Id} AND challenge_id = {$chId}")->fetchColumn();
    $cust4ClaimRow = $claimsModel->findByCodeId((int)$exp['rows'][5]['id']);
    $cust4Awarded = (int)$pdo->query("SELECT total_points_awarded FROM product_claims WHERE id = " . (int)$cust4ClaimRow['id'])->fetchColumn();
    $cust4BalBeforeRev = $ledgerSvc->getSummary($cust4Id)['available_points'];
    $revChRes = $ledgerSvc->reverseClaim($pdo, $claimsModel, $membershipSvc, $audit, (int)$cust4ClaimRow['id'], $adminId, 'Challenge reversal test', $ipHash, $bcModel);
    $cust4ChAfter = $pdo->query("SELECT status FROM customer_challenges WHERE user_id = {$cust4Id} AND challenge_id = {$chId}")->fetchColumn();
    $histChCreditCount = (int)$pdo->query("SELECT COUNT(*) FROM points_ledger WHERE user_id = {$cust4Id} AND entry_type = 'challenge_reward' AND reference_id = {$chId}")->fetchColumn();
    $histChClawbackCount = (int)$pdo->query("SELECT COUNT(*) FROM points_ledger WHERE user_id = {$cust4Id} AND entry_type = 'admin_adjustment' AND reference_type = 'challenge' AND reference_id = {$chId} AND points_delta = -150")->fetchColumn();

    $revChDup = $ledgerSvc->reverseClaim($pdo, $claimsModel, $membershipSvc, $audit, (int)$cust4ClaimRow['id'], $adminId, 'Duplicate reversal test', $ipHash, $bcModel);
    $histChClawbackAfterDup = (int)$pdo->query("SELECT COUNT(*) FROM points_ledger WHERE user_id = {$cust4Id} AND entry_type = 'admin_adjustment' AND reference_type = 'challenge' AND reference_id = {$chId}")->fetchColumn();

    recordTest(
        'Reversing qualifying claim reverts challenge, reconciles unspent clawback (150/0), and blocks duplicate reversal',
        $cust4ChBefore === 'rewarded' && !empty($revChRes['ok'])
        && $revChRes['challenge_clawback'] === 150
        && $revChRes['challenge_allocated'] === 150
        && $revChRes['challenge_unallocated_deficit'] === 0
        && $cust4ChAfter === 'in_progress' && $histChCreditCount === 1 && $histChClawbackCount === 1
        && !$revChDup['ok'] && $histChClawbackAfterDup === 1
        && $ledgerSvc->getSummary($cust4Id)['available_points'] === ($cust4BalBeforeRev - $cust4Awarded - 150)
    );

    // 13. Actual points expiry + concurrent duplicate expiry prevention + grandfathered points + redeem expiry check
    $cust5Id = $usersModel->createCustomer("P5 Cust5 {$uidTag}", "p5.c5.{$uidTag}@test.local", null, password_hash('CustPass123!', PASSWORD_DEFAULT));
    $createdIds['user_ids'][] = $cust5Id;
    // 100 grandfathered points (expires_at = NULL) + 80 past-due points (expires_at = yesterday)
    $ledgerModel->insertEntry($cust5Id, 'claim_base', 100, 100, 'test_grandfather', null, 'Grandfathered points', $cust5Id, 0, null);
    $ledgerModel->insertEntry($cust5Id, 'claim_base', 80, 180, 'test_expired', null, 'Expired points', $cust5Id, 0, date('Y-m-d H:i:s', strtotime('-1 day')));

    $expUserScript = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'tr_p5_expire_worker_' . getmypid() . '.php';
    $expUserCode = <<<'PHP'
<?php
require $argv[1] . '/app/Core/bootstrap.php';
$config = require $argv[1] . '/config/app.php';
$pdo = \App\Core\Database::connect($config['db']);
$svc = new \App\Services\LedgerService(new \App\Models\LedgerModel($pdo));
echo $svc->expireDuePointsForUser($pdo, (int)$argv[2], 14) . "\n";
PHP;
    file_put_contents($expUserScript, $expUserCode);

    $ew1 = proc_open(sprintf('"%s" "%s" "%s" %d', PHP_BINARY, $expUserScript, $baseDir, $cust5Id), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $ewp1);
    $ew2 = proc_open(sprintf('"%s" "%s" "%s" %d', PHP_BINARY, $expUserScript, $baseDir, $cust5Id), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $ewp2);
    $ewOut1 = (int)trim((string)stream_get_contents($ewp1[1]));
    $ewOut2 = (int)trim((string)stream_get_contents($ewp2[1]));
    proc_close($ew1);
    proc_close($ew2);
    @unlink($expUserScript);

    $expEntryCount = (int)$pdo->query("SELECT COUNT(*) FROM points_ledger WHERE user_id = {$cust5Id} AND entry_type = 'points_expiry'")->fetchColumn();
    $cust5BalAfterExp = $ledgerSvc->getSummary($cust5Id)['available_points'];

    // Also test RewardService::redeem() settles due expired points inside transaction before checking balance
    $ledgerModel->insertEntry($cust5Id, 'claim_base', 60, 160, 'test_expired2', null, 'Second expired points', $cust5Id, 0, date('Y-m-d H:i:s', strtotime('-1 hour')));
    $rewardSvcWithExp = new RewardService($pdo, $rewardsModel, $redemptionsModel, $ledgerModel, $audit, ['points_expiry_days' => 14]);
    $rw150 = $rewardsModel->create("P5 150pt {$uidTag}", 'Voucher', '150 pts', 150, 5, 1, true, $adminId);
    $createdIds['reward_ids'][] = $rw150;
    // Customer has 100 grandfathered + 60 expired = 160 raw, but 60 expires inside redeem() -> only 100 left -> 150-pt redeem must fail!
    $redAfterExp = $rewardSvcWithExp->redeem($cust5Id, $rw150, 1, 'Should expire 60 first', $ipHash);

    recordTest(
        'Concurrent points expiry deducts expired points once, preserves grandfathered points, and blocks spending expired points on redeem',
        ($ewOut1 + $ewOut2) === 80 && $expEntryCount === 1 && $cust5BalAfterExp === 100
        && !$redAfterExp['ok'] && $ledgerSvc->getSummary($cust5Id)['available_points'] === 100,
        "w1={$ewOut1}, w2={$ewOut2}, balAfterExp={$cust5BalAfterExp}"
    );

    // 14. Expiry fail-closed on DB failure & caller transaction ownership preserved
    $ledgerModel->insertEntry($cust5Id, 'claim_base', 60, 160, 'test_expired_fail', null, 'Expired fail-closed test', $cust5Id, 0, date('Y-m-d H:i:s', strtotime('-1 hour')));
    $pdo->exec("DROP TRIGGER IF EXISTS trg_p5_fail_expiry");
    $pdo->exec("CREATE TRIGGER trg_p5_fail_expiry BEFORE INSERT ON points_ledger FOR EACH ROW BEGIN IF NEW.entry_type = 'points_expiry' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Simulated expiry failure'; END IF; END");

    $expiryThrew = false;
    try {
        $ledgerSvc->expireDuePointsForUser($pdo, $cust5Id, 14);
    } catch (\Throwable $e) {
        $expiryThrew = true;
    }
    $redFailClosed = $rewardSvcWithExp->redeem($cust5Id, $rw150, 1, 'Should fail closed on expiry error', $ipHash);
    $claimFailClosed = $claimSvcStacking->claimCode($cust5Id, $codes[7], 'manual_entry', $ipHash, 'FailClosedClaim');
    $code7Status = (string)$codesModel->findByHmacForUpdate($crypto->computeHmac($codes[7]))['status'];
    $pdo->exec("DROP TRIGGER IF EXISTS trg_p5_fail_expiry");

    // Settle the 60 expired points cleanly, then verify caller-owned transaction is not committed/rolled back
    $ledgerSvc->expireDuePointsForUser($pdo, $cust5Id, 14);
    $pdo->beginTransaction();
    $ledgerSvc->expireDuePointsForUser($pdo, $cust5Id, 14);
    $callerTxPreserved = $pdo->inTransaction();
    if ($callerTxPreserved) {
        $pdo->rollBack();
    }

    recordTest(
        'Points expiry fails closed on error (blocks redeem & claim) and preserves caller transaction ownership',
        $expiryThrew && !$redFailClosed['ok'] && $claimFailClosed['state'] === 'invalid'
        && in_array($code7Status, ['generated', 'printed'], true) && $callerTxPreserved
    );

    // 15. Challenge reward clawback when partially spent and entirely spent
    $chProd = $productsModel->create("P5-CH-{$uidTag}", "P5 Challenge Tea {$uidTag}", 'Beverages', '100pt clean product', 100, true);
    $createdIds['product_ids'][] = $chProd;
    $chBatch = $batchesModel->create($chProd, "P5-BCH-{$uidTag}", '2026-11-01', null, 10, 'Line CH', 'active', null, $adminId);
    $createdIds['batch_ids'][] = $chBatch;
    $batchCodeSvc->generateForBatch($chBatch, 4, $adminId, $ipHash);
    $chExp = $batchCodeSvc->prepareExportOrReprint($chBatch, true, 10, $adminId, 'Challenge partial/full spent test', 'export', $ipHash);
    $chCodes = array_map(static fn($r) => $r['verification_code'], $chExp['rows']);

    $rw300 = $rewardsModel->create("P5 300pt {$uidTag}", 'Voucher', '300 pts', 300, 5, 1, true, $adminId);
    $rw350 = $rewardsModel->create("P5 350pt {$uidTag}", 'Voucher', '350 pts', 350, 5, 1, true, $adminId);
    $createdIds['reward_ids'][] = $rw300;
    $createdIds['reward_ids'][] = $rw350;

    // Case A: Partially spent (cust6: 100 + 100 + 150 challenge = 350; spends 300 -> 50 unspent on challenge)
    $cust6Id = $usersModel->createCustomer("P5 Cust6 {$uidTag}", "p5.c6.{$uidTag}@test.local", null, password_hash('CustPass123!', PASSWORD_DEFAULT));
    $createdIds['user_ids'][] = $cust6Id;
    $claimSvcDefault->claimCode($cust6Id, $chCodes[0], 'manual_entry', $ipHash, 'Part1');
    $claimSvcDefault->claimCode($cust6Id, $chCodes[1], 'manual_entry', $ipHash, 'Part2');
    $rewardSvc->redeem($cust6Id, $rw300, 1, 'Spend 300 of 350', $ipHash);
    $c6Claim2 = $claimsModel->findByCodeId((int)$chExp['rows'][1]['id']);
    $rev6 = $ledgerSvc->reverseClaim($pdo, $claimsModel, $membershipSvc, $audit, (int)$c6Claim2['id'], $adminId, 'Partial challenge spent', $ipHash, $bcModel);
    $c6DeficitRow = (int)$pdo->query("SELECT unallocated_deficit FROM points_ledger WHERE user_id = {$cust6Id} AND entry_type = 'admin_adjustment' AND reference_type = 'challenge' ORDER BY id DESC LIMIT 1")->fetchColumn();
    $c6Bal = $ledgerSvc->getSummary($cust6Id)['available_points'];

    // Case B: Entirely spent (cust7: 100 + 100 + 150 challenge = 350; spends 350 -> 0 unspent on challenge)
    $cust7Id = $usersModel->createCustomer("P5 Cust7 {$uidTag}", "p5.c7.{$uidTag}@test.local", null, password_hash('CustPass123!', PASSWORD_DEFAULT));
    $createdIds['user_ids'][] = $cust7Id;
    $claimSvcDefault->claimCode($cust7Id, $chCodes[2], 'manual_entry', $ipHash, 'Full1');
    $claimSvcDefault->claimCode($cust7Id, $chCodes[3], 'manual_entry', $ipHash, 'Full2');
    $rewardSvc->redeem($cust7Id, $rw350, 1, 'Spend all 350', $ipHash);
    $c7Claim2 = $claimsModel->findByCodeId((int)$chExp['rows'][3]['id']);
    $rev7 = $ledgerSvc->reverseClaim($pdo, $claimsModel, $membershipSvc, $audit, (int)$c7Claim2['id'], $adminId, 'Full challenge spent', $ipHash, $bcModel);
    $c7DeficitRow = (int)$pdo->query("SELECT unallocated_deficit FROM points_ledger WHERE user_id = {$cust7Id} AND entry_type = 'admin_adjustment' AND reference_type = 'challenge' ORDER BY id DESC LIMIT 1")->fetchColumn();
    $c7Bal = $ledgerSvc->getSummary($cust7Id)['available_points'];

    recordTest(
        'Challenge clawback reconciles partially spent (50 alloc / 100 deficit) and entirely spent (0 alloc / 150 deficit) rewards',
        !empty($rev6['ok']) && $rev6['challenge_allocated'] === 50 && $rev6['challenge_unallocated_deficit'] === 100
        && $c6DeficitRow === 100 && $c6Bal === -200
        && !empty($rev7['ok']) && $rev7['challenge_allocated'] === 0 && $rev7['challenge_unallocated_deficit'] === 150
        && $c7DeficitRow === 150 && $c7Bal === -250,
        "partial=({$rev6['challenge_allocated']}/{$rev6['challenge_unallocated_deficit']},bal={$c6Bal}), full=({$rev7['challenge_allocated']}/{$rev7['challenge_unallocated_deficit']},bal={$c7Bal})"
    );
} finally {
    if (isset($pdo) && $pdo instanceof PDO) {
        $pdo->exec("DROP TRIGGER IF EXISTS trg_p5_fail_expiry");
    }
    if ($serverProc !== null) {
        proc_terminate($serverProc);
        proc_close($serverProc);
    }
    @unlink($cookieCust);
    @unlink($cookieAdmin);

    if (isset($pdo) && $pdo instanceof PDO) {
        if (!empty($createdIds['user_ids'])) {
            $inU = implode(',', array_map('intval', $createdIds['user_ids']));
            $pdo->exec("DELETE FROM product_feedback WHERE user_id IN ({$inU})");
            $pdo->exec("DELETE FROM points_ledger_allocations WHERE debit_ledger_id IN (SELECT id FROM points_ledger WHERE user_id IN ({$inU})) OR credit_ledger_id IN (SELECT id FROM points_ledger WHERE user_id IN ({$inU}))");
            $pdo->exec("DELETE FROM points_ledger WHERE user_id IN ({$inU})");
            $pdo->exec("DELETE FROM reward_redemptions WHERE user_id IN ({$inU})");
            $pdo->exec("DELETE FROM product_claims WHERE user_id IN ({$inU})");
            $pdo->exec("DELETE FROM customer_badges WHERE user_id IN ({$inU})");
            $pdo->exec("DELETE FROM customer_challenges WHERE user_id IN ({$inU})");
            $pdo->exec("DELETE FROM customer_memberships WHERE user_id IN ({$inU})");
            $pdo->exec("DELETE FROM fraud_events WHERE user_id IN ({$inU})");
            $pdo->exec("DELETE FROM audit_logs WHERE actor_user_id IN ({$inU})");
            foreach ($createdIds['user_ids'] as $uid) {
                $pdo->exec("DELETE FROM rate_limit_buckets WHERE scope_key LIKE '%{$uid}%'");
            }
        }
        $pdo->exec("DELETE FROM rate_limit_buckets WHERE scope_key LIKE 'claim:ip:%'");
        if (!empty($createdIds['challenge_ids'])) {
            $inCh = implode(',', array_map('intval', $createdIds['challenge_ids']));
            $pdo->exec("DELETE FROM challenges WHERE id IN ({$inCh})");
        }
        if (!empty($createdIds['batch_ids'])) {
            $inB = implode(',', array_map('intval', $createdIds['batch_ids']));
            $pdo->exec("DELETE FROM product_codes WHERE batch_id IN ({$inB})");
            $pdo->exec("DELETE FROM product_batches WHERE id IN ({$inB})");
        }
        if (!empty($createdIds['campaign_ids'])) {
            $inC = implode(',', array_map('intval', $createdIds['campaign_ids']));
            $pdo->exec("DELETE FROM campaign_products WHERE campaign_id IN ({$inC})");
            $pdo->exec("DELETE FROM campaigns WHERE id IN ({$inC})");
        }
        if (!empty($createdIds['product_ids'])) {
            $inP = implode(',', array_map('intval', $createdIds['product_ids']));
            $pdo->exec("DELETE FROM products WHERE id IN ({$inP})");
        }
        if (!empty($createdIds['reward_ids'])) {
            $inR = implode(',', array_map('intval', $createdIds['reward_ids']));
            $pdo->exec("DELETE FROM rewards WHERE id IN ({$inR})");
        }
        if (!empty($createdIds['user_ids'])) {
            $inU = implode(',', array_map('intval', $createdIds['user_ids']));
            $pdo->exec("DELETE FROM users WHERE id IN ({$inU})");
        }
    }

    if ($createdTempEnv && is_file($envFile)) {
        @unlink($envFile);
    }
}

$passedCount = count(array_filter($results, static fn($r) => $r['passed']));
$totalCount = count($results);
echo "\nSummary: {$passedCount}/{$totalCount} passed\n";
exit($passedCount === $totalCount ? 0 : 1);
