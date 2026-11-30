<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Models\AuditLogModel;
use App\Models\CampaignModel;
use App\Models\FeedbackModel;
use App\Models\FraudEventModel;
use App\Models\MembershipModel;
use App\Models\ProductModel;
use App\Models\UserModel;
use App\Services\FeedbackService;
use App\Services\FraudReviewService;

/**
 * Handles Phase 5 Admin Portal operations:
 * Smart Bonus Campaigns CRUD, Fraud Event Review, Verified Feedback Moderation, and Customer Directory.
 */
final class AdminEnhancementsController
{
    private CampaignModel $campaigns;
    private ProductModel $products;
    private MembershipModel $memberships;
    private FraudEventModel $fraudEvents;
    private FraudReviewService $fraudReview;
    private FeedbackModel $feedbackModel;
    private FeedbackService $feedbackService;
    private UserModel $users;
    private AuditLogModel $audit;
    private array $loyaltyConfig;

    public function __construct(
        CampaignModel $campaigns,
        ProductModel $products,
        MembershipModel $memberships,
        FraudEventModel $fraudEvents,
        FraudReviewService $fraudReview,
        FeedbackModel $feedbackModel,
        FeedbackService $feedbackService,
        UserModel $users,
        AuditLogModel $audit,
        array $loyaltyConfig = []
    ) {
        $this->campaigns = $campaigns;
        $this->products = $products;
        $this->memberships = $memberships;
        $this->fraudEvents = $fraudEvents;
        $this->fraudReview = $fraudReview;
        $this->feedbackModel = $feedbackModel;
        $this->feedbackService = $feedbackService;
        $this->users = $users;
        $this->audit = $audit;
        $this->loyaltyConfig = $loyaltyConfig;
    }

    public function campaigns(Request $request): void
    {
        View::render('admin/campaigns.php', 'admin_layout.php', [
            'pageTitle' => 'Campaign Management',
            'pageSubtitle' => 'Configure smart bonus windows, priorities, and targeted SKUs',
            'activeNav' => 'campaigns',
            'campaigns' => $this->campaigns->allAdmin(),
            'products' => $this->products->allAdmin(),
            'tiers' => $this->memberships->allActiveTiers(),
            'stackingEnabled' => !empty($this->loyaltyConfig['campaign_stacking_enabled']),
        ]);
    }

    public function saveCampaign(Request $request): void
    {
        $user = Session::user();
        $adminId = (int)($user['id'] ?? 0);

        $id = (int)$request->post('campaign_id', '0');
        $name = trim($request->post('name'));
        $description = trim($request->post('description'));
        $type = $request->post('campaign_type', 'bonus_points');
        $bonusValue = (float)$request->post('bonus_value', '0');
        $priority = max(1, (int)$request->post('priority', '100'));
        $minTierRaw = $request->post('min_tier_id');
        $minTierId = ($minTierRaw !== '' && (int)$minTierRaw > 0) ? (int)$minTierRaw : null;
        $maxClaimsRaw = $request->post('max_claims_per_user');
        $maxClaims = ($maxClaimsRaw !== '' && (int)$maxClaimsRaw > 0) ? (int)$maxClaimsRaw : null;
        $startsAt = str_replace('T', ' ', trim($request->post('starts_at')));
        $endsAt = str_replace('T', ' ', trim($request->post('ends_at')));
        $appliesToAll = $request->post('applies_to_all') === '1';
        $isActive = $request->post('is_active') === '1';

        $rawProducts = $_POST['product_ids'] ?? [];
        $productIds = is_array($rawProducts) ? array_values(array_filter(array_map('intval', $rawProducts), static fn($v) => $v > 0)) : [];

        if (mb_strlen($name) < 2 || !in_array($type, ['bonus_points', 'multiplier'], true) || $bonusValue <= 0) {
            Session::flash('error', 'Please enter a valid campaign name, type, and positive bonus value.');
            Response::redirect('index.php?page=admin/campaigns');
            return;
        }
        if ($type === 'multiplier' && $bonusValue <= 1.0) {
            Session::flash('error', 'Multiplier campaigns must have a bonus value greater than 1.0.');
            Response::redirect('index.php?page=admin/campaigns');
            return;
        }
        if ($startsAt === '' || $endsAt === '' || strtotime($endsAt) <= strtotime($startsAt)) {
            Session::flash('error', 'Campaign end date/time must be after the start date/time.');
            Response::redirect('index.php?page=admin/campaigns');
            return;
        }
        if (!$appliesToAll && empty($productIds)) {
            Session::flash('error', 'Select at least one target product or enable "All Products".');
            Response::redirect('index.php?page=admin/campaigns');
            return;
        }

        $startsFormatted = date('Y-m-d H:i:s', strtotime($startsAt));
        $endsFormatted = date('Y-m-d H:i:s', strtotime($endsAt));

        if ($id > 0) {
            $this->campaigns->update(
                $id,
                $name,
                $description,
                $type,
                $bonusValue,
                $appliesToAll,
                $startsFormatted,
                $endsFormatted,
                $priority,
                $minTierId,
                $maxClaims,
                $isActive,
                $productIds
            );
            $this->audit->record($adminId, 'admin', 'campaign.update', 'campaigns', $id, ['name' => $name], $request->ipHash());
            Session::flash('success', "Campaign \"{$name}\" updated.");
        } else {
            $newId = $this->campaigns->create(
                $name,
                $description,
                $type,
                $bonusValue,
                $appliesToAll,
                $startsFormatted,
                $endsFormatted,
                $priority,
                $minTierId,
                $maxClaims,
                $isActive,
                $adminId,
                $productIds
            );
            $this->audit->record($adminId, 'admin', 'campaign.create', 'campaigns', $newId, ['name' => $name], $request->ipHash());
            Session::flash('success', "Campaign \"{$name}\" created.");
        }

        Response::redirect('index.php?page=admin/campaigns');
    }

