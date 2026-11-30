<?php
declare(strict_types=1);

namespace App\Controllers\Customer;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Models\CampaignModel;
use App\Models\RedemptionModel;
use App\Models\RewardModel;
use App\Services\ClaimService;
use App\Services\GamificationService;
use App\Services\LedgerService;
use App\Services\MembershipService;
use App\Services\RecommendationService;
use App\Services\RewardService;

/**
 * Handles live Phase 4-5 Customer Portal core & guidance workflows:
 * Dashboard summary, QR/Manual Code Claims, Points Wallet, Rewards, Preview/Redeem, and Tracking.
 */
final class CustomerLoyaltyController
{
    private ClaimService $claimService;
    private LedgerService $ledgerService;
    private RewardService $rewardService;
    private RewardModel $rewards;
    private RedemptionModel $redemptions;
    private ?MembershipService $membershipService;
    private ?RecommendationService $recommendationService;
    private ?CampaignModel $campaigns;
    private ?GamificationService $gamification;
    private array $loyaltyConfig;

    public function __construct(
        ClaimService $claimService,
        LedgerService $ledgerService,
        RewardService $rewardService,
        RewardModel $rewards,
        RedemptionModel $redemptions,
        ?MembershipService $membershipService = null,
        ?RecommendationService $recommendationService = null,
        ?CampaignModel $campaigns = null,
        ?GamificationService $gamification = null,
        array $loyaltyConfig = []
    ) {
        $this->claimService = $claimService;
        $this->ledgerService = $ledgerService;
        $this->rewardService = $rewardService;
        $this->rewards = $rewards;
        $this->redemptions = $redemptions;
        $this->membershipService = $membershipService;
        $this->recommendationService = $recommendationService;
        $this->campaigns = $campaigns;
        $this->gamification = $gamification;
        $this->loyaltyConfig = $loyaltyConfig;
    }

    private function baseViewVars(): array
    {
        $user = Session::user();
        $userId = (int)($user['id'] ?? 0);
        $expiryDays = max(0, (int)($this->loyaltyConfig['points_expiry_days'] ?? 0));
        if ($expiryDays > 0) {
            $this->ledgerService->expireDuePoints($userId, $expiryDays);
        }
        $summary = $this->ledgerService->getSummary($userId);
        $tierProgress = $this->membershipService !== null
            ? $this->membershipService->getCustomerTierProgress($userId)
            : null;
        $tier = $tierProgress ?? $this->rewardService->getCustomerTier($userId, false);
        $sampleData = require TR_BASE_PATH . '/app/Views/sample_data.php';
        $sampleData['customer']['full_name'] = $user['full_name'] ?? 'Customer';
        $sampleData['customer']['email'] = $user['email'] ?? '';
        $sampleData['customer']['available_points'] = $summary['available_points'];
        $sampleData['customer']['lifetime_points'] = $summary['lifetime_points'];
        $sampleData['customer']['redeemed_points'] = $summary['redeemed_points'];
        $sampleData['customer']['tier']['id'] = $tier['tier_id'];
        $sampleData['customer']['tier']['name'] = $tier['tier_name'];
        if ($tierProgress !== null) {
            $sampleData['customer']['tier']['next_name'] = $tierProgress['next_tier_name'] ?? 'Max Tier';
            $sampleData['customer']['tier']['points_to_next'] = $tierProgress['points_to_next'];
            $sampleData['customer']['tier']['progress_pct'] = $tierProgress['progress_pct'];
        }

        return [
            'userId' => $userId,
            'summary' => $summary,
            'tierSortOrder' => (int)($tier['tier_sort_order'] ?? 1),
            'data' => $sampleData,
        ];
    }

    public function dashboard(Request $request): void
    {
        $base = $this->baseViewVars();
        $history = $this->ledgerService->getHistory($base['userId'], 5);
        $rewards = $this->rewards->allActive();

        $expiryDays = max(0, (int)($this->loyaltyConfig['points_expiry_days'] ?? 0));
        $warningDays = max(1, (int)($this->loyaltyConfig['points_expiry_warning_days'] ?? 30));
        $expiryNudge = $this->recommendationService !== null
            ? $this->recommendationService->getExpiryNudge(
                $base['userId'],
                $base['summary']['available_points'],
                $base['tierSortOrder'],
                $expiryDays,
                $warningDays
            )
            : null;

        $activeCampaigns = $this->campaigns !== null ? $this->campaigns->allActiveVisible() : [];
        $gamificationOverview = $this->gamification !== null ? $this->gamification->getCustomerOverview($base['userId']) : ['challenges' => []];

        View::render('customer/dashboard.php', 'customer_layout.php', [
            'pageTitle' => 'Home Dashboard',
            'activeNav' => 'home',
            'data' => $base['data'],
            'liveRewards' => $rewards,
            'recentLedger' => $history,
            'expiryDays' => $expiryDays,
            'expiryNudge' => $expiryNudge,
            'activeCampaignCount' => count($activeCampaigns),
            'liveChallenges' => $gamificationOverview['challenges'],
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

    public function verifyOnly(Request $request): void
    {
        $user = Session::user();
        $userId = (int)($user['id'] ?? 0);
        $rawCode = $request->post('code');

        $result = $this->claimService->verifyCodeOnly($userId, $rawCode, $request->ipHash());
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
        $recommendations = $this->recommendationService !== null
            ? $this->recommendationService->getPersonalizedRecommendations(
                $base['userId'],
                $base['summary']['available_points'],
                $base['tierSortOrder'],
                3
            )
            : [];

        View::render('customer/rewards.php', 'customer_layout.php', [
            'pageTitle' => 'Rewards Catalogue',
            'activeNav' => 'rewards',
            'data' => $base['data'],
            'liveRewards' => $rewards,
            'recommendations' => $recommendations,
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
