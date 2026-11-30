<?php
declare(strict_types=1);

namespace App\Controllers\Customer;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Models\CampaignModel;
use App\Models\FeedbackModel;
use App\Services\FeedbackService;
use App\Services\GamificationService;
use App\Services\LedgerService;
use App\Services\MembershipService;

/**
 * Handles Phase 5 Customer Portal enhancements:
 * Membership Levels, Smart Bonus Campaigns, Badges & Challenges, and Verified Product Feedback.
 */
final class CustomerEnhancementsController
{
    private LedgerService $ledgerService;
    private MembershipService $membershipService;
    private CampaignModel $campaigns;
    private GamificationService $gamification;
    private FeedbackModel $feedbackModel;
    private FeedbackService $feedbackService;
    private array $loyaltyConfig;

    public function __construct(
        LedgerService $ledgerService,
        MembershipService $membershipService,
        CampaignModel $campaigns,
        GamificationService $gamification,
        FeedbackModel $feedbackModel,
        FeedbackService $feedbackService,
        array $loyaltyConfig = []
    ) {
        $this->ledgerService = $ledgerService;
        $this->membershipService = $membershipService;
        $this->campaigns = $campaigns;
        $this->gamification = $gamification;
        $this->feedbackModel = $feedbackModel;
        $this->feedbackService = $feedbackService;
        $this->loyaltyConfig = $loyaltyConfig;
    }

    private function baseVars(): array
    {
        $user = Session::user();
        $userId = (int)($user['id'] ?? 0);
        $expiryDays = max(0, (int)($this->loyaltyConfig['points_expiry_days'] ?? 0));
        if ($expiryDays > 0) {
            $this->ledgerService->expireDuePoints($userId, $expiryDays);
        }
        $summary = $this->ledgerService->getSummary($userId);
        $tierProgress = $this->membershipService->getCustomerTierProgress($userId);

        $sampleData = require TR_BASE_PATH . '/app/Views/sample_data.php';
        $sampleData['customer']['full_name'] = $user['full_name'] ?? 'Customer';
        $sampleData['customer']['email'] = $user['email'] ?? '';
        $sampleData['customer']['available_points'] = $summary['available_points'];
        $sampleData['customer']['lifetime_points'] = $summary['lifetime_points'];
        $sampleData['customer']['redeemed_points'] = $summary['redeemed_points'];
        $sampleData['customer']['tier'] = [
            'id' => $tierProgress['tier_id'],
            'name' => $tierProgress['tier_name'],
            'next_name' => $tierProgress['next_tier_name'] ?? 'Max Tier',
            'points_to_next' => $tierProgress['points_to_next'],
            'progress_pct' => $tierProgress['progress_pct'],
        ];

        return [
            'userId' => $userId,
            'data' => $sampleData,
            'tierProgress' => $tierProgress,
        ];
    }

    public function tiers(Request $request): void
    {
        $base = $this->baseVars();
        View::render('customer/tiers.php', 'customer_layout.php', [
            'pageTitle' => 'Membership Levels',
            'activeNav' => 'profile',
            'data' => $base['data'],
            'tierProgress' => $base['tierProgress'],
        ]);
    }

    public function campaigns(Request $request): void
    {
        $base = $this->baseVars();
        View::render('customer/campaigns.php', 'customer_layout.php', [
            'pageTitle' => 'Bonus Campaigns',
            'activeNav' => 'home',
            'data' => $base['data'],
            'liveCampaigns' => $this->campaigns->allActiveVisible(),
            'stackingEnabled' => !empty($this->loyaltyConfig['campaign_stacking_enabled']),
        ]);
    }

    public function badgesChallenges(Request $request): void
    {
        $base = $this->baseVars();
        $overview = $this->gamification->getCustomerOverview($base['userId']);
        View::render('customer/badges_challenges.php', 'customer_layout.php', [
            'pageTitle' => 'Badges & Challenges',
            'activeNav' => 'profile',
            'data' => $base['data'],
            'overview' => $overview,
        ]);
    }

    public function showFeedback(Request $request): void
    {
        $base = $this->baseVars();
        View::render('customer/feedback.php', 'customer_layout.php', [
            'pageTitle' => 'Product Feedback',
            'activeNav' => 'profile',
            'data' => $base['data'],
            'eligibleClaims' => $this->feedbackModel->getEligibleUnreviewedClaims($base['userId']),
            'communityReviews' => $this->feedbackModel->allVisibleCommunity(25),
        ]);
    }

    public function submitFeedback(Request $request): void
    {
        $user = Session::user();
        $userId = (int)($user['id'] ?? 0);
        $claimId = (int)$request->post('claim_id', '0');
        $rating = (int)$request->post('rating', '0');
        $title = $request->post('title');
        $comment = $request->post('comment');

        $res = $this->feedbackService->submitFeedback($userId, $claimId, $rating, $title, $comment, $request->ipHash());
        if (!$res['ok']) {
            Session::flash('error', $res['error'] ?? 'Unable to submit feedback.');
            Response::redirect('index.php?page=customer/feedback');
            return;
        }

        $msg = 'Thank you! Your verified product feedback has been recorded.';
        if (!empty($res['new_badges'])) {
            $msg .= ' New badge unlocked: ' . implode(', ', $res['new_badges']) . '.';
        }
        Session::flash('success', $msg);
        Response::redirect('index.php?page=customer/feedback');
    }
}
