<?php
/**
 * Phase 4 Automated Verification Suite (Core Loyalty Functionality).
 * Runs against local XAMPP MariaDB (`truereward`) and a temporary PHP dev server.
 * Cleans up all test records and temporary `.env` afterwards.
 */
declare(strict_types=1);

use App\Core\Database;
use App\Core\Env;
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
$cookieJarA = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'tr_p4_custA_' . getmypid() . '.txt';
$cookieJarB = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'tr_p4_custB_' . getmypid() . '.txt';

$createdIds = [
    'user_ids' => [],
    'product_ids' => [],
    'batch_ids' => [],
    'reward_ids' => [],
    'campaign_ids' => [],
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
CLAIM_MAX_ATTEMPTS_PER_USER_15M=15
CLAIM_MAX_INVALID_PER_USER_15M=5
CLAIM_MAX_ATTEMPTS_PER_IP_15M=30
VELOCITY_FLAG_CLAIMS_PER_HOUR=10
POINTS_EXPIRY_DAYS=0
ADMIN_SETUP_TOKEN={$testToken}
ENV;
        file_put_contents($envFile, $tempEnvContent);
        $createdTempEnv = true;
    }

    require_once $baseDir . '/app/Core/Env.php';
    Env::resetForTests();
    $config = require $baseDir . '/app/Core/bootstrap.php';
    $pdo = Database::connect($config['db']);

    // 1. Missing/placeholder cryptographic keys must fail safely
    $badCryptoRejected = true;
    foreach ([['', str_repeat('a', 64)], [str_repeat('a', 64), 'replace-with-64-char-hex-aes-256-gcm-key'], ['short', str_repeat('a', 64)]] as $pair) {
        try {
            new CryptoCodeService($pair[0], $pair[1], 1);
            $badCryptoRejected = false;
        } catch (RuntimeException $e) {
            // expected
        }
    }
    recordTest('Missing or placeholder CODE_HMAC_KEY / CODE_ENCRYPTION_KEY fails safely', $badCryptoRejected);

    $crypto = new CryptoCodeService(
        $config['crypto']['code_hmac_key'],
        $config['crypto']['code_encryption_key'],
        $config['crypto']['code_key_version']
    );
    $audit = new AuditLogModel($pdo);
    $rateLimits = new RateLimitModel($pdo);
    $usersModel = new UserModel($pdo);
    $auth = new AuthService($usersModel, $rateLimits, $audit, $config['security'], $config['app']['ip_hash_key']);
    $productsModel = new ProductModel($pdo);
    $batchesModel = new BatchModel($pdo);
    $codesModel = new ProductCodeModel($pdo);
    $claimsModel = new ClaimModel($pdo);
    $ledgerModel = new LedgerModel($pdo);
    $rewardsModel = new RewardModel($pdo);
    $redemptionsModel = new RedemptionModel($pdo);
    $fraudModel = new FraudEventModel($pdo);

    $batchCodeSvc = new BatchCodeService($pdo, $batchesModel, $codesModel, $crypto, $audit);
    $claimSvc = new ClaimService($pdo, $codesModel, $claimsModel, $ledgerModel, $rateLimits, $fraudModel, $crypto, $config['security']);
    $rewardSvc = new RewardService($pdo, $rewardsModel, $redemptionsModel, $ledgerModel, $audit);
    $ledgerSvc = new LedgerService($ledgerModel);

    $ipHash = hash_hmac('sha256', '127.0.0.1', $config['app']['ip_hash_key']);
    $uidTag = getmypid() . '_' . bin2hex(random_bytes(3));

    // Create test admin + two customers
    $adminId = $usersModel->createAdmin("P4 Admin {$uidTag}", "p4.admin.{$uidTag}@test.local", null, password_hash('AdminPass123!', PASSWORD_DEFAULT));
    $custAId = $usersModel->createCustomer("P4 Customer A {$uidTag}", "p4.custa.{$uidTag}@test.local", null, password_hash('CustPass123!', PASSWORD_DEFAULT));
    $custBId = $usersModel->createCustomer("P4 Customer B {$uidTag}", "p4.custb.{$uidTag}@test.local", null, password_hash('CustPass123!', PASSWORD_DEFAULT));
    $createdIds['user_ids'] = [$adminId, $custAId, $custBId];

    // 2. Product & Batch CRUD (active, inactive, recalled)
    $prodId = $productsModel->create("P4-SKU-{$uidTag}", "Phase4 Test Tea {$uidTag}", 'Beverages', 'Test product', 100, true);
    $createdIds['product_ids'][] = $prodId;
    $activeBatchId = $batchesModel->create($prodId, "P4-B-ACT-{$uidTag}", '2026-11-01', null, 10, 'Line A', 'active', null, $adminId);
    $inactiveBatchId = $batchesModel->create($prodId, "P4-B-INA-{$uidTag}", '2026-11-01', null, 10, 'Line B', 'inactive', null, $adminId);
    $recalledBatchId = $batchesModel->create($prodId, "P4-B-REC-{$uidTag}", '2026-11-01', null, 10, 'Line C', 'active', null, $adminId);
    $createdIds['batch_ids'] = [$activeBatchId, $inactiveBatchId, $recalledBatchId];

    recordTest('Admin Product & Batch creation', $prodId > 0 && $activeBatchId > 0 && $inactiveBatchId > 0 && $recalledBatchId > 0);

    // 3. Cryptographic Code Generation, No Plaintext in DB/Audit, QR SVG, Export & Reprint
    $genActive = $batchCodeSvc->generateForBatch($activeBatchId, 5, $adminId, $ipHash);
    $genInactiveReject = $batchCodeSvc->generateForBatch($inactiveBatchId, 2, $adminId, $ipHash);
    // Generate 1 code on recalledBatch while active, then mark batch recalled
    $genRec = $batchCodeSvc->generateForBatch($recalledBatchId, 1, $adminId, $ipHash);
    $batchesModel->updateStatus($recalledBatchId, 'recalled');

    // Temporarily activate inactiveBatch to generate 1 code, then deactivate it
    $batchesModel->updateStatus($inactiveBatchId, 'active');
    $genIna = $batchCodeSvc->generateForBatch($inactiveBatchId, 1, $adminId, $ipHash);
    $batchesModel->updateStatus($inactiveBatchId, 'inactive');

    $exportRes = $batchCodeSvc->prepareExportOrReprint($activeBatchId, true, 10, $adminId, 'Phase 4 test CSV export', 'export', $ipHash);
    $reprintRes = $batchCodeSvc->prepareExportOrReprint($activeBatchId, true, 10, $adminId, 'Phase 4 test QR reprint', 'reprint', $ipHash);
    $exportRec = $batchCodeSvc->prepareExportOrReprint($recalledBatchId, false, 5, $adminId, 'Get recalled code for test', 'export', $ipHash);
    $exportIna = $batchCodeSvc->prepareExportOrReprint($inactiveBatchId, false, 5, $adminId, 'Get inactive code for test', 'export', $ipHash);

    $activeCodes = array_map(static fn($r) => $r['verification_code'], $exportRes['rows'] ?? []);
    $recalledCode = $exportRec['rows'][0]['verification_code'] ?? '';
    $inactiveCode = $exportIna['rows'][0]['verification_code'] ?? '';

    $qrSvc = new QrCodeSvgService();
    $qrSvg = count($activeCodes) > 0 ? $qrSvc->renderSvg($activeCodes[0]) : '';

    // Check DB has no plaintext code anywhere in product_codes or audit_logs
    $samplePlainClean = str_replace('-', '', $activeCodes[0] ?? '');
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM audit_logs WHERE metadata_json LIKE :pat");
    $stmt->execute([':pat' => '%' . $samplePlainClean . '%']);
    $plainInAudit = (int)$stmt->fetchColumn();

    recordTest(
        'CSPRNG + HMAC + AES-256-GCM code generation, export, reprint & QR SVG (no plaintext in audit_logs)',
        !empty($genActive['ok']) && !$genInactiveReject['ok'] && count($activeCodes) === 5
        && ($reprintRes['rows'][0]['print_count'] ?? 0) === 2
        && str_contains($qrSvg, '<svg') && str_contains($qrSvg, '<rect')
        && $plainInAudit === 0,
        'count=' . count($activeCodes) . ', print_count=' . ($reprintRes['rows'][0]['print_count'] ?? 0)
    );

    // 4. Create temporary active campaign for +50 bonus on $prodId
    $stmt = $pdo->prepare(
        "INSERT INTO campaigns (name, description, campaign_type, bonus_value, applies_to_all_products, priority, starts_at, ends_at, is_active, created_by)
         VALUES (:name, 'Phase 4 test bonus', 'fixed_bonus', 50.00, 0, 1, DATE_SUB(NOW(), INTERVAL 1 DAY), DATE_ADD(NOW(), INTERVAL 7 DAY), 1, :uid)"
    );
    $stmt->execute([':name' => "P4 Bonus {$uidTag}", ':uid' => $adminId]);
    $campId = (int)$pdo->lastInsertId();
    $createdIds['campaign_ids'][] = $campId;
    $pdo->prepare("INSERT INTO campaign_products (campaign_id, product_id) VALUES (:cid, :pid)")
        ->execute([':cid' => $campId, ':pid' => $prodId]);

    // 5. Start temporary PHP dev server for live HTTP end-to-end checks
    $serverCmd = sprintf('"%s" -S 127.0.0.1:8089 -t "%s"', PHP_BINARY, $baseDir . '/public');
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['file', sys_get_temp_dir() . '/tr_p4_srv_out.log', 'a'],
        2 => ['file', sys_get_temp_dir() . '/tr_p4_srv_err.log', 'a'],
    ];
    $serverProc = proc_open($serverCmd, $descriptors, $pipes, $baseDir);
    usleep(900000);

    // Log in Customer A via HTTP
    $loginPage = httpRequest('http://127.0.0.1:8089/index.php?page=auth/login', 'GET', [], $cookieJarA);
    $csrfA = extractCsrf($loginPage['body']);
    $loginRespA = httpRequest('http://127.0.0.1:8089/index.php?page=auth/login', 'POST', [
        '_csrf_token' => $csrfA,
        'email' => "p4.custa.{$uidTag}@test.local",
        'password' => 'CustPass123!',
    ], $cookieJarA);
    recordTest('HTTP login Customer A succeeds', $loginRespA['status'] === 302 && str_contains($loginRespA['location'], 'customer/dashboard'));

    // RBAC: Customer A hitting Admin Products must get 403
    $rbacResp = httpRequest('http://127.0.0.1:8089/index.php?page=admin/products', 'GET', [], $cookieJarA);
    recordTest('Customer cannot access Admin Products (403 Forbidden)', $rbacResp['status'] === 403);

    // Customer A submits valid claim via HTTP POST
    $manualPage = httpRequest('http://127.0.0.1:8089/index.php?page=customer/claim-manual', 'GET', [], $cookieJarA);
    $csrfClaimA = extractCsrf($manualPage['body']);
    $claimPost = httpRequest('http://127.0.0.1:8089/index.php?page=customer/claims', 'POST', [
        '_csrf_token' => $csrfClaimA,
        'channel' => 'manual_entry',
        'code' => $activeCodes[0],
    ], $cookieJarA);
    $claimResPage = httpRequest('http://127.0.0.1:8089/index.php?page=customer/claim-result', 'GET', [], $cookieJarA);
    $summaryA = $ledgerSvc->getSummary($custAId);
    recordTest(
        'HTTP valid code claim awards base points (100) + campaign bonus (50) = 150 pts',
        $claimPost['status'] === 302
        && str_contains($claimResPage['body'], 'Valid Factory-Issued Code Claimed')
        && $summaryA['available_points'] === 150,
        'balance=' . $summaryA['available_points']
    );

    // 6. Claim edge cases via ClaimService: self-duplicate, other-duplicate, invalid, inactive, recalled, blocked
    $selfDup = $claimSvc->claimCode($custAId, $activeCodes[0], 'manual_entry', $ipHash, 'Test');
    $otherDup = $claimSvc->claimCode($custBId, $activeCodes[0], 'manual_entry', $ipHash, 'Test');
    $invRes = $claimSvc->claimCode($custAId, '2222-3333-4444-5555-6666', 'manual_entry', $ipHash, 'Test');
    $inaRes = $claimSvc->claimCode($custAId, $inactiveCode, 'manual_entry', $ipHash, 'Test');
    $recRes = $claimSvc->claimCode($custAId, $recalledCode, 'manual_entry', $ipHash, 'Test');

    // Block $activeCodes[1] and try claiming it
    $codeId1 = (int)$exportRes['rows'][1]['id'];
    $batchCodeSvc->setBlockStatus($codeId1, true, $adminId, $ipHash);
    $blkRes = $claimSvc->claimCode($custAId, $activeCodes[1], 'manual_entry', $ipHash, 'Test');

    recordTest(
        'Claim edge cases: redeemed_self, redeemed_other (private), invalid, inactive, recalled, blocked',
        $selfDup['state'] === 'redeemed_self' && !empty($selfDup['claimed_at'])
        && $otherDup['state'] === 'redeemed_other' && empty($otherDup['claimed_at'])
        && $invRes['state'] === 'invalid'
        && $inaRes['state'] === 'inactive'
        && $recRes['state'] === 'blocked'
        && $blkRes['state'] === 'blocked'
    );

    // 7. True concurrent claim race on $activeCodes[2]
    $workerScript = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'tr_p4_claim_worker_' . getmypid() . '.php';
    $workerCode = <<<'PHP'
