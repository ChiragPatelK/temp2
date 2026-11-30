<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLogModel;
use App\Models\FraudEventModel;
use PDO;

/**
 * Admin human-in-the-loop Fraud Review service (Enhancement 4).
 * Uses transactional row locking (`FOR UPDATE`) and atomic audit logging without automated bans.
 */
final class FraudReviewService
{
    private PDO $pdo;
    private FraudEventModel $fraudEvents;
    private AuditLogModel $audit;

    public function __construct(FraudEventModel $fraudEvents, AuditLogModel $audit, ?PDO $pdo = null)
    {
        $this->fraudEvents = $fraudEvents;
        $this->audit = $audit;
        $this->pdo = $pdo ?? $fraudEvents->getPdo();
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
        if ($eventId <= 0) {
            return ['ok' => false, 'error' => 'Invalid fraud event ID.'];
        }
        if (!in_array($targetStatus, ['under_review', 'dismissed', 'confirmed_abuse'], true)) {
            return ['ok' => false, 'error' => 'Invalid review decision selected.'];
        }
        $cleanNotes = $notes !== null ? trim($notes) : '';
        if (mb_strlen($cleanNotes) < 3) {
            return ['ok' => false, 'error' => 'Please enter brief resolution notes for the audit trail.'];
        }

        $this->pdo->beginTransaction();
        try {
            $row = $this->fraudEvents->findByIdForUpdate($eventId);
            if ($row === null) {
                $this->pdo->rollBack();
                return ['ok' => false, 'error' => 'Fraud event not found.'];
            }

            $currentStatus = (string)$row['review_status'];
            $allowedTransitions = [
                'flagged' => ['under_review', 'dismissed', 'confirmed_abuse'],
                'under_review' => ['dismissed', 'confirmed_abuse'],
                'dismissed' => [],
                'confirmed_abuse' => [],
            ];
            $allowed = $allowedTransitions[$currentStatus] ?? [];

            if (!in_array($targetStatus, $allowed, true)) {
                $this->pdo->rollBack();
                if (in_array($currentStatus, ['dismissed', 'confirmed_abuse'], true)) {
                    return ['ok' => false, 'error' => "This fraud event has already been resolved ({$currentStatus}) and cannot be overwritten."];
                }
                if ($currentStatus === $targetStatus) {
                    return ['ok' => false, 'error' => "This fraud event is already marked {$currentStatus}."];
                }
                return ['ok' => false, 'error' => "Invalid review transition from {$currentStatus} to {$targetStatus}."];
            }

            if (!$this->fraudEvents->updateReviewStatusIfCurrent($eventId, $currentStatus, $targetStatus, $adminUserId, $cleanNotes)) {
                $this->pdo->rollBack();
                return ['ok' => false, 'error' => 'Fraud event status changed concurrently. Please refresh and try again.'];
            }

            $this->audit->record(
                $adminUserId,
                'admin',
                'fraud.review',
                'fraud_events',
                $eventId,
                ['from' => $currentStatus, 'to' => $targetStatus, 'notes' => mb_substr($cleanNotes, 0, 160)],
                $ipHash
            );

            $this->pdo->commit();
            return ['ok' => true];
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log('[TrueReward FraudReview] Failed: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'Unable to save fraud review right now. Please try again.'];
        }
    }
}
