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
use App\Models\Notification;
use App\Models\Order;
use App\Models\ServiceShift;
use App\Models\User;
use InvalidArgumentException;
use Throwable;

/**
 * Student / teacher cart, checkout and order history.
 *
 * The cart itself lives in localStorage; this controller only provides the
 * live catalogue the browser reconciles against, and revalidates every line
 * again when the checkout form is submitted. Prices, stock and item names are
 * always taken from the database, never from the request.
 */
final class OrderController
{
    private Order $orders;
    private MenuItem $items;
    private Notification $notifications;
    private ServiceShift $shifts;

    public function __construct(?Order $orders = null, ?MenuItem $items = null, ?Notification $notifications = null, ?ServiceShift $shifts = null)
    {
        $this->orders = $orders ?? new Order();
        $this->items = $items ?? new MenuItem();
        $this->notifications = $notifications ?? new Notification();
        $this->shifts = $shifts ?? new ServiceShift();
    }

    /**
     * Render the cart shell and the data the cart script needs.
     *
     * The catalogue map includes temporarily unavailable items so the browser
     * can explain that something sold out rather than silently dropping it.
     */
    public function cart(Request $request): Response
    {
        $today = date('Y-m-d');
        $catalogue = [];

        foreach ($this->items->catalog(null, null, $today) as $item) {
            $catalogue[(string) $item['id']] = [
                'id' => (int) $item['id'],
                'name' => (string) $item['name'],
                'price' => round((float) $item['price'], 2),
                'stock' => max(0, (int) ($item['stock_remaining'] ?? 0)),
                'available' => (bool) $item['is_available'],
                'category' => (string) ($item['category_name'] ?? ''),
            ];
        }

        $settings = new \App\Models\Setting();

        return View::page('student.cart', [
            'catalogue' => $catalogue,
            'paymentMethods' => [
                Order::PAYMENT_CASH => 'Cash at the counter',
                Order::PAYMENT_CASHLESS => 'Cashless (QR)',
            ],
            'qrImage' => $settings->get(\App\Models\Setting::QR_IMAGE),
            'maxItems' => max(1, (int) config('app.canteen.max_items_per_order', 20)),
            'storageKey' => Order::cartStorageKey((int) Auth::id()),
            'today' => $today,
            'shiftActive' => ServiceShift::isActive($this->shifts->forDate($today)),
        ], [
            'title' => 'Your cart',
            'body_class' => 'page-cart',
        ]);
    }

    /**
     * Validate the submitted cart and place the order.
     *
     * Because the cart is client-side, a failed checkout redirects back to
     * /cart with a flash message; the stored cart is left untouched so the
     * customer can correct quantities without starting over.
     */
    public function store(Request $request): Response
    {
        $this->verifyCsrf($request);

        $rawLines = $request->input('items', []);
        $lines = is_array($rawLines) ? $this->normaliseLines($rawLines) : [];
        $paymentMethod = Sanitizer::text($request->input('payment_method', Order::PAYMENT_CASH), 16);
        $notes = Sanitizer::text($request->input('notes', ''), 500);

        try {
            $order = $this->orders->create(
                (int) Auth::id(),
                $lines,
                $paymentMethod,
                $notes !== '' ? $notes : null
            );
        } catch (InvalidArgumentException $exception) {
            Flash::error($exception->getMessage());

            return Response::redirect('/cart');
        } catch (Throwable $exception) {
            Logger::exception($exception, 'Order creation failed');
            Flash::error('We could not place your order right now. Please try again.');

            return Response::redirect('/cart');
        }

        // Let the canteen team know a new ticket just landed. Notification
        // writes are best-effort; a full inbox never undoes a placed order.
        $this->notifications->pushToRoles(
            [User::ROLE_STAFF, User::ROLE_ADMIN],
            'New pre-order ' . $order['order_number'],
            (string) (Auth::name() ?? 'A customer') . ' placed an order for ' . (int) $order['item_count'] . ' item(s).',
            Notification::TYPE_STAFF
        );

        $shiftActive = ServiceShift::isActive($this->shifts->forDate(date('Y-m-d')));
        $message = $shiftActive
            ? 'Order ' . $order['order_number'] . ' is confirmed. We will have it ready for pickup.'
            : 'Order ' . $order['order_number'] . ' is confirmed. The staff are about to start their shifts, and the kitchen will prepare it when service opens.';
        Flash::success($message);

        return Response::redirect('/orders/' . $order['id'] . '?new=1');
    }

    /** The signed-in customer's order history. */
    public function index(Request $request): Response
    {
        $userId = (int) Auth::id();
        $orders = $this->orders->forUser($userId);

        return View::page('student.order_history', [
            'orders' => $orders,
            'summary' => $this->orders->summaryForUser($userId),
            'accountName' => (string) (Auth::name() ?? 'My account'),
            'canClearHistory' => true,
        ], [
            'title' => 'Your orders',
            'body_class' => 'page-orders',
        ])
            ->withHeader('Cache-Control', 'private, no-store, no-cache, must-revalidate')
            ->withHeader('Vary', 'Cookie');
    }

