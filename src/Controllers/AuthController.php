<?php

declare(strict_types=1);

namespace Clubmanager\Controllers;

use Clubmanager\Core\Controller;
use Clubmanager\Core\Request;
use Clubmanager\Core\Auth;
use Clubmanager\Core\I18n;
use Clubmanager\Core\Session;
use Clubmanager\Services\AuditService;

/**
 * Authentication Controller
 *
 * Handles user sign in, language selection persistence, and session termination.
 *
 * @package Clubmanager\Controllers
 * @author  Reinhard Schiessl
 */
class AuthController extends Controller
{
    public function showPasswordForm(Request $request): void
    {
        $this->render('auth/password');
    }

    public function changePassword(Request $request): void
    {
        if (!$this->validateCsrf($request)) {
            return;
        }

        $user = Auth::user();
        if (!$user) {
            $this->redirect('/login');
            return;
        }

        $currentPassword = $request->post('current_password');
        $password = $request->post('password');
        $confirmation = $request->post('password_confirmation');

        if (!is_string($currentPassword) || !$user->verifyPassword($currentPassword)) {
            $this->flash('danger', __('password_current_invalid'));
        } elseif (!is_string($password) || mb_strlen($password) < 8) {
            $this->flash('danger', __('user_password_min_length'));
        } elseif (!is_string($confirmation) || $password !== $confirmation) {
            $this->flash('danger', __('password_confirmation_mismatch'));
        } else {
            $user->setPassword($password);
            $user->remember_token = null;
            $user->updated_at = date('Y-m-d H:i:s');
            if ($user->save()) {
                AuditService::log('USER_PASSWORD_CHANGED', 'users', (int) $user->id, null, null, (int) $user->id);
                session_regenerate_id(true);
                $this->flash('success', __('password_change_success'));
            } else {
                $this->flash('danger', __('password_change_failed'));
            }
        }

        $this->redirect('/account/password');
    }
    /**
     * Display the login page.
     *
     * @param Request $request
     * @return void
     */
    public function showLogin(Request $request): void
    {
        $selectedLocale = $request->query('lang') ?: Session::get('user_locale', 'de');
        I18n::setLocale($selectedLocale);

        $this->render('auth/login', [
            'locale' => $selectedLocale,
        ], 'auth');
    }

    /**
     * Authenticate credentials.
     *
     * @param Request $request
     * @return void
     */
    public function login(Request $request): void
    {
        if (!$this->validateCsrf($request)) {
            return;
        }

        $email = (string) $request->post('email', '');
        $password = (string) $request->post('password', '');
        $locale = (string) $request->post('locale', 'de');
        $remember = (bool) $request->post('remember_me', false);

        I18n::setLocale($locale);

        if (Auth::attempt($email, $password, $locale, $remember)) {
            $this->flash('success', __('dashboard_welcome') . ', ' . e(Auth::user()->name) . '!');
            $this->redirect('/dashboard');
        } else {
            $this->flash('danger', __('login_failed'));
            $this->redirect('/login?lang=' . urlencode($locale));
        }
    }

    /**
     * Switch UI language and redirect back.
     *
     * @param Request $request
     * @return void
     */
    public function switchLanguage(Request $request): void
    {
        if (!$this->validateCsrf($request)) {
            return;
        }

        $locale = $request->post('lang', 'de');
        I18n::setLocale($locale);
        $locale = I18n::getLocale();
        Session::set('user_locale', $locale);

        $user = Auth::user();
        if ($user) {
            $user->locale = $locale;
            $user->save();
        }

        $referer = $_SERVER['HTTP_REFERER'] ?? '/dashboard';
        $this->redirect($referer);
    }

    /**
     * Log out user.
     *
     * @param Request $request
     * @return void
     */
    public function logout(Request $request): void
    {
        if (!$this->validateCsrf($request)) {
            return;
        }

        Auth::logout();
        $this->flash('success', __('logout_success'));
        $this->redirect('/login');
    }
}