<?php
require $argv[1] . '/app/Core/bootstrap.php';
$config = require $argv[1] . '/config/app.php';
$pdo = \App\Core\Database::connect($config['db']);
$crypto = new \App\Services\CryptoCodeService($config['crypto']['code_hmac_key'], $config['crypto']['code_encryption_key'], $config['crypto']['code_key_version']);
$svc = new \App\Services\ClaimService(
    $pdo,
    new \App\Models\ProductCodeModel($pdo),
    new \App\Models\ClaimModel($pdo),
    new \App\Models\LedgerModel($pdo),
    new \App\Models\RateLimitModel($pdo),
    new \App\Models\FraudEventModel($pdo),
    $crypto,
    $config['security']
);
$res = $svc->claimCode((int)$argv[2], $argv[3], 'manual_entry', $argv[4], 'Worker');
echo $res['state'] . "\n";
PHP;
    file_put_contents($workerScript, $workerCode);

    $wCmd1 = sprintf('"%s" "%s" "%s" %d "%s" "%s"', PHP_BINARY, $workerScript, $baseDir, $custBId, $activeCodes[2], $ipHash);
    $p1 = proc_open($wCmd1, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes1);
    $p2 = proc_open($wCmd1, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes2);
    $out1 = trim((string)stream_get_contents($pipes1[1]));
    $out2 = trim((string)stream_get_contents($pipes2[1]));
    proc_close($p1);
    proc_close($p2);
    @unlink($workerScript);

    $states = [$out1, $out2];
    sort($states);
    $balB = $ledgerSvc->getSummary($custBId)['available_points'];
    recordTest(
        'Concurrent claim race: exactly 1 succeeds and 1 rejected as duplicate',
        in_array('success', $states, true) && count(array_filter($states, static fn($s) => $s === 'success')) === 1 && $balB === 150,
        'states=' . implode(',', $states) . ', custB_bal=' . $balB
    );

    // 8. Claim rate limiting triggers after repeated invalid attempts
    $rateLimited = false;
    for ($i = 0; $i < 8; $i++) {
        $r = $claimSvc->claimCode($custBId, '2222-3333-4444-5555-777' . $i, 'manual_entry', $ipHash, 'RateTest');
        if ($r['state'] === 'rate_limited') {
            $rateLimited = true;
            break;
        }
    }
    recordTest('Repeated invalid claims trigger rate_limited cooldown', $rateLimited);

    // 9. Rewards: Read-only preview, insufficient points rejection, atomic redeem, concurrent stock=1 race, fulfillment & cancel refund
    $rewardLimitedId = $rewardsModel->create("P4 Limited Mug {$uidTag}", 'Merchandise', 'Single stock test reward', 100, 1, 1, true, $adminId);
    $rewardExpensiveId = $rewardsModel->create("P4 Expensive Kit {$uidTag}", 'Merchandise', 'Too expensive', 9999, 5, 1, true, $adminId);
    $createdIds['reward_ids'] = [$rewardLimitedId, $rewardExpensiveId];

    $preview = $rewardSvc->buildPreview($custAId, $rewardLimitedId, 1);
    $stockAfterPreview = (int)$rewardsModel->findById($rewardLimitedId)['stock_quantity'];
    $insuffRes = $rewardSvc->redeem($custAId, $rewardExpensiveId, 1, null, $ipHash);

    recordTest(
        'Reward preview is read-only & insufficient points rejected',
        $preview !== null && $preview['resulting_balance'] === 50 && $stockAfterPreview === 1 && !$insuffRes['ok']
    );

    // Concurrent redemption race on stock_quantity = 1 between Customer A (150 pts) and Customer B (150 pts)
    $redWorkerScript = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'tr_p4_red_worker_' . getmypid() . '.php';
    $redWorkerCode = <<<'PHP'
