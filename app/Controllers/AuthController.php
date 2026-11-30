<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Services\AuthService;

/**
 * Handles customer registration, customer login, admin login, and logout.
 */
final class AuthController
{
    private AuthService $authService;
    private array $sessionConfig;

    public function __construct(AuthService $authService, array $sessionConfig = [])
    {
        $this->authService = $authService;
        $this->sessionConfig = $sessionConfig;
    }

    public function showRegister(Request $request): void
    {
        View::render('auth/register.php', 'auth_layout.php', [
            'pageTitle' => 'Create Account',
            'fieldErrors' => json_decode(Session::getFlash('field_errors') ?? '{}', true) ?: [],
        ]);
    }

    public function register(Request $request): void
    {
        $input = $request->allPost();
        $result = $this->authService->registerCustomer($input, $request->ipHash());

        if (!$result['ok']) {
            Session::setOldInput($input);
            Session::flash('field_errors', json_encode($result['errors']));
            Session::flash('error', 'Please review the highlighted fields below.');
            Response::redirect('index.php?page=auth/register');
            return;
        }

        Session::flash('success', 'Your customer account has been created. Please sign in to continue.');
        Response::redirect('index.php?page=auth/login');
    }

    public function showCustomerLogin(Request $request): void
    {
        View::render('auth/login.php', 'auth_layout.php', [
            'pageTitle' => 'Customer Sign In',
        ]);
    }

    public function loginCustomer(Request $request): void
    {
        $email = $request->post('email');
        $password = (string)($request->allPost()['password'] ?? '');

        $result = $this->authService->login($email, $password, 'customer', $request->ipHash());

        if (!$result['ok']) {
            Session::setOldInput(['email' => $email]);
            Session::flash('error', $result['error'] ?? 'Invalid email or password.');
            Response::redirect('index.php?page=auth/login');
            return;
        }

        Response::redirect('index.php?page=customer/dashboard');
    }

    public function showAdminLogin(Request $request): void
    {
        View::render('admin/login.php', 'auth_layout.php', [
            'pageTitle' => 'Admin Portal Sign In',
        ]);
    }

    public function loginAdmin(Request $request): void
    {
        $email = $request->post('email');
        $password = (string)($request->allPost()['password'] ?? '');

        $result = $this->authService->login($email, $password, 'admin', $request->ipHash());

        if (!$result['ok']) {
            Session::setOldInput(['email' => $email]);
            Session::flash('error', $result['error'] ?? 'Invalid email or password.');
            Response::redirect('index.php?page=admin/login');
            return;
        }

        Response::redirect('index.php?page=admin/dashboard');
    }

    public function logout(Request $request): void
    {
        $role = Session::role();
        $this->authService->logout($request->ipHash());
        Session::start($this->sessionConfig);
        Session::flash('success', 'You have been signed out securely.');

        if ($role === 'admin') {
            Response::redirect('index.php?page=admin/login');
            return;
        }
        Response::redirect('index.php?page=auth/login');
    }
}
