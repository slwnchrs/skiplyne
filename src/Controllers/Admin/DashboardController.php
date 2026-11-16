<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Helpers\Request;
use App\Helpers\Response;
use App\Helpers\View;
use App\Models\Order;

/**
 * Admin dashboard.
 *
 * Read-only summary of the current service day: order count, revenue taken
 * (cancellations excluded) and the live kitchen backlog. All SQL lives in the
 * Order model, so this controller only shapes the view data.
 */
final class DashboardController
{
    private Order $orders;

    public function __construct(?Order $orders = null)
    {
        $this->orders = $orders ?? new Order();
    }

    /** Render the dashboard for today. */
    public function index(Request $request): Response
    {
        $today = date('Y-m-d');

        return View::page('admin.dashboard', [
            'stats' => $this->orders->dashboardStats($today),
            'recentOrders' => $this->orders->todayOrders($today),
            'today' => $today,
        ], [
            'title' => 'Dashboard',
            'body_class' => 'page-admin',
        ]);
    }
}