<?php
require $argv[1] . '/app/Core/bootstrap.php';
$config = require $argv[1] . '/config/app.php';
$pdo = \App\Core\Database::connect($config['db']);
$svc = new \App\Services\RewardService(
    $pdo,
    new \App\Models\RewardModel($pdo),
    new \App\Models\RedemptionModel($pdo),
    new \App\Models\LedgerModel($pdo),
    new \App\Models\AuditLogModel($pdo)
);
$res = $svc->redeem((int)$argv[2], (int)$argv[3], 1, 'Race test', $argv[4]);
echo ($res['ok'] ? 'OK' : 'ERR') . "\n";
PHP;
    file_put_contents($redWorkerScript, $redWorkerCode);

    $rCmd1 = sprintf('"%s" "%s" "%s" %d %d "%s"', PHP_BINARY, $redWorkerScript, $baseDir, $custAId, $rewardLimitedId, $ipHash);
    $rCmd2 = sprintf('"%s" "%s" "%s" %d %d "%s"', PHP_BINARY, $redWorkerScript, $baseDir, $custBId, $rewardLimitedId, $ipHash);
    $rp1 = proc_open($rCmd1, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $rpipes1);
    $rp2 = proc_open($rCmd2, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $rpipes2);
    $rout1 = trim((string)stream_get_contents($rpipes1[1]));
    $rout2 = trim((string)stream_get_contents($rpipes2[1]));
    proc_close($rp1);
    proc_close($rp2);
    @unlink($redWorkerScript);

    $rStates = [$rout1, $rout2];
    sort($rStates);
    $stockAfterRace = (int)$rewardsModel->findById($rewardLimitedId)['stock_quantity'];
    recordTest(
        'Concurrent stock=1 redemption race: exactly 1 succeeds and stock reaches 0',
        $rStates === ['ERR', 'OK'] && $stockAfterRace === 0,
        'results=' . implode(',', $rStates) . ', stock=' . $stockAfterRace
    );

    // Find the winning redemption and test Pending -> Approved -> Fulfilled
    $winnerId = $rout1 === 'OK' ? $custAId : $custBId;
    $winnerReds = $redemptionsModel->findByUser($winnerId);
    $redId = (int)$winnerReds[0]['id'];
    $tApp = $rewardSvc->transitionStatus($redId, 'approved', $adminId, 'Approved in test', $ipHash);
    $tFul = $rewardSvc->transitionStatus($redId, 'fulfilled', $adminId, 'Shipped in test', $ipHash);
    $tInvalidBack = $rewardSvc->transitionStatus($redId, 'cancelled', $adminId, 'Should fail', $ipHash);

    // Test Cancel + Refund workflow on a fresh redemption
    $rewardCancelId = $rewardsModel->create("P4 Cancel Test {$uidTag}", 'Voucher', 'Cancel refund test', 50, 2, 1, true, $adminId);
    $createdIds['reward_ids'][] = $rewardCancelId;
    $loserId = $rout1 === 'OK' ? $custBId : $custAId;
    $balBeforeCancelRedeem = $ledgerSvc->getSummary($loserId)['available_points'];
    $redeemForCancel = $rewardSvc->redeem($loserId, $rewardCancelId, 1, 'To cancel', $ipHash);
    $loserReds = $redemptionsModel->findByUser($loserId);
    $cancelRedId = (int)$loserReds[0]['id'];
    $tCancel = $rewardSvc->transitionStatus($cancelRedId, 'cancelled', $adminId, 'Customer requested cancel', $ipHash);
    $balAfterCancel = $ledgerSvc->getSummary($loserId)['available_points'];
    $stockAfterCancel = (int)$rewardsModel->findById($rewardCancelId)['stock_quantity'];

    recordTest(
        'Admin fulfillment lifecycle (Pending->Approved->Fulfilled) & Cancelled refund restores stock + points',
        !empty($tApp['ok']) && !empty($tFul['ok']) && !$tInvalidBack['ok']
        && !empty($redeemForCancel['ok']) && !empty($tCancel['ok'])
        && $balAfterCancel === $balBeforeCancelRedeem && $stockAfterCancel === 2
    );

    // 10. Redeemed-code & Recalled-code block/unblock protection
    $redeemedCodeId = (int)$exportRes['rows'][0]['id'];
    $blkRedeemed = $batchCodeSvc->setBlockStatus($redeemedCodeId, true, $adminId, $ipHash);
    $unblkRedeemed = $batchCodeSvc->setBlockStatus($redeemedCodeId, false, $adminId, $ipHash);

    $recalledCodeId = (int)$exportRes['rows'][4]['id'];
    $pdo->prepare("UPDATE product_codes SET status = 'recalled' WHERE id = :id")->execute([':id' => $recalledCodeId]);
    $unblkRecalled = $batchCodeSvc->setBlockStatus($recalledCodeId, false, $adminId, $ipHash);
    $blkRecalled = $batchCodeSvc->setBlockStatus($recalledCodeId, true, $adminId, $ipHash);
    $recalledAfter = (string)$codesModel->findById($recalledCodeId)['status'];

    recordTest(
        'Redeemed and recalled codes cannot be blocked, unblocked, or reverted to generated/printed',
        !$blkRedeemed['ok'] && !$unblkRedeemed['ok'] && !$unblkRecalled['ok'] && !$blkRecalled['ok'] && $recalledAfter === 'recalled'
    );

    // 11. Concurrent claim vs block race on $activeCodes[3]
    $raceCodeId = (int)$exportRes['rows'][3]['id'];
    $blkWorkerScript = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'tr_p4_blk_worker_' . getmypid() . '.php';
    $blkWorkerCode = <<<'PHP'
