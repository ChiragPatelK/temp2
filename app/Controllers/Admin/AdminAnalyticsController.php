<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Models\AuditLogModel;
use App\Services\AdminAnalyticsService;

/**
 * Handles Phase 6 Admin Analytics Dashboard, CSV Reporting Export, and Audit Log Viewer.
 */
final class AdminAnalyticsController
{
    private AdminAnalyticsService $analytics;
    private AuditLogModel $audit;

    public function __construct(AdminAnalyticsService $analytics, AuditLogModel $audit)
    {
        $this->analytics = $analytics;
        $this->audit = $audit;
    }

    public function dashboard(Request $request): void
    {
        $range = $request->query('range', '30d') ?? '30d';
        $from = $request->query('from');
        $to = $request->query('to');
        $dateRange = $this->analytics->resolveDateRange($range, $from, $to);
        $analyticsData = $this->analytics->getDashboardData($dateRange);

        View::render('admin/dashboard.php', 'admin_layout.php', [
            'pageTitle' => 'Admin Dashboard',
            'pageSubtitle' => 'Live loyalty operations, points liability, campaign performance & fraud queue',
            'activeNav' => 'dashboard',
            'loadCharts' => true,
            'analytics' => $analyticsData,
        ]);
    }

    public function exportCsv(Request $request): void
    {
        $range = $request->query('range', '30d') ?? '30d';
        $from = $request->query('from');
        $to = $request->query('to');
        $dateRange = $this->analytics->resolveDateRange($range, $from, $to);
        $data = $this->analytics->getDashboardData($dateRange);

        $adminId = (int)(Session::user()['id'] ?? 0);
        $this->audit->record(
            $adminId,
            'admin',
            'analytics.export',
            'analytics_report',
            null,
            ['range' => $dateRange['range'], 'label' => $dateRange['label']],
            $request->ipHash()
        );

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="truereward-analytics-' . $dateRange['range'] . '.csv"');
        $out = fopen('php://output', 'w');
        if ($out !== false) {
            fputcsv($out, ['Metric', 'Value', 'Date Range']);
            foreach ($data['kpis'] as $k => $v) {
                fputcsv($out, [
                    Response::csvCell((string)$k),
                    Response::csvCell((string)$v),
                    Response::csvCell($dateRange['label']),
                ]);
            }
            fclose($out);
        }
        exit;
    }

    public function auditLog(Request $request): void
    {
        $filters = [
            'role' => $request->query('role', 'all') ?? 'all',
            'action' => $request->query('action', 'all') ?? 'all',
            'date_from' => $request->query('date_from', '') ?? '',
            'date_to' => $request->query('date_to', '') ?? '',
            'search' => $request->query('search', '') ?? '',
        ];
        $page = max(1, (int)($request->query('p') ?? '1'));
        $result = $this->audit->queryAdmin($filters, $page, 25);

        View::render('admin/audit_log.php', 'admin_layout.php', [
            'pageTitle' => 'Audit Log',
            'pageSubtitle' => 'Immutable security, export, reprint, and administrative trail',
            'activeNav' => 'audit',
            'auditResult' => $result,
            'filters' => $filters,
            'distinctActions' => $this->audit->distinctActions(),
        ]);
    }
}
