<?php
declare(strict_types=1);

namespace App\Controllers\Customer;

use App\Core\Request;
use App\Core\Session;
use App\Core\View;

/**
 * Renders authenticated Customer Portal screens.
 * Loyalty figures remain Phase 2 sample placeholders until Phases 4-5.
 */
final class CustomerPortalController
{
    public function show(Request $request, string $view, array $meta): void
    {
        $data = require TR_BASE_PATH . '/app/Views/sample_data.php';
        $authUser = Session::user();
        if ($authUser !== null) {
            $data['customer']['full_name'] = $authUser['full_name'];
            $data['customer']['email'] = $authUser['email'];
            $data['customer']['phone'] = $authUser['phone'] !== '' ? $authUser['phone'] : 'Not provided';
        }

        View::render($view, 'customer_layout.php', [
            'data' => $data,
            'pageTitle' => $meta['title'],
            'activeNav' => $meta['nav'] ?? 'home',
            'loadQrScanner' => !empty($meta['qr']),
        ]);
    }
}
