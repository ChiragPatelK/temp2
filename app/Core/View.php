<?php
declare(strict_types=1);

namespace App\Core;

/**
 * View renderer and presentation helpers.
 */
final class View
{
    public static function render(string $viewFile, string $layoutFile, array $vars = []): void
    {
        require_once TR_BASE_PATH . '/app/Views/components/icons.php';
        require_once TR_BASE_PATH . '/app/Views/components/ui.php';

        $vars['authUser'] = Session::user();
        $vars['flashError'] = Session::getFlash('error');
        $vars['flashSuccess'] = Session::getFlash('success');
        $vars['csrfToken'] = Session::csrfToken();

        extract($vars, EXTR_SKIP);

        ob_start();
        require TR_BASE_PATH . '/app/Views/' . $viewFile;
        $content = ob_get_clean();

        Session::clearOldInput();

        require TR_BASE_PATH . '/app/Views/layouts/' . $layoutFile;
    }
}
