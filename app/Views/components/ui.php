<?php
/**
 * Shared HTML escaping and reusable UI component helpers (Phase 2).
 */
if (!function_exists('e')) {
    function e($value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('tr_url')) {
    function tr_url(string $page, array $params = []): string
    {
        $query = array_merge(['page' => $page], $params);
        return 'index.php?' . http_build_query($query);
    }
}

if (!function_exists('tr_status_badge')) {
    function tr_status_badge(string $status): string
    {
        $key = strtolower(trim($status));
        $map = [
            'active'          => ['tr-badge-success', 'check-circle', 'Active'],
            'completed'       => ['tr-badge-success', 'check-circle', 'Completed'],
            'fulfilled'       => ['tr-badge-success', 'check-circle', 'Fulfilled'],
            'approved'        => ['tr-badge-success', 'check-circle', 'Approved'],
            'printed'         => ['tr-badge-success', 'printer',      'Printed'],
            'generated'       => ['tr-badge-neutral', 'qr',           'Generated'],
            'redeemed'        => ['tr-badge-neutral', 'check',        'Redeemed'],
            'pending'         => ['tr-badge-warning', 'clock',        'Pending'],
            'in_progress'     => ['tr-badge-warning', 'clock',        'In Progress'],
            'under_review'    => ['tr-badge-warning', 'clock',        'Under Review'],
            'flagged'         => ['tr-badge-warning', 'alert',        'Flagged'],
            'low_stock'       => ['tr-badge-warning', 'alert',        'Low Stock'],
            'blocked'         => ['tr-badge-danger',  'x-circle',     'Blocked'],
            'recalled'        => ['tr-badge-danger',  'alert',        'Recalled'],
            'suspended'       => ['tr-badge-danger',  'x-circle',     'Suspended'],
            'locked'          => ['tr-badge-danger',  'lock',         'Locked'],
            'confirmed_abuse' => ['tr-badge-danger',  'alert',        'Confirmed Abuse'],
            'cancelled'       => ['tr-badge-neutral', 'x-circle',     'Cancelled'],
            'inactive'        => ['tr-badge-neutral', 'x-circle',     'Inactive'],
            'exhausted'       => ['tr-badge-neutral', 'x-circle',     'Exhausted'],
            'dismissed'       => ['tr-badge-neutral', 'check',        'Dismissed'],
            'visible'         => ['tr-badge-success', 'check-circle', 'Visible'],
            'hidden'          => ['tr-badge-neutral', 'x-circle',     'Hidden'],
        ];
        [$cls, $icon, $label] = $map[$key] ?? ['tr-badge-neutral', 'check-circle', ucfirst($status)];
        return '<span class="tr-badge ' . e($cls) . '">' . tr_icon($icon, 'tr-icon') . '<span>' . e($label) . '</span></span>';
    }
}

if (!function_exists('tr_sample_qr_svg')) {
    /**
     * Generates a decorative QR-like placeholder matrix for Phase 2 UI layout only.
     * NOT a valid scannable QR code and cannot verify a real product.
     * Real scannable QR generation is deferred to Phase 4.
     */
    function tr_sample_qr_svg(string $seedText, int $size = 112): string
    {
        $hash = md5($seedText);
        $grid = 11;
        $cell = 8;
        $rects = '';
        for ($y = 0; $y < $grid; $y++) {
            for ($x = 0; $x < $grid; $x++) {
                $isFinder = ($x < 3 && $y < 3) || ($x >= $grid - 3 && $y < 3) || ($x < 3 && $y >= $grid - 3);
                $bitIndex = ($y * $grid + $x) % 32;
                $on = $isFinder || (hexdec($hash[$bitIndex]) % 2 === 0);
                if ($on) {
                    $px = 6 + $x * $cell;
                    $py = 6 + $y * $cell;
                    $rects .= '<rect x="' . $px . '" y="' . $py . '" width="' . ($cell - 1) . '" height="' . ($cell - 1) . '" rx="1.5" fill="#14201C"/>';
                }
            }
        }
        $svg = '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 100 100" role="img" aria-label="Demo Placeholder — Not Scannable (decorative preview for ' . e($seedText) . ')">'
            . '<rect width="100" height="100" rx="8" fill="#FFFFFF" stroke="#E3E8E4"/>'
            . $rects
            . '</svg>';

        return '<div class="d-inline-flex flex-column align-items-center">'
            . $svg
            . '<span class="tr-badge tr-badge-warning mt-1" style="font-size: 0.65rem;">Demo Placeholder — Not Scannable</span>'
            . '</div>';
    }
}
