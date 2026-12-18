<?php
/**
 * NexUse — authentication.
 *
 * MVC layer: Controller.
 * Module owner: Member 4 · interim criterion 1.
 */

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Config;
use App\Core\Mailer;
use App\Core\Session;
use App\Models\EmailVerification;
use App\Models\Notification;
use App\Models\User;

class AuthController extends Controller
{
    /**
     * Create an account. Renders on GET, processes on POST.
     */
    public function register(): void
    {
        Auth::requireGuest();

        if (!Request::isPost()) {
            $this->view('auth.register', [
                'pageTitle'  => 'Create account',
                'authWide'   => true,
                'hideFooter' => true,
                'errors'    => Session::takeErrors(),
            ]);

            return;
        }

        $this->verifyCsrf();

        $name     = Request::post('name');
        $email    = strtolower(Request::post('email'));
        $phone    = Request::post('phone');
        $city     = Request::post('city');
        $password = (string) Request::raw('password', '');
        $confirm  = (string) Request::raw('password_confirm', '');

        $errors = [];

        if ($name === '') {
            $errors['name'] = 'Enter your name.';
        } elseif (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            $errors['name'] = 'Your name must be between 2 and 100 characters.';
        }

        if ($email === '') {
            $errors['email'] = 'Enter your email address.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'That does not look like a valid email address.';
        } elseif (User::emailTaken($email)) {
            $errors['email'] = 'An account already uses that email address. Sign in instead.';
        }

        if ($phone !== '' && !valid_phone($phone)) {
            $errors['phone'] = 'Enter a phone number in digits, such as 0771234567, or leave it blank.';
        }

        if ($password === '') {
            $errors['password'] = 'Choose a password.';
        } elseif (mb_strlen($password) < PASSWORD_MIN) {
            $errors['password'] = 'Your password must be at least ' . PASSWORD_MIN . ' characters.';
        } elseif ($password !== $confirm) {
            $errors['password_confirm'] = 'The two passwords do not match.';
        }

        if (!empty($errors)) {
            $this->redirectWithErrors('/register', $errors);
        }

        $userId = User::register(
            $name,
            $email,
            $password,
            $phone !== '' ? $phone : null,
            $city !== '' ? $city : null
        );

        /* Signed in straight away, so they can look around — but posting,
           requesting and messaging wait until the address is confirmed. */
        Auth::login($userId);

        Notification::raise(
            $userId,
            'system',
            'Welcome to NexUse',
            'Confirm your email address, then post something you no longer use or browse what your neighbours have offered.',
            '/email/verify'
        );

        $result = EmailVerification::send((array) User::find($userId));

        $this->flash('success', 'Account created. Welcome to NexUse, ' . explode(' ', $name)[0] . '.');
        $this->flashVerificationResult($result, $email);
        $this->redirect('/email/verify');
    }

    /* ------------------------------------------------ email verification -- */

    /**
     * GET with a token: confirm the address. GET without one: the page that
     * tells an unconfirmed member what to do next.
     */
    public function verifyEmail(): void
    {
        $token = Request::queryString('token');

        if ($token !== '') {
            $verified = EmailVerification::consume($token);

            if ($verified === null) {
                $this->flash('error', 'That link has expired or has already been used. Sign in and ask for a new one.');
                $this->redirect(Auth::check() ? '/email/verify' : '/login');
            }

            Notification::raise(
                (int) $verified['user_id'],
                'system',
                'Email address confirmed',
                'Your profile now shows a confirmed email address. You can post, request and message.',
                '/profile'
            );

            $this->flash('success', 'Thank you — your email address is confirmed.');
            $this->redirect(Auth::check() ? '/' : '/login');
        }

        $user = Auth::requireLogin();

        if (is_verified($user)) {
            $this->flash('info', 'Your email address is already confirmed.');
            $this->redirect('/profile');
        }

        $this->view('auth.verify', [
            'pageTitle' => 'Confirm your email',
            'formWidth' => true,
            'user'      => $user,
            'wait'      => EmailVerification::secondsUntilResend((int) $user['user_id']),
            'driver'    => Mailer::driver(),
        ]);
    }

