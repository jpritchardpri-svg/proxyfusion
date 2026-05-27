<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Session;
use App\Helpers\Validator;
use App\Models\AuthModel;

/**
 * Authentication controller.
 */
final class AuthController extends BaseController
{
    private AuthModel $auth;

    public function __construct()
    {
        $this->auth = new AuthModel();
    }

    public function loginForm(): void
    {
        $this->requireGuest();
        $this->render('auth/login', [
            'authDriver' => AuthModel::authDriver(),
            'usesLdap' => AuthModel::usesLdap(),
        ], 'Login');
    }

    public function login(): void
    {
        $this->requireGuest();
        $this->verifyCsrf();

        $validator = new Validator();
        $data = $validator->validate($_POST, [
            'username' => 'required|string|max:64|username',
            'password' => AuthModel::passwordValidationRules(),
        ]);

        if ($validator->fails()) {
            Session::flash('error', implode(' ', $validator->errors()));
            redirect('/login');
        }

        if (!$this->auth->attempt($data['username'], $data['password'])) {
            Session::flash('error', 'Invalid username or password.');
            redirect('/login');
        }

        redirect('/dashboard');
    }

    public function logout(): void
    {
        $this->requireAuth();
        $this->verifyCsrf();
        $this->auth->logout();
        redirect('/login');
    }
}
