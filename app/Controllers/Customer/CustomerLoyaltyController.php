<?php
declare(strict_types=1);

namespace App\Controllers\Customer;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Models\RedemptionModel;
use App\Models\RewardModel;
use App\Services\ClaimService;
use App\Services\LedgerService;
use App\Services\RewardService;

/**
 * Handles live Phase 4 Customer Portal workflows:
 * Dashboard summary, QR/Manual Code Claims, Points Wallet, Rewards, Preview/Redeem, and Tracking.
 */
final class CustomerLoyaltyController
{
    private ClaimService $claimService;
    private LedgerService $ledgerService;
    private RewardService $rewardService;
    private RewardModel $rewards;
    private RedemptionModel $redemptions;

    public function __construct(
        ClaimService $claimService,
        LedgerService $ledgerService,
        RewardService $rewardService,
        RewardModel $rewards,
        RedemptionModel $redemptions
    ) {
        $this->claimService = $claimService;
        $this->ledgerService = $ledgerService;
        $this->rewardService = $rewardService;
        $this->rewards = $rewards;
        $this->redemptions = $redemptions;
    }

    private function baseViewVars(): array
    {
        $user = Session::user();
        $userId = (int)($user['id'] ?? 0);
        $summary = $this->ledgerService->getSummary($userId);

        $tier = $this->rewardService->getCustomerTier($userId, false);
        $sampleData = require TR_BASE_PATH . '/app/Views/sample_data.php';
        $sampleData['customer']['full_name'] = $user['full_name'] ?? 'Customer';
        $sampleData['customer']['email'] = $user['email'] ?? '';
        $sampleData['customer']['available_points'] = $summary['available_points'];
        $sampleData['customer']['lifetime_points'] = $summary['lifetime_points'];
        $sampleData['customer']['redeemed_points'] = $summary['redeemed_points'];
        $sampleData['customer']['tier']['id'] = $tier['tier_id'];
        $sampleData['customer']['tier']['name'] = $tier['tier_name'];

        return [
            'userId' => $userId,
            'summary' => $summary,
            'data' => $sampleData,
        ];
    }

    public function dashboard(Request $request): void
    {
        $base = $this->baseViewVars();
        $history = $this->ledgerService->getHistory($base['userId'], 5);
        $rewards = $this->rewards->allActive();

        View::render('customer/dashboard.php', 'customer_layout.php', [
            'pageTitle' => 'Home Dashboard',
            'activeNav' => 'home',
            'data' => $base['data'],
            'liveRewards' => $rewards,
            'recentLedger' => $history,
        ]);
    }

    public function showScan(Request $request): void
    {
        $base = $this->baseViewVars();
        View::render('customer/scan.php', 'customer_layout.php', [
            'pageTitle' => 'Scan Product QR',
            'activeNav' => 'scan',
            'data' => $base['data'],
            'loadQrScanner' => true,
        ]);
    }

    public function showManualClaim(Request $request): void
    {
        $base = $this->baseViewVars();
        View::render('customer/claim_manual.php', 'customer_layout.php', [
            'pageTitle' => 'Enter Product Code',
            'activeNav' => 'scan',
            'data' => $base['data'],
        ]);
    }

    public function submitClaim(Request $request): void
    {
        $user = Session::user();
        $userId = (int)($user['id'] ?? 0);
        $rawCode = $request->post('code');
        $channel = $request->post('channel', 'manual_entry');
        $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? 'Browser');

        $result = $this->claimService->claimCode($userId, $rawCode, $channel, $request->ipHash(), $ua);
        $_SESSION['_last_claim_result'] = $result;
        Response::redirect('index.php?page=customer/claim-result');
    }

    public function showClaimResult(Request $request): void
    {
        $base = $this->baseViewVars();
        $result = $_SESSION['_last_claim_result'] ?? null;
        unset($_SESSION['_last_claim_result']);

        if ($result === null) {
            Response::redirect('index.php?page=customer/claim-manual');
            return;
        }

        View::render('customer/claim_result.php', 'customer_layout.php', [
            'pageTitle' => 'Code Verification Result',
            'activeNav' => 'scan',
            'data' => $base['data'],
            'claimResult' => $result,
        ]);
    }

    public function wallet(Request $request): void
    {
        $base = $this->baseViewVars();
        $history = $this->ledgerService->getHistory($base['userId'], 100);

        View::render('customer/wallet.php', 'customer_layout.php', [
            'pageTitle' => 'Points Wallet',
            'activeNav' => 'profile',
            'data' => $base['data'],
            'ledgerRows' => $history,
        ]);
    }

    public function rewards(Request $request): void
    {
        $base = $this->baseViewVars();
        $rewards = $this->rewards->allActive();

        View::render('customer/rewards.php', 'customer_layout.php', [
            'pageTitle' => 'Rewards Catalogue',
            'activeNav' => 'rewards',
            'data' => $base['data'],
            'liveRewards' => $rewards,
        ]);
    }

    public function showRewardPreview(Request $request): void
    {
        $base = $this->baseViewVars();
        $rewardId = (int)($request->query('reward_id') ?? '0');
        $qty = max(1, (int)($request->query('qty') ?? '1'));
        $preview = $this->rewardService->buildPreview($base['userId'], $rewardId, $qty);

        if ($preview === null) {
            Session::flash('error', 'Selected reward was not found.');
            Response::redirect('index.php?page=customer/rewards');
            return;
        }

        View::render('customer/reward_redeem.php', 'customer_layout.php', [
            'pageTitle' => 'Confirm Redemption',
            'activeNav' => 'rewards',
            'data' => $base['data'],
            'preview' => $preview,
        ]);
    }

    public function submitRedemption(Request $request): void
    {
        $user = Session::user();
        $userId = (int)($user['id'] ?? 0);
        $rewardId = (int)$request->post('reward_id', '0');
        $qty = (int)$request->post('quantity', '1');
        $notes = $request->post('delivery_notes');

        $res = $this->rewardService->redeem($userId, $rewardId, $qty, $notes, $request->ipHash());
        if (!$res['ok']) {
            Session::flash('error', $res['error'] ?? 'Unable to redeem reward.');
            Response::redirect('index.php?page=customer/reward-redeem&reward_id=' . $rewardId);
            return;
        }

        Session::flash('success', "Redemption submitted ({$res['redemption_code']}). Status: Pending admin approval.");
        Response::redirect('index.php?page=customer/redemptions');
    }

    public function redemptions(Request $request): void
    {
        $base = $this->baseViewVars();
        $rows = $this->redemptions->findByUser($base['userId']);

        View::render('customer/redemptions.php', 'customer_layout.php', [
            'pageTitle' => 'Redemption Tracking',
            'activeNav' => 'rewards',
            'data' => $base['data'],
            'redemptions' => $rows,
        ]);
    }
}
