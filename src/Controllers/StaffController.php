<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Flash;
use App\Helpers\HttpException;
use App\Helpers\Logger;
use App\Helpers\Request;
use App\Helpers\Response;
use App\Helpers\Sanitizer;
use App\Helpers\View;
use App\Models\Order;
use InvalidArgumentException;
use Throwable;

/**
 * Canteen staff kitchen queue.
 *
 * The queue is intentionally small and touch-first: every active order is a
 * card with one obvious next action. State changes are POSTed with the session
 * CSRF token and answered as JSON for the Fetch API, with a classic
 * flash-and-redirect fallback for non-JavaScript clients.
 */
final class StaffController
{
    private Order $orders;

    public function __construct(?Order $orders = null)
    {
        $this->orders = $orders ?? new Order();
    }

    /** Render the live kitchen queue. */
    public function index(Request $request): Response
    {
        return View::page('staff.kitchen_queue', [
            'orders' => $this->orders->queue(),
            'summary' => $this->orders->queueSummary(),
            'lastUpdated' => date('H:i:s'),
            'refreshMs' => 10000,
        ], [
            'title' => 'Kitchen queue',
            'body_class' => 'page-kitchen',
            'styles' => ['kitchen.css'],
            'scripts' => ['kitchen.js'],
        ]);
    }

    /**
     * Printable invoice for a completed order.
     *
     * The pickup time on this invoice is the timestamp recorded when staff
     * handed the order over, not a slot chosen at checkout.
     */
    public function invoice(Request $request): Response
    {
        $orderId = Sanitizer::int($request->route('id'), 1);
        $order = $orderId === null ? null : $this->orders->find($orderId);

        if ($order === null) {
            throw HttpException::notFound('That order could not be found.');
        }

        return View::page('staff.invoice', [
            'order' => $order,
        ], [
            'title' => 'Invoice ' . $order['order_number'],
            'body_class' => 'page-invoice',
            'styles' => ['invoice.css'],
        ]);
    }

    /**
     * JSON feed used to refresh the queue without a full page reload.
     *
     * The card markup is rendered server-side and returned as an HTML fragment,
     * so the queue has one source of truth for display logic (the view).
     */
    public function data(Request $request): Response
    {
        $orders = $this->orders->queue();
        $summary = $this->orders->queueSummary();

        return Response::json([
            'orders' => $orders,
            'summary' => $summary,
            'count' => count($orders),
            'html' => View::render('staff._queue_cards', ['orders' => $orders]),
            'server_time' => date('c'),
            'server_label' => date('H:i:s'),
        ], 200, ['Cache-Control' => 'no-store, no-cache, must-revalidate']);
    }

    /**
     * Advance or cancel one order.
     *
     * Accepted targets are the keys of Order::transitions() for the current
     * state. The model performs the atomic update; this controller only
     * normalises input and shapes the response.
     */
    public function updateStatus(Request $request): Response
    {
        $orderId = Sanitizer::int($request->route('id'), 1);

        if ($orderId === null) {
            return $this->errorResponse($request, 404, 'That order could not be found.');
        }

        if (!Sanitizer::verifyRequest($request)) {
            return $this->errorResponse($request, 419, 'Your session expired before the update was submitted. Please try again.');
        }

        $targetStatus = Sanitizer::text($request->input('status', ''), 32);

        if ($targetStatus === '') {
            return $this->errorResponse($request, 422, 'Choose an order status to apply.');
        }

        try {
            $order = $this->orders->transition($orderId, $targetStatus);
        } catch (InvalidArgumentException $exception) {
            return $this->errorResponse($request, 422, $exception->getMessage());
        } catch (Throwable $exception) {
            Logger::exception($exception, 'Order status update failed');

            return $this->errorResponse($request, 500, 'The order could not be updated right now. Please try again.');
        }

        if ($order === null) {
            return $this->errorResponse($request, 404, 'That order could not be found.');
        }

        $message = $this->successMessage($order);

        if ($request->wantsJson()) {
            return Response::json([
                'ok' => true,
                'message' => $message,
                'order' => $order,
            ], 200, ['Cache-Control' => 'no-store, no-cache, must-revalidate']);
        }

        Flash::success($message);

        return Response::redirect('/staff/queue');
    }

    /**
     * Consistent JSON/HTML error response for both Fetch and form clients.
     */
    private function errorResponse(Request $request, int $status, string $message): Response
    {
        if ($request->wantsJson()) {
            return Response::json([
                'ok' => false,
                'error' => true,
                'status' => $status,
                'message' => $message,
            ], $status, ['Cache-Control' => 'no-store, no-cache, must-revalidate']);
        }

        throw new HttpException($status, $message);
    }

    /**
     * Human-readable confirmation for the status that was applied.
     *
     * @param array<string, mixed> $order
     */
    private function successMessage(array $order): string
    {
        $number = (string) ($order['order_number'] ?? 'The order');

        return match ((string) ($order['status'] ?? '')) {
            Order::STATUS_PREPARING => 'Order ' . $number . ' is now being prepared.',
            Order::STATUS_READY => 'Order ' . $number . ' is ready for pickup.',
            Order::STATUS_COMPLETED => 'Order ' . $number . ' was handed over. Pickup time recorded on the invoice.',
            Order::STATUS_CANCELLED => 'Order ' . $number . ' was cancelled and its stock was returned.',
            default => 'Order ' . $number . ' was updated.',
        };
    }
}
