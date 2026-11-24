<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Auth;
use App\Helpers\Flash;
use App\Helpers\HttpException;
use App\Helpers\Logger;
use App\Helpers\Request;
use App\Helpers\Response;
use App\Helpers\Sanitizer;
use App\Helpers\View;
use App\Models\MenuItem;
use App\Models\User;
use PDOException;
use Throwable;

/**
 * Authentication: login, registration and logout.
 *
 * All POST actions are CSRF-protected. Failed logins are rate-limited per
 * session and every credential check is delegated to App\Models\User.
 */
final class AuthController
{
    private const MAX_LOGIN_ATTEMPTS = 5;
    private const LOCKOUT_SECONDS = 300;
    private const THROTTLE_KEY = '_login_throttle';

    private User $users;
    private MenuItem $items;

    public function __construct(?User $users = null, ?MenuItem $items = null)
    {
        $this->users = $users ?? new User();
        $this->items = $items ?? new MenuItem();
    }

    /** Show the sign-in form, or bounce authenticated users home. */
    public function showLogin(Request $request): Response
    {
        if (Auth::check()) {
            return Response::redirect(Auth::homePath(Auth::role()));
        }

        return $this->renderLogin([], ['email' => (string) Flash::old('email', '')]);
    }

    /**
     * Validate credentials and start a session.
     *
     * The response is deliberately generic on failure so an attacker cannot
     * distinguish an unknown email from a wrong password or a disabled account.
     */
    public function login(Request $request): Response
    {
        if (Auth::check()) {
            return Response::redirect(Auth::homePath(Auth::role()));
        }

        $email = Sanitizer::email($request->input('email', ''));
        $old = ['email' => $email];

        if (!Sanitizer::verifyRequest($request)) {
            return $this->renderLogin(
                ['form' => 'Your session expired before the form was submitted. Please try again.'],
                $old,
                419
            );
        }

        $lockedFor = $this->lockoutRemaining();

        if ($lockedFor > 0) {
            return $this->renderLogin([
                'form' => $this->lockoutMessage($lockedFor),
            ], $old, 429);
        }

        $password = Sanitizer::password($request->input('password', ''));
        $errors = [];

        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'Enter the email address linked to your account.';
        }

        if ($password === '') {
            $errors['password'] = 'Enter your password.';
        }

        if ($errors !== []) {
            return $this->renderLogin($errors, $old, 422);
        }

        $user = Auth::attempt($email, $password);

        if ($user === null) {
            $this->recordFailure();

            return $this->renderLogin([
                'form' => 'Those credentials do not match an active SkipLyne account.',
            ], $old, 401);
        }

        $this->clearFailures();

        $firstName = strtok((string) $user['full_name'], ' ') ?: (string) $user['full_name'];
        Flash::success('Welcome back, ' . $firstName . '.');

