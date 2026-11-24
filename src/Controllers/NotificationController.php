<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Auth;
use App\Helpers\Request;
use App\Helpers\Response;
use App\Helpers\View;
use App\Models\Notification;

/**
 * Notification inbox.
 *
 * Opening the page is the "viewed" event: the updates are loaded first and
 * then wiped so each visit shows only what happened since the last check.
 */
final class NotificationController
{
    private Notification $notifications;

    public function __construct(?Notification $notifications = null)
    {
        $this->notifications = $notifications ?? new Notification();
    }

    /** List this account's updates, then clear them. */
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
}
