<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Helpers\Auth;
use App\Helpers\Flash;
use App\Helpers\Request;
use App\Helpers\Response;

/**
 * Require an authenticated session for a route.
 *
 * Browsers are redirected to the login screen with the original destination
 * remembered; Fetch/JSON clients receive a 401 payload instead of HTML.
 */
final class AuthMiddleware
{
    /**
     * @param callable(Request): Response $next
     */
    public function handle(Request $request, callable $next): Response
    {
        if (Auth::check()) {
            return $next($request);
        }

        if ($request->wantsJson()) {
            return Response::json([
                'error' => true,
                'status' => 401,
                'message' => 'Your session has expired. Please sign in again.',
            ], 401);
        }

        Auth::setIntended($request->path());
        Flash::error('Please sign in to continue.');

        return Response::redirect('/login');
    }
}