    /**
     * Send a fresh link.
     */
    public function resendVerification(): void
    {
        $user = Auth::requireLogin();
        $this->requirePost('/email/verify');
        $this->verifyCsrf();

        if (is_verified($user)) {
            $this->redirect('/profile');
        }

        $wait = EmailVerification::secondsUntilResend((int) $user['user_id']);

        if ($wait > 0) {
            $this->flash('error', 'Please wait ' . $wait . ' seconds before asking for another link.');
            $this->redirect('/email/verify');
        }

        $this->flashVerificationResult(EmailVerification::send($user), (string) $user['email']);
        $this->redirect('/email/verify');
    }

    /**
     * Say what happened to the email.
     *
     * With the log driver nothing leaves the machine, so on a development
     * setup (debug on) the link is shown on screen as well — otherwise a demo
     * would need someone to dig an .eml file out of storage/mail.
     *
     * @param array{sent: bool, link: string, error: string} $result
     */
    private function flashVerificationResult(array $result, string $email): void
    {
        if (!$result['sent']) {
            $this->flash('error', 'We could not send the confirmation email just now. Try "Send a new link" in a minute.'
                . (Config::get('debug') ? ' (' . $result['error'] . ')' : ''));

            return;
        }

        if (Mailer::driver() === 'log') {
            $this->flash('info', 'Email is in log mode, so the message was saved to storage/mail instead of sent.'
                . (Config::get('debug') ? ' Development link: ' . $result['link'] : ''));

            return;
        }

        $this->flash('info', 'We sent a confirmation link to ' . $email . '. Check your inbox, and the spam folder.');
    }

    /**
     * Sign in. Renders on GET, processes on POST.
     */
    public function login(): void
    {
        Auth::requireGuest();

        if (!Request::isPost()) {
            $this->view('auth.login', [
                'pageTitle'  => 'Sign in',
                'authWide'   => true,
                'hideFooter' => true,
                'errors'    => Session::takeErrors(),
            ]);

            return;
        }

        $this->verifyCsrf();

        $email    = strtolower(Request::post('email'));
        $password = (string) Request::raw('password', '');

        if ($email === '' || $password === '') {
            $this->redirectWithErrors('/login', ['form' => 'Enter your email address and password.']);
        }

        $user = User::findByEmail($email);

        // The same message either way, so the form cannot be used to discover
        // which email addresses have accounts.
        if ($user === null || !password_verify($password, (string) $user['password_hash'])) {
            $this->redirectWithErrors('/login', ['form' => 'Those details do not match an account.']);
        }

        if ($user['status'] === 'suspended') {
            $this->redirectWithErrors('/login', [
                'form' => deactivated_message($user),
            ]);
        }

        // Upgrade the stored hash if PHP's default cost has moved on.
        if (password_needs_rehash((string) $user['password_hash'], PASSWORD_DEFAULT)) {
            User::setPassword((int) $user['user_id'], $password);
        }

        Auth::login((int) $user['user_id']);

        $this->flash('success', 'Signed in as ' . $user['name'] . '.');

        $target = Session::get('redirect_after_login');
        Session::forget('redirect_after_login');

        // Only follow a same-site path, never an absolute URL.
        if (is_string($target) && str_starts_with($target, '/') && !str_starts_with($target, '//')) {
            header('Location: ' . $target);
            exit;
        }

        $this->redirect($user['role'] === 'admin' ? '/admin' : '/');
    }

    /**
     * Sign out. POST only, with a CSRF check, so a stray link cannot do it.
     */
    public function logout(): void
    {
        $this->requirePost();
        $this->verifyCsrf();

        Auth::logout();

        $this->flash('success', 'You have been signed out.');
        $this->redirect('/');
    }
}
