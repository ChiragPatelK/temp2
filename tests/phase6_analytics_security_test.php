<?php
/**
 * Phase 6 Automated Verification Suite (Admin Analytics, Audit Viewer, Fraud Filters & Security).
 * Runs against local XAMPP MariaDB (`truereward`) and a temporary PHP dev server.
 * Cleans up all test records and temporary `.env` afterwards.
 */
declare(strict_types=1);

use App\Core\Database;
use App\Core\Env;
use App\Core\Response;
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
use App\Services\AdminAnalyticsService;
use App\Services\BatchCodeService;
use App\Services\ClaimService;
use App\Services\CryptoCodeService;
use App\Services\FraudReviewService;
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
    return ['status' => $status, 'headers' => $headers, 'body' => $body];
}

function extractCsrf(string $html): string
{
    if (preg_match('/name="_csrf_token"\s+value="([^"]+)"/', $html, $m)) {
        return $m[1];
    }
    return '';
}

$serverProc = null;
$cookieCust = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'tr_p6_cust_' . getmypid() . '.txt';
$cookieAdmin = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'tr_p6_adm_' . getmypid() . '.txt';

$createdIds = [
    'user_ids' => [],
    'product_ids' => [],
    'batch_ids' => [],
    'reward_ids' => [],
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
CLAIM_MAX_ATTEMPTS_PER_USER_15M=30
CLAIM_MAX_INVALID_PER_USER_15M=10
CLAIM_MAX_ATTEMPTS_PER_IP_15M=60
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
    $analyticsSvc = new AdminAnalyticsService($pdo);

    $batchCodeSvc = new BatchCodeService($pdo, $batchesModel, $codesModel, $crypto, $audit);
    $claimSvc = new ClaimService(
        $pdo, $codesModel, $claimsModel, $ledgerModel, $rateLimits, $fraudModel, $crypto,
        $config['security'], $config['loyalty']
    );
    $rewardSvc = new RewardService($pdo, $rewardsModel, $redemptionsModel, $ledgerModel, $audit, $config['loyalty']);

    $uidTag = getmypid() . '_' . bin2hex(random_bytes(3));
    $ipHash = hash_hmac('sha256', '127.0.0.1', $config['app']['ip_hash_key']);

    $adminId = $usersModel->createAdmin("P6 Admin {$uidTag}", "p6.adm.{$uidTag}@test.local", null, password_hash('AdminPass123!', PASSWORD_DEFAULT));
    $custId = $usersModel->createCustomer("P6 Cust {$uidTag}", "p6.cust.{$uidTag}@test.local", null, password_hash('CustPass123!', PASSWORD_DEFAULT));
    $createdIds['user_ids'] = [$adminId, $custId];

    // Seed real product, batch, codes, claim, redemption, and fraud event
    $prodId = $productsModel->create("P6-SKU-{$uidTag}", "P6 Coffee {$uidTag}", 'Beverages', 'Phase 6 analytics test', 200, true);
    $createdIds['product_ids'][] = $prodId;
    $batchId = $batchesModel->create($prodId, "P6-B-{$uidTag}", '2026-11-01', null, 10, 'Line 6', 'active', null, $adminId);
    $createdIds['batch_ids'][] = $batchId;
    $batchCodeSvc->generateForBatch($batchId, 3, $adminId, $ipHash);
    $exp = $batchCodeSvc->prepareExportOrReprint($batchId, true, 10, $adminId, 'P6 export', 'export', $ipHash);
    $codes = array_map(static fn($r) => $r['verification_code'], $exp['rows']);

    $claimSvc->claimCode($custId, $codes[0], 'manual_entry', $ipHash, 'P6Test');
    $claimSvc->claimCode($custId, '2222-3333-4444-5555-8888', 'manual_entry', $ipHash, 'P6Test'); // creates fraud event
    $rwId = $rewardsModel->create("P6 Voucher {$uidTag}", 'Voucher', '50 pts', 50, 5, 1, true, $adminId);
    $createdIds['reward_ids'][] = $rwId;
    $rewardSvc->redeem($custId, $rwId, 1, 'P6 redeem', $ipHash);

    // 1. Analytics KPIs & Date Range Filtering
    $dr30 = $analyticsSvc->resolveDateRange('30d');
    $data30 = $analyticsSvc->getDashboardData($dr30);
    $drOld = $analyticsSvc->resolveDateRange('custom', '2020-01-01', '2020-01-31');
    $dataOld = $analyticsSvc->getDashboardData($drOld);

    recordTest(
        'AdminAnalyticsService computes real DB KPIs and applies date filters accurately',
        $data30['kpis']['total_customers'] >= 1
        && $data30['kpis']['claims_in_range'] >= 1
        && $data30['kpis']['points_earned'] >= 200
        && $data30['kpis']['points_redeemed'] >= 50
        && $data30['kpis']['outstanding_liability'] >= 150
        && $data30['kpis']['total_codes'] >= 3
        && $dataOld['kpis']['claims_in_range'] === 0
        && $dataOld['kpis']['points_earned'] === 0,
        "claims30={$data30['kpis']['claims_in_range']}, liability={$data30['kpis']['outstanding_liability']}, claims2020={$dataOld['kpis']['claims_in_range']}"
    );

    // 2. Chart payloads & CSV formula injection protection
    $tiersSum = array_sum($data30['charts']['tiers']['values']);
    $csvSafe = Response::csvCell('=SUM(A1:A2)') === "'=SUM(A1:A2)" && Response::csvCell('Normal') === 'Normal';
    recordTest(
        'Chart payloads are valid & CSV formula injection guard works',
        !empty($data30['charts']['trends']['labels'])
        && $tiersSum >= 1
        && !empty($data30['charts']['categories']['labels'])
        && $csvSafe
    );

    // 3. AuditLogModel & FraudEventModel query filters + pagination
    $auditRes = $audit->queryAdmin(['role' => 'admin', 'action' => 'code.generate'], 1, 10);
    $fraudRes = $fraudModel->queryAdmin(['event_type' => 'invalid_code_attempt', 'review_status' => 'flagged'], 50);
    recordTest(
        'AuditLogModel pagination/filters and FraudEventModel filters return accurate rows',
        $auditRes['total'] >= 1 && $auditRes['rows'][0]['action'] === 'code.generate'
        && count($fraudRes) >= 1 && $fraudRes[0]['event_type'] === 'invalid_code_attempt'
    );

    // 4. Live HTTP tests: Security Headers, Admin Dashboard, CSV Export, Audit Viewer, Fraud Filters & RBAC
    $serverCmd = sprintf('"%s" -S 127.0.0.1:8089 -t "%s"', PHP_BINARY, $baseDir . '/public');
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['file', sys_get_temp_dir() . '/tr_p6_srv_out.log', 'a'],
        2 => ['file', sys_get_temp_dir() . '/tr_p6_srv_err.log', 'a'],
    ];
    $serverProc = proc_open($serverCmd, $descriptors, $pipes, $baseDir);
    usleep(900000);

    // Customer login & RBAC 403 checks on Phase 6 routes
    $loginC = httpRequest('http://127.0.0.1:8089/index.php?page=auth/login', 'GET', [], $cookieCust);
    httpRequest('http://127.0.0.1:8089/index.php?page=auth/login', 'POST', [
        '_csrf_token' => extractCsrf($loginC['body']),
        'email' => "p6.cust.{$uidTag}@test.local",
        'password' => 'CustPass123!',
    ], $cookieCust);

    $custDash403 = httpRequest('http://127.0.0.1:8089/index.php?page=admin/dashboard', 'GET', [], $cookieCust);
    $custExp403 = httpRequest('http://127.0.0.1:8089/index.php?page=admin/analytics/export', 'GET', [], $cookieCust);
    $custAudit403 = httpRequest('http://127.0.0.1:8089/index.php?page=admin/audit-log', 'GET', [], $cookieCust);
    recordTest(
        'Customer blocked with HTTP 403 on admin/dashboard, admin/analytics/export, and admin/audit-log',
        $custDash403['status'] === 403 && $custExp403['status'] === 403 && $custAudit403['status'] === 403
    );

    // Admin login & live Phase 6 HTTP pages + security headers
    $loginA = httpRequest('http://127.0.0.1:8089/index.php?page=admin/login', 'GET', [], $cookieAdmin);
    httpRequest('http://127.0.0.1:8089/index.php?page=admin/login', 'POST', [
        '_csrf_token' => extractCsrf($loginA['body']),
        'email' => "p6.adm.{$uidTag}@test.local",
        'password' => 'AdminPass123!',
    ], $cookieAdmin);

    $admDash = httpRequest('http://127.0.0.1:8089/index.php?page=admin/dashboard&range=30d', 'GET', [], $cookieAdmin);
    $admExp = httpRequest('http://127.0.0.1:8089/index.php?page=admin/analytics/export&range=30d', 'GET', [], $cookieAdmin);
    $admAudit = httpRequest('http://127.0.0.1:8089/index.php?page=admin/audit-log&role=admin', 'GET', [], $cookieAdmin);
    $admFraud = httpRequest('http://127.0.0.1:8089/index.php?page=admin/fraud&review_status=flagged', 'GET', [], $cookieAdmin);

    $hasSecHeaders = stripos($admDash['headers'], 'X-Content-Type-Options: nosniff') !== false
        && stripos($admDash['headers'], 'X-Frame-Options: SAMEORIGIN') !== false;
    $expAuditCnt = (int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE actor_user_id = {$adminId} AND action = 'analytics.export'")->fetchColumn();

    recordTest(
        'Admin dashboard, CSV export, audit viewer, fraud filters, and security headers work end-to-end',
        $admDash['status'] === 200 && str_contains($admDash['body'], 'id="tr-analytics-data"')
        && $hasSecHeaders
        && $admExp['status'] === 200 && str_contains($admExp['body'], 'outstanding_liability') && $expAuditCnt >= 1
        && $admAudit['status'] === 200 && str_contains($admAudit['body'], 'analytics.export')
        && $admFraud['status'] === 200 && str_contains($admFraud['body'], 'invalid_code_attempt')
    );

    // 5. FraudReviewService transaction integrity: invalid ID, invalid status, audit failure rollback, and success
    $fraudReviewSvc = new FraudReviewService($fraudModel, $audit, $pdo);
    $evId1 = (int)$fraudRes[0]['id'];
    $badIdRes = $fraudReviewSvc->reviewEvent(99999999, 'dismissed', $adminId, 'Missing event', $ipHash);
    $badStatusRes = $fraudReviewSvc->reviewEvent($evId1, 'auto_ban', $adminId, 'Invalid status', $ipHash);

    // Simulate audit_logs insert failure -> fraud_events update must roll back!
    $pdo->exec("DROP TRIGGER IF EXISTS trg_p6_fail_audit");
    $pdo->exec("CREATE TRIGGER trg_p6_fail_audit BEFORE INSERT ON audit_logs FOR EACH ROW BEGIN IF NEW.action = 'fraud.review' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Simulated audit failure'; END IF; END");
    $auditFailRes = $fraudReviewSvc->reviewEvent($evId1, 'dismissed', $adminId, 'Should roll back', $ipHash);
    $statusAfterRollback = (string)$fraudModel->findById($evId1)['review_status'];
    $pdo->exec("DROP TRIGGER IF EXISTS trg_p6_fail_audit");

    // Successful review updates event and creates audit record atomically
    $okRevRes = $fraudReviewSvc->reviewEvent($evId1, 'dismissed', $adminId, 'Verified benign typo', $ipHash);
    $statusAfterOk = (string)$fraudModel->findById($evId1)['review_status'];
    $auditCntEv1 = (int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE resource_type = 'fraud_events' AND resource_id = {$evId1} AND action = 'fraud.review'")->fetchColumn();

    recordTest(
        'FraudReviewService rejects invalid ID/status, rolls back on audit failure, and commits review+audit atomically',
        !$badIdRes['ok'] && !$badStatusRes['ok']
        && !$auditFailRes['ok'] && $statusAfterRollback === 'flagged'
        && !empty($okRevRes['ok']) && $statusAfterOk === 'dismissed' && $auditCntEv1 === 1
    );

    // 6. Concurrent fraud review attempts do not silently overwrite each other
    $fraudModel->record($custId, null, 'velocity_anomaly', 'medium', ['test' => 'concurrency'], $ipHash);
    $evId2 = (int)$pdo->lastInsertId();

    $frWorkerScript = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'tr_p6_fr_worker_' . getmypid() . '.php';
    $frWorkerCode = <<<'PHP'
<?php
require $argv[1] . '/app/Core/bootstrap.php';
$config = require $argv[1] . '/config/app.php';
$pdo = \App\Core\Database::connect($config['db']);
$svc = new \App\Services\FraudReviewService(new \App\Models\FraudEventModel($pdo), new \App\Models\AuditLogModel($pdo), $pdo);
$res = $svc->reviewEvent((int)$argv[2], $argv[3], (int)$argv[4], 'Concurrent review ' . $argv[3], $argv[5]);
echo ($res['ok'] ? 'OK' : 'ERR') . "\n";
PHP;
    file_put_contents($frWorkerScript, $frWorkerCode);

    $fp1 = proc_open(sprintf('"%s" "%s" "%s" %d dismissed %d "%s"', PHP_BINARY, $frWorkerScript, $baseDir, $evId2, $adminId, $ipHash), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $fpipes1);
    $fp2 = proc_open(sprintf('"%s" "%s" "%s" %d confirmed_abuse %d "%s"', PHP_BINARY, $frWorkerScript, $baseDir, $evId2, $adminId, $ipHash), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $fpipes2);
    $fOut1 = trim((string)stream_get_contents($fpipes1[1]));
    $fOut2 = trim((string)stream_get_contents($fpipes2[1]));
    proc_close($fp1);
    proc_close($fp2);
    @unlink($frWorkerScript);

    $fStates = [$fOut1, $fOut2];
    sort($fStates);
    $ev2FinalStatus = (string)$fraudModel->findById($evId2)['review_status'];
    $auditCntEv2 = (int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE resource_type = 'fraud_events' AND resource_id = {$evId2} AND action = 'fraud.review'")->fetchColumn();
    recordTest(
        'Concurrent fraud review attempts allow exactly one resolution without overwriting',
        $fStates === ['ERR', 'OK'] && in_array($ev2FinalStatus, ['dismissed', 'confirmed_abuse'], true) && $auditCntEv2 === 1,
        "results={$fOut1},{$fOut2}, final={$ev2FinalStatus}, audits={$auditCntEv2}"
    );

    // 7. Unauthorized customer & invalid CSRF rejected (403) on POST admin/fraud/review
    $custFraudPost403 = httpRequest('http://127.0.0.1:8089/index.php?page=admin/fraud/review', 'POST', [
        '_csrf_token' => extractCsrf($loginC['body']),
        'event_id' => $evId2,
        'review_status' => 'dismissed',
        'resolution_notes' => 'Unauthorized attempt',
    ], $cookieCust);
    $badCsrfFraud403 = httpRequest('http://127.0.0.1:8089/index.php?page=admin/fraud/review', 'POST', [
        '_csrf_token' => 'invalid-csrf-token',
        'event_id' => $evId2,
        'review_status' => 'dismissed',
        'resolution_notes' => 'Bad CSRF',
    ], $cookieAdmin);
    recordTest(
        'Unauthorized customer (403) and invalid CSRF (403) blocked on POST admin/fraud/review',
        $custFraudPost403['status'] === 403 && $badCsrfFraud403['status'] === 403
    );
} finally {
    if (isset($pdo) && $pdo instanceof PDO) {
        $pdo->exec("DROP TRIGGER IF EXISTS trg_p6_fail_audit");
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