        return Response::redirect(Auth::pullIntended(Auth::homePath((string) $user['role'])));
    }

    /** Show the registration form for students and teachers. */
    public function showRegister(Request $request): Response
    {
        if (Auth::check()) {
            return Response::redirect(Auth::homePath(Auth::role()));
        }

        return $this->renderRegister([], [
            'full_name' => (string) Flash::old('full_name', ''),
            'email' => (string) Flash::old('email', ''),
        ]);
    }

    /**
     * Create a student or teacher account and sign the new user in.
     *
     * Staff and admin accounts are never created through public registration;
     * those are provisioned by an administrator or the seed script.
     */
    public function register(Request $request): Response
    {
        if (Auth::check()) {
            return Response::redirect(Auth::homePath(Auth::role()));
        }

        $old = [
            'full_name' => Sanitizer::text($request->input('full_name', ''), 120),
            'email' => Sanitizer::email($request->input('email', '')),
        ];

        if (!Sanitizer::verifyRequest($request)) {
            return $this->renderRegister(
                ['form' => 'Your session expired before the form was submitted. Please try again.'],
                $old,
                419
            );
        }

        $rawPassword = (string) $request->input('password', '');
        $confirmation = (string) $request->input('password_confirmation', '');
        $password = Sanitizer::password($rawPassword);
        $errors = [];

        if ($old['full_name'] === '' || mb_strlen($old['full_name']) < 2) {
            $errors['full_name'] = 'Enter your full name (at least 2 characters).';
        } elseif (preg_match("/^[\p{L}][\p{L}\p{M}\s.'-]*$/u", $old['full_name']) !== 1) {
            $errors['full_name'] = 'Use letters, spaces, apostrophes, hyphens or full stops only.';
        }

        if ($old['email'] === '' || filter_var($old['email'], FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'Enter a valid email address.';
        }

        if (strlen($rawPassword) < 8) {
            $errors['password'] = 'Use at least 8 characters for your password.';
        } elseif (strlen($rawPassword) > 72) {
            $errors['password'] = 'Passwords cannot be longer than 72 characters.';
        } elseif (preg_match('/[\p{L}]/u', $password) !== 1 || preg_match('/\d/', $password) !== 1) {
            $errors['password'] = 'Include at least one letter and one number.';
        }

        if ($confirmation === '' || $password !== Sanitizer::password($confirmation)) {
            $errors['password_confirmation'] = 'The two passwords do not match.';
        }

        if (!isset($errors['email']) && $this->users->emailExists($old['email'])) {
            $errors['email'] = 'That email address already has an account. Try signing in instead.';
        }

        if ($errors !== []) {
            return $this->renderRegister($errors, $old, 422);
        }

        try {
            // Self-registration always creates a customer (student) account.
            $user = $this->users->create($old['full_name'], $old['email'], $password, User::ROLE_STUDENT);
        } catch (PDOException $exception) {
            // A concurrent registration can still collide on the unique email.
            if ((string) $exception->getCode() === '23000') {
                return $this->renderRegister([
                    'email' => 'That email address already has an account. Try signing in instead.',
                ], $old, 422);
            }

            Logger::exception($exception, 'Registration failed');

            return $this->renderRegister([
                'form' => 'We could not create your account right now. Please try again shortly.',
            ], $old, 500);
        } catch (Throwable $exception) {
            Logger::exception($exception, 'Registration failed');

            return $this->renderRegister([
                'form' => 'We could not create your account right now. Please try again shortly.',
            ], $old, 500);
        }

        Auth::login($user);
        Flash::success('Your SkipLyne account is ready. Welcome aboard!');

        return Response::redirect(Auth::homePath((string) $user['role']));
    }

    /** Destroy the authenticated session (POST only, CSRF protected). */
    public function logout(Request $request): Response
    {
        if (!Sanitizer::verifyRequest($request)) {
            throw new HttpException(419, 'Your session expired. Please refresh and try again.');
        }

        Auth::logout();
        Flash::success('You have been signed out. See you at lunch.');

        return Response::redirect('/login');
    }

    /**
     * Signed-in landing page. Feature dashboards replace this shared account
     * view as the menu, ordering and kitchen phases are implemented.
     */
    public function account(Request $request): Response
    {
        $user = Auth::user();

        if ($user === null) {
            return Response::redirect('/login');
        }

        $isKitchenStaff = (string) $user['role'] === User::ROLE_STAFF;
        $menuItems = $isKitchenStaff ? $this->items->catalog() : [];
        $popularItemIds = $isKitchenStaff ? $this->items->mostOrderedIds() : [];
        $popularRanks = array_flip($popularItemIds);

        if ($popularRanks !== []) {
            usort($menuItems, static function (array $left, array $right) use ($popularRanks): int {
                return ($popularRanks[(int) $left['id']] ?? PHP_INT_MAX)
                    <=> ($popularRanks[(int) $right['id']] ?? PHP_INT_MAX);
            });
        }

        return View::page('auth.account', [
            'user' => $user,
            'roleLabel' => User::roleLabel((string) $user['role']),
            'menuItems' => $menuItems,
            'popularItemIds' => $popularItemIds,
        ], [
            'title' => 'Your account',
            'body_class' => 'page-account',
            'scripts' => (string) $user['role'] === User::ROLE_STAFF ? ['staff_stock.js'] : [],
        ]);
    }

    /**
     * Render the login view with errors and retained email input.
     *
     * @param array<string, string> $errors
     * @param array<string, mixed>  $old
     */
    private function renderLogin(array $errors, array $old, int $status = 200): Response
    {
        return View::page('auth.login', [
            'errors' => $errors,
            'old' => $old,
        ], [
            'title' => 'Sign in',
            'body_class' => 'page-auth',
            'status' => $status,
        ]);
    }

    /**
     * Render the registration view with errors and retained (non-secret) input.
     *
     * @param array<string, string> $errors
     * @param array<string, mixed>  $old
     */
    private function renderRegister(array $errors, array $old, int $status = 200): Response
    {
        return View::page('auth.register', [
            'errors' => $errors,
            'old' => $old,
        ], [
            'title' => 'Create account',
            'body_class' => 'page-auth',
            'status' => $status,
        ]);
    }

    /** Seconds remaining in the current lockout window (0 when unlocked). */
    private function lockoutRemaining(): int
    {
        $state = $_SESSION[self::THROTTLE_KEY] ?? null;

        if (!is_array($state)) {
            return 0;
        }

        $lockedUntil = (int) ($state['locked_until'] ?? 0);
        $now = time();

        if ($lockedUntil > $now) {
            return $lockedUntil - $now;
        }

        if ($lockedUntil > 0) {
            $this->clearFailures();
        }

        return 0;
    }

    /** Count one failed login attempt and lock the session when necessary. */
    private function recordFailure(): void
    {
        $now = time();
        $state = $_SESSION[self::THROTTLE_KEY] ?? null;

        if (!is_array($state) || (int) ($state['last'] ?? 0) + self::LOCKOUT_SECONDS < $now) {
            $state = ['count' => 0, 'last' => 0, 'locked_until' => 0];
        }

        $state['count'] = (int) ($state['count'] ?? 0) + 1;
        $state['last'] = $now;

        if ($state['count'] >= self::MAX_LOGIN_ATTEMPTS) {
            $state['locked_until'] = $now + self::LOCKOUT_SECONDS;
        }

        $_SESSION[self::THROTTLE_KEY] = $state;
    }

    /** Reset the failed-attempt counter after a successful sign-in. */
    private function clearFailures(): void
    {
        unset($_SESSION[self::THROTTLE_KEY]);
    }

    /** Human-friendly lockout text with a rounded minutes estimate. */
    private function lockoutMessage(int $seconds): string
    {
        $minutes = max(1, (int) ceil($seconds / 60));

        return 'Too many unsuccessful attempts. Please try again in about '
            . $minutes . ' minute' . ($minutes === 1 ? '' : 's') . '.';
    }
}