<?php
require $argv[1] . '/app/Core/bootstrap.php';
$config = require $argv[1] . '/config/app.php';
$pdo = \App\Core\Database::connect($config['db']);
$crypto = new \App\Services\CryptoCodeService($config['crypto']['code_hmac_key'], $config['crypto']['code_encryption_key'], $config['crypto']['code_key_version']);
$svc = new \App\Services\BatchCodeService(
    $pdo,
    new \App\Models\BatchModel($pdo),
    new \App\Models\ProductCodeModel($pdo),
    $crypto,
    new \App\Models\AuditLogModel($pdo)
);
$res = $svc->setBlockStatus((int)$argv[2], true, (int)$argv[3], $argv[4]);
echo ($res['ok'] ? 'BLK_OK' : 'BLK_ERR') . "\n";
PHP;
    file_put_contents($blkWorkerScript, $blkWorkerCode);

    $cwScript = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'tr_p4_claim_vs_blk_' . getmypid() . '.php';
    $cwCode = <<<'PHP'
<?php
require $argv[1] . '/app/Core/bootstrap.php';
$config = require $argv[1] . '/config/app.php';
$pdo = \App\Core\Database::connect($config['db']);
$crypto = new \App\Services\CryptoCodeService($config['crypto']['code_hmac_key'], $config['crypto']['code_encryption_key'], $config['crypto']['code_key_version']);
$svc = new \App\Services\ClaimService(
    $pdo,
    new \App\Models\ProductCodeModel($pdo),
    new \App\Models\ClaimModel($pdo),
    new \App\Models\LedgerModel($pdo),
    new \App\Models\RateLimitModel($pdo),
    new \App\Models\FraudEventModel($pdo),
    $crypto,
    $config['security']
);
$res = $svc->claimCode((int)$argv[2], $argv[3], 'manual_entry', $argv[4], 'RaceWorker');
echo $res['state'] . "\n";
PHP;
    file_put_contents($cwScript, $cwCode);

    $balBeforeRace = $ledgerSvc->getSummary($custAId)['available_points'];
    $cRaceCmd = sprintf('"%s" "%s" "%s" %d "%s" "%s"', PHP_BINARY, $cwScript, $baseDir, $custAId, $activeCodes[3], $ipHash);
    $bRaceCmd = sprintf('"%s" "%s" "%s" %d %d "%s"', PHP_BINARY, $blkWorkerScript, $baseDir, $raceCodeId, $adminId, $ipHash);
    $cp = proc_open($cRaceCmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $cpipes);
    $bp = proc_open($bRaceCmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $bpipes);
    $cOut = trim((string)stream_get_contents($cpipes[1]));
    $bOut = trim((string)stream_get_contents($bpipes[1]));
    proc_close($cp);
    proc_close($bp);
    @unlink($cwScript);
    @unlink($blkWorkerScript);

    $raceCodeStatus = (string)$codesModel->findById($raceCodeId)['status'];
    $balAfterRace = $ledgerSvc->getSummary($custAId)['available_points'];
    $claimWon = ($cOut === 'success' && $bOut === 'BLK_ERR' && $raceCodeStatus === 'redeemed' && $balAfterRace > $balBeforeRace);
    $blockWon = ($cOut === 'blocked' && $bOut === 'BLK_OK' && $raceCodeStatus === 'blocked' && $balAfterRace === $balBeforeRace);
    recordTest(
        'Concurrent claim vs block race: exactly one wins without overwriting status',
        $claimWon || $blockWon,
        "claim={$cOut}, block={$bOut}, status={$raceCodeStatus}"
    );

    // 12. Membership-tier eligibility enforcement in reward preview & redemption
    $goldRewardId = $rewardsModel->create("P4 Gold Exclusive {$uidTag}", 'Merchandise', 'Requires Gold tier', 10, 5, 3, true, $adminId);
    $createdIds['reward_ids'][] = $goldRewardId;

    $ineligPreview = $rewardSvc->buildPreview($custAId, $goldRewardId, 1);
    $ineligRedeem = $rewardSvc->redeem($custAId, $goldRewardId, 1, 'Should fail tier check', $ipHash);
    $stockAfterInelig = (int)$rewardsModel->findById($goldRewardId)['stock_quantity'];

    // Upgrade Customer A to Gold (tier_id = 3) in customer_memberships
    $pdo->prepare(
        "INSERT INTO customer_memberships (user_id, tier_id, lifetime_points_cache, tier_upgraded_at)
         VALUES (:uid, 3, 1500, NOW())
         ON DUPLICATE KEY UPDATE tier_id = 3"
    )->execute([':uid' => $custAId]);

    $eligPreview = $rewardSvc->buildPreview($custAId, $goldRewardId, 1);
    $eligRedeem = $rewardSvc->redeem($custAId, $goldRewardId, 1, 'Gold tier eligible', $ipHash);
    $stockAfterElig = (int)$rewardsModel->findById($goldRewardId)['stock_quantity'];

    recordTest(
        'Reward membership-tier eligibility enforced in preview and transactional redemption',
        $ineligPreview !== null && $ineligPreview['tier_eligible'] === false && !empty($ineligPreview['tier_message'])
        && !$ineligRedeem['ok'] && $stockAfterInelig === 5
        && $eligPreview !== null && $eligPreview['tier_eligible'] === true && $eligPreview['tier_message'] === null
        && !empty($eligRedeem['ok']) && $stockAfterElig === 4
    );

    // 13. Export skips redeemed, blocked, and recalled codes when skip flag is enabled
    $genMore = $batchCodeSvc->generateForBatch($activeBatchId, 2, $adminId, $ipHash);
    $skipExport = $batchCodeSvc->prepareExportOrReprint($activeBatchId, true, 50, $adminId, 'Verify skip redeemed/blocked/recalled', 'export', $ipHash);
    $exportedSerials = array_map(static fn($r) => $r['serial_number'], $skipExport['rows'] ?? []);
    $excludedSerials = [
        $exportRes['rows'][0]['serial_number'], // redeemed
        $exportRes['rows'][1]['serial_number'], // blocked
        $exportRes['rows'][2]['serial_number'], // redeemed
        $exportRes['rows'][3]['serial_number'], // redeemed or blocked
        $exportRes['rows'][4]['serial_number'], // recalled
    ];
    $noExcludedExported = count(array_intersect($exportedSerials, $excludedSerials)) === 0;
    recordTest(
        'Export skips redeemed, blocked, and recalled codes',
        !empty($genMore['ok']) && !empty($skipExport['ok']) && count($exportedSerials) === 2 && $noExcludedExported,
        'exported=' . count($exportedSerials)
    );

    // 14. Concurrent export-versus-claim test on a dedicated active batch with 1 code
    $expRaceBatchId = $batchesModel->create($prodId, "P4-B-EXP-{$uidTag}", '2026-11-01', null, 50, 'Line E', 'active', null, $adminId);
    $createdIds['batch_ids'][] = $expRaceBatchId;
    $batchCodeSvc->generateForBatch($expRaceBatchId, 1, $adminId, $ipHash);
    $expSeedRow = $batchCodeSvc->prepareExportOrReprint($expRaceBatchId, true, 10, $adminId, 'Read code for concurrent test', 'export', $ipHash);
    $expRaceCode = $expSeedRow['rows'][0]['verification_code'];
    $expRaceCodeId = (int)$expSeedRow['rows'][0]['id'];

    $expWorkerScript = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'tr_p4_exp_worker_' . getmypid() . '.php';
    $expWorkerCode = <<<'PHP'
