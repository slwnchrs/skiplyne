<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Auth;
use App\Helpers\Request;
use App\Helpers\Response;
use App\Helpers\Sanitizer;
use App\Helpers\View;
use App\Models\Notification;

/**
 * Notification inbox.
 *
 * Opening the inbox means the owner has viewed its updates, so they are
 * cleared then. Individual notifications can also be dismissed from the
 * header bell; both actions delete only the signed-in account's rows.
 */
final class NotificationController
{
    private Notification $notifications;

    public function __construct(?Notification $notifications = null)
    {
        $this->notifications = $notifications ?? new Notification();
    }

    /**
     * Show this account's updates once, then clear them.
     *
     * The list is loaded before the delete so the owner still sees what was
     * waiting; shared layout renders afterwards with an empty bell badge.
     */
    public function index(Request $request): Response
    {
        $userId = (int) Auth::id();
        $notifications = $this->notifications->forUser($userId);
        $this->notifications->clearForUser($userId);

        return View::page('auth.notifications', [
            'notifications' => $notifications,
        ], [
            'title' => 'Notifications',
            'body_class' => 'page-notifications',
        ]);
    }

    /** Mark every notification in the signed-in account as viewed (remove). */
    public function markAllRead(Request $request): Response
    {
        $this->verifyCsrf($request);
        $this->notifications->clearForUser((int) Auth::id());

        return Response::redirect($request->header('Referer') ?: '/');
    }

    /** Mark one notification as viewed (remove) for this account only. */
    public function markRead(Request $request): Response
    {
        $this->verifyCsrf($request);
        $id = Sanitizer::int($request->route('id'), 1);

        if ($id !== null) {
            $this->notifications->deleteForUser($id, (int) Auth::id());
        }

        return Response::redirect($request->header('Referer') ?: '/');
    }

    private function verifyCsrf(Request $request): void
    {
        if (!Sanitizer::verifyRequest($request)) {
            throw new \App\Helpers\HttpException(419, 'Your session expired. Please refresh and try again.');
        }
    }
}
