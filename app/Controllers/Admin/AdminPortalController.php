<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\View;

/**
 * Renders authenticated Admin Portal screens.
 * Operational tables and charts remain Phase 2 sample placeholders until Phases 4-6.
 */
final class AdminPortalController
{
    public function show(Request $request, string $view, array $meta): void
    {
        $data = require TR_BASE_PATH . '/app/Views/sample_data.php';

        View::render($view, 'admin_layout.php', [
            'data' => $data,
            'pageTitle' => $meta['title'],
            'pageSubtitle' => $meta['subtitle'] ?? '',
            'activeNav' => $meta['nav'] ?? 'dashboard',
            'loadCharts' => !empty($meta['charts']),
        ]);
    }
}