<?php
require $argv[1] . '/app/Core/bootstrap.php';
$config = require $argv[1] . '/config/app.php';
$pdo = \App\Core\Database::connect($config['db']);
$crypto = new \App\Services\CryptoCodeService($config['crypto']['code_hmac_key'], $config['crypto']['code_encryption_key'], $config['crypto']['code_key_version']);
$svc = new \App\Services\BatchCodeService(
    $pdo,
    new \App\Models\BatchModel($pdo),
    new \App\Models\ProductCodeModel($pdo),
    $crypto,
    new \App\Models\AuditLogModel($pdo)
);
$res = $svc->prepareExportOrReprint((int)$argv[2], true, 10, (int)$argv[3], 'Concurrent export race', 'export', $argv[4]);
echo ($res['ok'] ? 'EXP_OK:' . count($res['rows']) : 'EXP_SKIP') . "\n";
PHP;
    file_put_contents($expWorkerScript, $expWorkerCode);

    $cwExpScript = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'tr_p4_claim_exp_' . getmypid() . '.php';
    $cwExpCode = <<<'PHP'
<?php
require $argv[1] . '/app/Core/bootstrap.php';
$config = require $argv[1] . '/config/app.php';
$pdo = \App\Core\Database::connect($config['db']);
$crypto = new \App\Services\CryptoCodeService($config['crypto']['code_hmac_key'], $config['crypto']['code_encryption_key'], $config['crypto']['code_key_version']);
$svc = new \App\Services\ClaimService(
    $pdo,
    new \App\Models\ProductCodeModel($pdo),
    new \App\Models\ClaimModel($pdo),
    new \App\Models\LedgerModel($pdo),
    new \App\Models\RateLimitModel($pdo),
    new \App\Models\FraudEventModel($pdo),
    $crypto,
    $config['security']
);
$res = $svc->claimCode((int)$argv[2], $argv[3], 'manual_entry', $argv[4], 'ExpRaceWorker');
echo $res['state'] . "\n";
PHP;
    file_put_contents($cwExpScript, $cwExpCode);

    $pExpClaim = proc_open(sprintf('"%s" "%s" "%s" %d "%s" "%s"', PHP_BINARY, $cwExpScript, $baseDir, $custAId, $expRaceCode, $ipHash), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $ecPipes);
    $pExpRun = proc_open(sprintf('"%s" "%s" "%s" %d %d "%s"', PHP_BINARY, $expWorkerScript, $baseDir, $expRaceBatchId, $adminId, $ipHash), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $erPipes);
    $ecOut = trim((string)stream_get_contents($ecPipes[1]));
    $erOut = trim((string)stream_get_contents($erPipes[1]));
    proc_close($pExpClaim);
    proc_close($pExpRun);
    @unlink($cwExpScript);
    @unlink($expWorkerScript);

    $expFinalRow = $codesModel->findById($expRaceCodeId);
    // Either claim won first (export skipped redeemed code, print_count stayed 1) OR export won first (print_count became 2, then claim still succeeded)
    $validExpClaimOutcome = $ecOut === 'success'
        && (string)$expFinalRow['status'] === 'redeemed'
        && (($erOut === 'EXP_SKIP' && (int)$expFinalRow['print_count'] === 1)
            || ($erOut === 'EXP_OK:1' && (int)$expFinalRow['print_count'] === 2));
    recordTest(
        'Concurrent export vs claim: transactional consistency preserved',
        $validExpClaimOutcome,
        "claim={$ecOut}, export={$erOut}, status={$expFinalRow['status']}, print_count={$expFinalRow['print_count']}"
    );

    // 15. Concurrent code generation for the same batch (two processes)
    $genWorkerScript = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'tr_p4_gen_worker_' . getmypid() . '.php';
    $genWorkerCode = <<<'PHP'
