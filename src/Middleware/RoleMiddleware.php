<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Helpers\Auth;
use App\Helpers\Flash;
use App\Helpers\HttpException;
use App\Helpers\Request;
use App\Helpers\Response;

/**
 * Restrict a route to one or more roles.
 *
 * Use either the constructor (`new RoleMiddleware([User::ROLE_ADMIN])`) or the
 * fluent factory (`RoleMiddleware::allow(User::ROLE_ADMIN)`) when registering
 * routes. An unauthenticated visitor is redirected to login; an authenticated
 * visitor with the wrong role receives a 403.
 */
final class RoleMiddleware
{
    /** @var list<string> */
    private array $roles;

    /**
     * @param string|list<string> $roles Roles allowed to continue; empty means
     *                                   "any authenticated role".
     */
    public function __construct(string|array $roles = [])
    {
        $this->roles = array_values(array_filter(
            is_array($roles) ? $roles : [$roles],
            static fn (mixed $role): bool => is_string($role) && $role !== ''
        ));
    }

    /** Fluent factory: RoleMiddleware::allow('admin', 'staff'). */
    public static function allow(string ...$roles): self
    {
        return new self($roles);
    }

    /**
     * @param callable(Request): Response $next
     */
    public function handle(Request $request, callable $next): Response
    {
        if (!Auth::check()) {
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

        if ($this->roles !== [] && !Auth::hasRole(...$this->roles)) {
            if ($request->wantsJson()) {
                return Response::json([
                    'error' => true,
                    'status' => 403,
                    'message' => 'You do not have permission to perform this action.',
                ], 403);
            }

            throw HttpException::forbidden('Your account does not have access to that area.');
        }

        return $next($request);
    }
}
