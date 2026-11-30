<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLogModel;
use App\Models\FraudEventModel;

/**
 * Admin human-in-the-loop Fraud Review service (Enhancement 4).
 * Logs review decisions to `audit_logs` without automated bans.
 */
final class FraudReviewService
{
    private FraudEventModel $fraudEvents;
    private AuditLogModel $audit;

    public function __construct(FraudEventModel $fraudEvents, AuditLogModel $audit)
    {
        $this->fraudEvents = $fraudEvents;
        $this->audit = $audit;
    }

    /**
     * @return array{ok: bool, error?: string}
     */
    public function reviewEvent(
        int $eventId,
        string $targetStatus,
        int $adminUserId,
        ?string $notes,
        string $ipHash
    ): array {
        if (!in_array($targetStatus, ['under_review', 'dismissed', 'confirmed_abuse'], true)) {
            return ['ok' => false, 'error' => 'Invalid review decision selected.'];
        }
        $cleanNotes = $notes !== null ? trim($notes) : '';
        if (mb_strlen($cleanNotes) < 3) {
            return ['ok' => false, 'error' => 'Please enter brief resolution notes for the audit trail.'];
        }

        $row = $this->fraudEvents->findById($eventId);
        if ($row === null) {
            return ['ok' => false, 'error' => 'Fraud event not found.'];
        }

        $this->fraudEvents->updateReviewStatus($eventId, $targetStatus, $adminUserId, $cleanNotes);
        $this->audit->record(
            $adminUserId,
            'admin',
            'fraud.review',
            'fraud_events',
            $eventId,
            ['from' => $row['review_status'], 'to' => $targetStatus, 'notes' => mb_substr($cleanNotes, 0, 160)],
            $ipHash
        );

        return ['ok' => true];
    }
}