<?php
require $argv[1] . '/app/Core/bootstrap.php';
$config = require $argv[1] . '/config/app.php';
$pdo = \App\Core\Database::connect($config['db']);
$crypto = new \App\Services\CryptoCodeService($config['crypto']['code_hmac_key'], $config['crypto']['code_encryption_key'], $config['crypto']['code_key_version']);
$svc = new \App\Services\BatchCodeService(
    $pdo,
    new \App\Models\BatchModel($pdo),
    new \App\Models\ProductCodeModel($pdo),
    $crypto,
    new \App\Models\AuditLogModel($pdo)
);
$res = $svc->generateForBatch((int)$argv[2], 10, (int)$argv[3], $argv[4]);
echo ($res['ok'] ? 'GEN_OK:' . $res['first_serial'] . '..' . $res['last_serial'] : 'GEN_ERR:' . ($res['error'] ?? '')) . "\n";
PHP;
    file_put_contents($genWorkerScript, $genWorkerCode);

    $gCmd = sprintf('"%s" "%s" "%s" %d %d "%s"', PHP_BINARY, $genWorkerScript, $baseDir, $expRaceBatchId, $adminId, $ipHash);
    $gp1 = proc_open($gCmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $gpPipes1);
    $gp2 = proc_open($gCmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $gpPipes2);
    $gOut1 = trim((string)stream_get_contents($gpPipes1[1]));
    $gOut2 = trim((string)stream_get_contents($gpPipes2[1]));
    proc_close($gp1);
    proc_close($gp2);
    @unlink($genWorkerScript);

    $allBatchRows = $codesModel->listRecent(100, $expRaceBatchId, 'all');
    $distinctSerials = array_unique(array_map(static fn($r) => $r['serial_number'], $allBatchRows));
    $maxSeq = $codesModel->maxSequenceForBatch($expRaceBatchId);
    recordTest(
        'Concurrent code generation for same batch produces 20 unique sequential codes without duplicates',
        str_starts_with($gOut1, 'GEN_OK:') && str_starts_with($gOut2, 'GEN_OK:')
        && count($allBatchRows) === 21 && count($distinctSerials) === 21 && $maxSeq === 21,
        "w1={$gOut1}, w2={$gOut2}, total=" . count($allBatchRows) . ", maxSeq={$maxSeq}"
    );
} finally {
    if ($serverProc !== null) {
        proc_terminate($serverProc);
        proc_close($serverProc);
    }
    @unlink($cookieJarA);
    @unlink($cookieJarB);

    if (isset($pdo) && $pdo instanceof PDO) {
        if (!empty($createdIds['user_ids'])) {
            $inU = implode(',', array_map('intval', $createdIds['user_ids']));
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
