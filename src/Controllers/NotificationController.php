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
 * Notifications remain in the account inbox until explicitly marked read.
 */
final class NotificationController
{
    private Notification $notifications;

    public function __construct(?Notification $notifications = null)
    {
        $this->notifications = $notifications ?? new Notification();
    }

    /** List this account's updates without deleting them. */
    public function index(Request $request): Response
    {
        $userId = (int) Auth::id();
        $notifications = $this->notifications->forUser($userId);

        return View::page('auth.notifications', [
            'notifications' => $notifications,
        ], [
            'title' => 'Notifications',
            'body_class' => 'page-notifications',
        ]);
    }

    /** Mark every notification in the signed-in account as read. */
    public function markAllRead(Request $request): Response
    {
        $this->verifyCsrf($request);
        $this->notifications->markAllReadForUser((int) Auth::id());

        return Response::redirect($request->header('Referer') ?: '/');
    }

    /** Mark one notification as read for the signed-in account only. */
    public function markRead(Request $request): Response
    {
        $this->verifyCsrf($request);
        $id = Sanitizer::int($request->route('id'), 1);

        if ($id !== null) {
            $this->notifications->markReadForUser($id, (int) Auth::id());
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
