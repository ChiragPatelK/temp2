<?php
declare(strict_types=1);

namespace App\Services;

use PDO;

/**
 * Real database-backed analytics & reporting service for the Admin Dashboard (Phase 6).
 * All figures are computed directly from authoritative MySQL/MariaDB tables using prepared statements.
 */
final class AdminAnalyticsService
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Resolves preset or custom date filters safely.
     *
     * @return array{range: string, from_date: ?string, to_date: ?string, from_dt: ?string, to_dt: ?string, label: string}
     */
    public function resolveDateRange(string $range, ?string $from = null, ?string $to = null): array
    {
        $range = in_array($range, ['7d', '30d', '90d', 'all', 'custom'], true) ? $range : '30d';

        if ($range === 'all') {
            return [
                'range' => 'all',
                'from_date' => null,
                'to_date' => null,
                'from_dt' => null,
                'to_dt' => null,
                'label' => 'All Time',
            ];
        }

        if ($range === 'custom' && $from !== null && $to !== null
            && preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)
            && preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
            if ($from > $to) {
                [$from, $to] = [$to, $from];
            }
            return [
                'range' => 'custom',
                'from_date' => $from,
                'to_date' => $to,
                'from_dt' => $from . ' 00:00:00',
                'to_dt' => $to . ' 23:59:59',
                'label' => "{$from} to {$to}",
            ];
        }

        $days = match ($range) {
            '7d' => 7,
            '90d' => 90,
            default => 30,
        };
        $effectiveRange = $days === 7 ? '7d' : ($days === 90 ? '90d' : '30d');
        $fromDate = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));
        $toDate = date('Y-m-d');

        return [
            'range' => $effectiveRange,
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'from_dt' => $fromDate . ' 00:00:00',
            'to_dt' => $toDate . ' 23:59:59',
            'label' => "Last {$days} Days",
        ];
    }

    public function getDashboardData(array $dateRange): array
    {
        $fromDt = $dateRange['from_dt'];
        $toDt = $dateRange['to_dt'];

        // 1. Customer & Engagement KPIs
        $custRow = $this->pdo->query(
            "SELECT COUNT(*) AS total_customers,
                    SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS active_customers
             FROM users WHERE role = 'customer'"
        )->fetch() ?: ['total_customers' => 0, 'active_customers' => 0];

        $engagedStmt = $this->prepareDateQuery(
            "SELECT COUNT(DISTINCT user_id) FROM product_claims WHERE claim_status <> 'reversed'",
            'claimed_at',
            $fromDt,
            $toDt
        );
        $engagedCustomers = (int)$engagedStmt->fetchColumn();

        // 2. Products & Batches KPIs
        $prodRow = $this->pdo->query(
            "SELECT COUNT(*) AS total_products, SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) AS active_products FROM products"
        )->fetch() ?: ['total_products' => 0, 'active_products' => 0];

        $batchRow = $this->pdo->query(
            "SELECT COUNT(*) AS total_batches,
                    SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS active_batches,
                    SUM(CASE WHEN status = 'recalled' THEN 1 ELSE 0 END) AS recalled_batches
             FROM product_batches"
        )->fetch() ?: ['total_batches' => 0, 'active_batches' => 0, 'recalled_batches' => 0];

        // 3. Product Codes Inventory Breakdown
        $codesRow = $this->pdo->query(
            "SELECT COUNT(*) AS total_codes,
                    SUM(CASE WHEN status = 'redeemed' THEN 1 ELSE 0 END) AS redeemed_codes,
                    SUM(CASE WHEN status IN ('generated', 'printed') THEN 1 ELSE 0 END) AS unused_codes,
                    SUM(CASE WHEN status = 'blocked' THEN 1 ELSE 0 END) AS blocked_codes,
                    SUM(CASE WHEN status = 'recalled' THEN 1 ELSE 0 END) AS recalled_codes
             FROM product_codes"
        )->fetch() ?: [];

        // 4. Claims & Points Ledger KPIs (range-filtered earned/redeemed + authoritative global liability)
        $claimsInRange = (int)$this->prepareDateQuery(
            "SELECT COUNT(*) FROM product_claims WHERE claim_status <> 'reversed'",
            'claimed_at',
            $fromDt,
            $toDt
        )->fetchColumn();

        $ledgerRangeRow = $this->prepareDateQuery(
            "SELECT COALESCE(SUM(CASE WHEN entry_type IN ('claim_base','campaign_bonus','challenge_reward') THEN points_delta ELSE 0 END), 0) AS earned_pts,
                    COALESCE(SUM(CASE WHEN entry_type = 'redemption_debit' THEN ABS(points_delta) ELSE 0 END), 0) AS redeemed_pts
             FROM points_ledger WHERE 1=1",
            'created_at',
            $fromDt,
            $toDt
        )->fetch() ?: ['earned_pts' => 0, 'redeemed_pts' => 0];

        $outstandingLiability = (int)$this->pdo->query(
            "SELECT COALESCE(SUM(pl.points_delta), 0)
             FROM points_ledger pl
             INNER JOIN users u ON u.id = pl.user_id
             WHERE u.role = 'customer'"
        )->fetchColumn();

        // 5. Reward Redemptions KPIs
        $redRow = $this->prepareDateQuery(
            "SELECT COUNT(*) AS total_redemptions,
                    SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending_count,
                    SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) AS approved_count,
                    SUM(CASE WHEN status = 'fulfilled' THEN 1 ELSE 0 END) AS fulfilled_count,
                    SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled_count
             FROM reward_redemptions WHERE 1=1",
            'created_at',
            $fromDt,
            $toDt
        )->fetch() ?: [];

        // 6. Fraud Queue KPIs
        $fraudRow = $this->pdo->query(
            "SELECT SUM(CASE WHEN review_status IN ('flagged', 'under_review') THEN 1 ELSE 0 END) AS open_fraud,
                    SUM(CASE WHEN review_status IN ('flagged', 'under_review') AND severity = 'high' THEN 1 ELSE 0 END) AS high_fraud
             FROM fraud_events"
        )->fetch() ?: ['open_fraud' => 0, 'high_fraud' => 0];

        // 7. Time-Series Trends (Daily buckets)
        $trends = $this->buildDailyTrends($fromDt, $toDt);

        // 8. Category Share (Claims by Product Category)
        $catStmt = $this->prepareDateQuery(
            "SELECT p.category, COUNT(*) AS cnt
             FROM product_claims pc
             INNER JOIN products p ON p.id = pc.product_id
             WHERE pc.claim_status <> 'reversed'",
            'pc.claimed_at',
            $fromDt,
            $toDt,
            ' GROUP BY p.category ORDER BY cnt DESC'
        );
        $catRows = $catStmt->fetchAll();

        // 9. Campaign Performance
        $campStmt = $this->prepareDateQuery(
            "SELECT c.name, COUNT(DISTINCT pc.id) AS claim_count,
                    COALESCE(SUM(COALESCE(pcc.bonus_points_awarded, pc.bonus_points_awarded)), 0) AS bonus_awarded
             FROM campaigns c
             LEFT JOIN product_claim_campaigns pcc ON pcc.campaign_id = c.id
             LEFT JOIN product_claims pc ON (pc.id = pcc.product_claim_id OR (pcc.id IS NULL AND pc.campaign_id = c.id))
                AND pc.claim_status <> 'reversed'",
            'pc.claimed_at',
            $fromDt,
            $toDt,
            ' GROUP BY c.id, c.name ORDER BY claim_count DESC, bonus_awarded DESC LIMIT 8',
            true
        );
        $campRows = $campStmt->fetchAll();

        // 10. Membership-Tier Distribution (All registered customers)
        $tierRows = $this->pdo->query(
            "SELECT mt.name AS tier_name, COUNT(u.id) AS customer_count
             FROM membership_tiers mt
             LEFT JOIN (
                 SELECT u.id, COALESCE(cm.tier_id, (SELECT id FROM membership_tiers WHERE is_active = 1 ORDER BY sort_order ASC, id ASC LIMIT 1)) AS effective_tier_id
                 FROM users u
                 LEFT JOIN customer_memberships cm ON cm.user_id = u.id
                 WHERE u.role = 'customer'
             ) u ON u.effective_tier_id = mt.id
             WHERE mt.is_active = 1
             GROUP BY mt.id, mt.name
             ORDER BY mt.sort_order ASC, mt.id ASC"
        )->fetchAll();

        // 11. Product & Batch Performance (Top Products)
        $prodPerfStmt = $this->prepareDateQuery(
            "SELECT p.name, p.sku, COUNT(pc.id) AS claim_count,
                    COALESCE(SUM(pc.total_points_awarded), 0) AS points_awarded
             FROM products p
             LEFT JOIN product_claims pc ON pc.product_id = p.id AND pc.claim_status <> 'reversed'",
            'pc.claimed_at',
            $fromDt,
            $toDt,
            ' GROUP BY p.id, p.name, p.sku ORDER BY claim_count DESC, p.id ASC LIMIT 6',
            true
        );
        $prodPerfRows = $prodPerfStmt->fetchAll();

        // 12. Recent Audit & Open Fraud Queue
        $recentAudit = $this->pdo->query(
            "SELECT al.id, al.action, al.actor_role, al.resource_type, al.resource_id, al.metadata_json, al.created_at,
                    u.full_name AS actor_name
             FROM audit_logs al
             LEFT JOIN users u ON u.id = al.actor_user_id
             ORDER BY al.id DESC
             LIMIT 6"
        )->fetchAll();

        $recentFraud = $this->pdo->query(
            "SELECT fe.id, fe.event_type, fe.severity, fe.review_status, fe.details_json, fe.created_at,
                    u.full_name AS customer_name, pc.serial_number AS code_serial
             FROM fraud_events fe
             LEFT JOIN users u ON u.id = fe.user_id
             LEFT JOIN product_codes pc ON pc.id = fe.product_code_id
             ORDER BY fe.id DESC
             LIMIT 5"
        )->fetchAll();

        return [
            'date_range' => $dateRange,
            'kpis' => [
                'total_customers' => (int)$custRow['total_customers'],
                'active_customers' => (int)$custRow['active_customers'],
                'engaged_customers' => $engagedCustomers,
                'total_products' => (int)$prodRow['total_products'],
                'active_products' => (int)$prodRow['active_products'],
                'total_batches' => (int)$batchRow['total_batches'],
                'active_batches' => (int)$batchRow['active_batches'],
                'recalled_batches' => (int)$batchRow['recalled_batches'],
                'total_codes' => (int)($codesRow['total_codes'] ?? 0),
                'redeemed_codes' => (int)($codesRow['redeemed_codes'] ?? 0),
                'unused_codes' => (int)($codesRow['unused_codes'] ?? 0),
                'blocked_codes' => (int)($codesRow['blocked_codes'] ?? 0),
                'recalled_codes' => (int)($codesRow['recalled_codes'] ?? 0),
                'claims_in_range' => $claimsInRange,
                'points_earned' => (int)$ledgerRangeRow['earned_pts'],
                'points_redeemed' => (int)$ledgerRangeRow['redeemed_pts'],
                'outstanding_liability' => $outstandingLiability,
                'redemptions_total' => (int)($redRow['total_redemptions'] ?? 0),
                'redemptions_pending' => (int)($redRow['pending_count'] ?? 0),
                'redemptions_approved' => (int)($redRow['approved_count'] ?? 0),
                'redemptions_fulfilled' => (int)($redRow['fulfilled_count'] ?? 0),
                'redemptions_cancelled' => (int)($redRow['cancelled_count'] ?? 0),
                'open_fraud' => (int)($fraudRow['open_fraud'] ?? 0),
                'high_fraud' => (int)($fraudRow['high_fraud'] ?? 0),
            ],
            'charts' => [
                'trends' => $trends,
                'categories' => [
                    'labels' => array_column($catRows, 'category'),
                    'values' => array_map('intval', array_column($catRows, 'cnt')),
                ],
                'redemption_statuses' => [
                    'labels' => ['Pending', 'Approved', 'Fulfilled', 'Cancelled'],
                    'values' => [
                        (int)($redRow['pending_count'] ?? 0),
                        (int)($redRow['approved_count'] ?? 0),
                        (int)($redRow['fulfilled_count'] ?? 0),
                        (int)($redRow['cancelled_count'] ?? 0),
                    ],
                ],
                'campaigns' => [
                    'labels' => array_column($campRows, 'name'),
                    'claims' => array_map('intval', array_column($campRows, 'claim_count')),
                    'bonus' => array_map('intval', array_column($campRows, 'bonus_awarded')),
                ],
                'tiers' => [
                    'labels' => array_column($tierRows, 'tier_name'),
                    'values' => array_map('intval', array_column($tierRows, 'customer_count')),
                ],
                'products' => $prodPerfRows,
            ],
            'recent_audit' => $recentAudit,
            'recent_fraud' => $recentFraud,
        ];
    }

    private function buildDailyTrends(?string $fromDt, ?string $toDt): array
    {
        $claimsByDay = $this->fetchDailyMap(
            "SELECT DATE(claimed_at) AS d, COUNT(*) AS cnt FROM product_claims WHERE claim_status <> 'reversed'",
            'claimed_at',
            $fromDt,
            $toDt
        );
        $engagedByDay = $this->fetchDailyMap(
            "SELECT DATE(claimed_at) AS d, COUNT(DISTINCT user_id) AS cnt FROM product_claims WHERE claim_status <> 'reversed'",
            'claimed_at',
            $fromDt,
            $toDt
        );
        $regsByDay = $this->fetchDailyMap(
            "SELECT DATE(created_at) AS d, COUNT(*) AS cnt FROM users WHERE role = 'customer'",
            'created_at',
            $fromDt,
            $toDt
        );
        $redsByDay = $this->fetchDailyMap(
            "SELECT DATE(created_at) AS d, COUNT(*) AS cnt FROM reward_redemptions WHERE 1=1",
            'created_at',
            $fromDt,
            $toDt
        );
        $earnedByDay = $this->fetchDailyMap(
            "SELECT DATE(created_at) AS d, COALESCE(SUM(points_delta), 0) AS cnt FROM points_ledger WHERE entry_type IN ('claim_base','campaign_bonus','challenge_reward')",
            'created_at',
            $fromDt,
            $toDt
        );
        $spentByDay = $this->fetchDailyMap(
            "SELECT DATE(created_at) AS d, COALESCE(SUM(ABS(points_delta)), 0) AS cnt FROM points_ledger WHERE entry_type = 'redemption_debit'",
            'created_at',
            $fromDt,
            $toDt
        );

        $allDates = array_unique(array_merge(
            array_keys($claimsByDay),
            array_keys($regsByDay),
            array_keys($redsByDay),
            array_keys($earnedByDay),
            array_keys($spentByDay)
        ));
        sort($allDates);

        // If a bounded window has <= 31 days and some activity, or even empty, keep clean sorted labels
        if ($fromDt !== null && $toDt !== null && count($allDates) > 0 && (strtotime($toDt) - strtotime($fromDt)) <= 31 * 86400) {
            $filled = [];
            $cur = strtotime(substr($fromDt, 0, 10));
            $end = strtotime(substr($toDt, 0, 10));
            while ($cur <= $end) {
                $filled[] = date('Y-m-d', $cur);
                $cur += 86400;
            }
            $allDates = $filled;
        }

        $claims = [];
        $engaged = [];
        $regs = [];
        $reds = [];
        $earned = [];
        $spent = [];
        foreach ($allDates as $d) {
            $claims[] = $claimsByDay[$d] ?? 0;
            $engaged[] = $engagedByDay[$d] ?? 0;
            $regs[] = $regsByDay[$d] ?? 0;
            $reds[] = $redsByDay[$d] ?? 0;
            $earned[] = $earnedByDay[$d] ?? 0;
            $spent[] = $spentByDay[$d] ?? 0;
        }

        return [
            'labels' => $allDates,
            'claims' => $claims,
            'engaged_customers' => $engaged,
            'registrations' => $regs,
            'redemptions' => $reds,
            'points_earned' => $earned,
            'points_redeemed' => $spent,
        ];
    }

    private function fetchDailyMap(string $baseSql, string $dateCol, ?string $fromDt, ?string $toDt): array
    {
        $stmt = $this->prepareDateQuery($baseSql, $dateCol, $fromDt, $toDt, " GROUP BY DATE({$dateCol}) ORDER BY d ASC");
        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $map[(string)$row['d']] = (int)$row['cnt'];
        }
        return $map;
    }

    private function prepareDateQuery(
        string $baseSql,
        string $dateCol,
        ?string $fromDt,
        ?string $toDt,
        string $suffix = '',
        bool $allowNullDate = false
    ): \PDOStatement {
        $params = [];
        $clause = '';
        if ($fromDt !== null && $toDt !== null) {
            if ($allowNullDate) {
                $clause = " AND ({$dateCol} IS NULL OR ({$dateCol} >= :from_dt AND {$dateCol} <= :to_dt))";
            } else {
                $clause = " AND {$dateCol} >= :from_dt AND {$dateCol} <= :to_dt";
            }
            $params[':from_dt'] = $fromDt;
            $params[':to_dt'] = $toDt;
        }
        $stmt = $this->pdo->prepare($baseSql . $clause . $suffix);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, PDO::PARAM_STR);
        }
        $stmt->execute();
        return $stmt;
    }
}
