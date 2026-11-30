<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLogModel;
use App\Models\FeedbackModel;

/**
 * Verified-purchase Product Feedback & Moderation service (Enhancement 6).
 * Does not award bonus points (per ASSUMPTIONS.md).
 */
final class FeedbackService
{
    private FeedbackModel $feedback;
    private GamificationService $gamification;
    private AuditLogModel $audit;

    public function __construct(
        FeedbackModel $feedback,
        GamificationService $gamification,
        AuditLogModel $audit
    ) {
        $this->feedback = $feedback;
        $this->gamification = $gamification;
        $this->audit = $audit;
    }

    /**
     * @return array{ok: bool, error?: string, new_badges?: array}
     */
    public function submitFeedback(
        int $userId,
        int $claimId,
        int $rating,
        ?string $title,
        ?string $comment,
        string $ipHash
    ): array {
        if ($claimId <= 0) {
            return ['ok' => false, 'error' => 'Please select a verified product claim.'];
        }
        if ($rating < 1 || $rating > 5) {
            return ['ok' => false, 'error' => 'Rating must be between 1 and 5 stars.'];
        }

        $cleanTitle = $title !== null ? trim($title) : null;
        $cleanComment = $comment !== null ? trim($comment) : null;
        if ($cleanTitle !== null && mb_strlen($cleanTitle) > 120) {
            return ['ok' => false, 'error' => 'Headline cannot exceed 120 characters.'];
        }
        if ($cleanComment !== null && mb_strlen($cleanComment) > 1000) {
            return ['ok' => false, 'error' => 'Review comment cannot exceed 1,000 characters.'];
        }

        $claim = $this->feedback->findVerifiedClaimForFeedback($claimId, $userId);
        if ($claim === null) {
            return ['ok' => false, 'error' => 'You can only review products from your own verified claims.'];
        }
        if ((string)$claim['claim_status'] === 'reversed') {
            return ['ok' => false, 'error' => 'Reversed claims are not eligible for product feedback.'];
        }
        if ($claim['existing_feedback_id'] !== null) {
            return ['ok' => false, 'error' => 'You have already submitted feedback for this product claim.'];
        }

        $fbId = $this->feedback->create(
            $userId,
            (int)$claim['product_id'],
            $claimId,
            $rating,
            $cleanTitle,
            $cleanComment
        );

        $newBadges = $this->gamification->evaluateBadges($userId);

        $this->audit->record(
            $userId,
            'customer',
            'feedback.submit',
            'product_feedback',
            $fbId,
            ['claim_id' => $claimId, 'product_id' => (int)$claim['product_id'], 'rating' => $rating],
            $ipHash
        );

        return ['ok' => true, 'new_badges' => $newBadges];
    }

    public function toggleVisibility(int $feedbackId, int $adminUserId, string $ipHash): array
    {
        $row = $this->feedback->findById($feedbackId);
        if ($row === null) {
            return ['ok' => false, 'error' => 'Feedback record not found.'];
        }
        $newVis = (int)$row['is_visible'] !== 1;
        $this->feedback->setVisibility($feedbackId, $newVis);
        $this->audit->record(
            $adminUserId,
            'admin',
            $newVis ? 'feedback.restore' : 'feedback.hide',
            'product_feedback',
            $feedbackId,
            ['is_visible' => $newVis],
            $ipHash
        );
        return ['ok' => true, 'is_visible' => $newVis];
    }
}