    public function fraud(Request $request): void
    {
        $filters = [
            'event_type' => $request->query('event_type', 'all') ?? 'all',
            'review_status' => $request->query('review_status', 'all') ?? 'all',
            'date_from' => $request->query('date_from', '') ?? '',
            'date_to' => $request->query('date_to', '') ?? '',
        ];

        View::render('admin/fraud.php', 'admin_layout.php', [
            'pageTitle' => 'Fraud Monitoring & Review Queue',
            'pageSubtitle' => 'Review flagged anomalies without automated bans',
            'activeNav' => 'fraud',
            'fraudEvents' => $this->fraudEvents->queryAdmin($filters, 150),
            'filters' => $filters,
        ]);
    }

    public function reviewFraud(Request $request): void
    {
        $user = Session::user();
        $adminId = (int)($user['id'] ?? 0);
        $eventId = (int)$request->post('event_id', '0');
        $status = $request->post('review_status');
        $notes = $request->post('resolution_notes');

        $res = $this->fraudReview->reviewEvent($eventId, $status, $adminId, $notes, $request->ipHash());
        if (!$res['ok']) {
            Session::flash('error', $res['error'] ?? 'Unable to save fraud review.');
        } else {
            Session::flash('success', 'Fraud event review saved and recorded in audit_logs.');
        }
        Response::redirect('index.php?page=admin/fraud');
    }

    public function feedback(Request $request): void
    {
        View::render('admin/feedback.php', 'admin_layout.php', [
            'pageTitle' => 'Feedback & Reviews Management',
            'pageSubtitle' => 'Moderate verified-claim customer product reviews',
            'activeNav' => 'feedback',
            'feedbackRows' => $this->feedbackModel->allAdmin(),
        ]);
    }

    public function toggleFeedback(Request $request): void
    {
        $user = Session::user();
        $adminId = (int)($user['id'] ?? 0);
        $feedbackId = (int)$request->post('feedback_id', '0');

        $res = $this->feedbackService->toggleVisibility($feedbackId, $adminId, $request->ipHash());
        if (!$res['ok']) {
            Session::flash('error', $res['error'] ?? 'Unable to update feedback visibility.');
        } else {
            $state = !empty($res['is_visible']) ? 'visible' : 'hidden';
            Session::flash('success', "Feedback #{$feedbackId} is now {$state}.");
        }
        Response::redirect('index.php?page=admin/feedback');
    }

    public function customers(Request $request): void
    {
        View::render('admin/customers.php', 'admin_layout.php', [
            'pageTitle' => 'Customer Management',
            'pageSubtitle' => 'Inspect customer balances, tiers, and account statuses',
            'activeNav' => 'customers',
            'customers' => $this->users->allCustomersWithStats(),
        ]);
    }
}