    /** Clear this account's completed and cancelled order history. */
    public function clearHistory(Request $request): Response
    {
        $this->verifyCsrf($request);

        $deleted = $this->orders->clearHistoryForUser((int) Auth::id());

        if ($deleted > 0) {
            Flash::success(
                $deleted . ' completed or cancelled order' . ($deleted === 1 ? ' was' : 's were')
                . ' removed from your history. Active orders were kept.'
            );
        } else {
            Flash::info('There are no completed or cancelled orders to clear. Active orders were kept.');
        }

        return Response::redirect('/orders');
    }

    /**
     * Receipt / status page for one order.
     *
     * @throws HttpException 404 when the order does not belong to this user
     */
    public function show(Request $request): Response
    {
        $orderId = Sanitizer::int($request->route('id'), 1);

        if ($orderId === null) {
            throw HttpException::notFound('That order could not be found.');
        }

        $order = $this->orders->findForUser($orderId, (int) Auth::id());

        if ($order === null) {
            throw HttpException::notFound('That order could not be found.');
        }

        return View::page('student.order_status', [
            'order' => $order,
            'isNew' => Sanitizer::bool($request->query('new', '0')),
            'accountName' => (string) (Auth::name() ?? 'My account'),
        ], [
            // Keep the History tab highlighted while a receipt is open.
            'title' => 'Order ' . $order['order_number'],
            'body_class' => 'page-orders',
            'scripts' => ['order_polling.js'],
        ])
            ->withHeader('Cache-Control', 'private, no-store, no-cache, must-revalidate')
            ->withHeader('Vary', 'Cookie');
    }

    /**
     * Cancel one of the signed-in customer's orders while it is still pending.
     *
     * The model only allows the owner to cancel a pending order and returns
     * its reserved stock in the same transaction. Once the kitchen has started
     * the order, the customer is asked to contact the counter instead.
     */
    public function cancel(Request $request): Response
    {
        $this->verifyCsrf($request);

        $orderId = Sanitizer::int($request->route('id'), 1);

        if ($orderId === null) {
            throw HttpException::notFound('That order could not be found.');
        }

        try {
            $order = $this->orders->cancelForUser($orderId, (int) Auth::id());
        } catch (InvalidArgumentException $exception) {
            Flash::error($exception->getMessage());

            return Response::redirect('/orders/' . $orderId);
        } catch (Throwable $exception) {
            Logger::exception($exception, 'Order cancellation failed');
            Flash::error('We could not cancel your order right now. Please try again.');

            return Response::redirect('/orders/' . $orderId);
        }

        if ($order === null) {
            throw HttpException::notFound('That order could not be found.');
        }

        // The ticket disappears from the kitchen board; tell the team why.
        $this->notifications->pushToRoles(
            [User::ROLE_STAFF, User::ROLE_ADMIN],
            'Order ' . $order['order_number'] . ' cancelled',
            (string) (Auth::name() ?? 'A customer') . ' cancelled this order. Reserved stock was returned.',
            Notification::TYPE_STAFF
        );

        Flash::success('Order ' . $order['order_number'] . ' was cancelled and its stock returned.');

        return Response::redirect('/orders/' . $order['id']);
    }

    /**
     * Lightweight JSON status snapshot for the customer's live receipt.
     *
     * Polled every few seconds by order_polling.js. The order id is scoped to
     * the signed-in customer by the model, so a guessed id cannot leak another
     * student's status.
     */
    public function status(Request $request): Response
    {
        $orderId = Sanitizer::int($request->route('id'), 1);

        if ($orderId === null) {
            throw HttpException::notFound('That order could not be found.');
        }

        $order = $this->orders->statusForUser($orderId, (int) Auth::id());

        if ($order === null) {
            throw HttpException::notFound('That order could not be found.');
        }

        return Response::json([
            'order' => $order,
            'polled_at' => date('c'),
        ], 200, [
            'Cache-Control' => 'private, no-store, no-cache, must-revalidate',
            'Vary' => 'Cookie',
        ]);
    }

    /**
     * Convert the posted items[ID]=qty map into clean integers.
     *
     * @param array<int|string, mixed> $lines
     * @return array<int, int>
     */
    private function normaliseLines(array $lines): array
    {
        $normalised = [];

        foreach ($lines as $itemId => $quantity) {
            $itemId = Sanitizer::int($itemId);
            $quantity = Sanitizer::int($quantity);

            if ($itemId === null || $itemId < 1) {
                continue;
            }

            if ($quantity === null || $quantity < 1 || $quantity > 99) {
                continue;
            }

            $normalised[$itemId] = ($normalised[$itemId] ?? 0) + $quantity;
        }

        return $normalised;
    }

    /** Enforce the per-session CSRF token for checkout. */
    private function verifyCsrf(Request $request): void
    {
        if (!Sanitizer::verifyRequest($request)) {
            throw new HttpException(419, 'Your session expired. Please refresh and try again.');
        }
    }
}
