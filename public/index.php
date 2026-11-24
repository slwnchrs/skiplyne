<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| PHP built-in development server: serve static assets directly
|--------------------------------------------------------------------------
|
| Without this guard, `php -S localhost:8000 -t public` sends every request
| (including CSS, JS and uploaded images) through the front controller, which
| leaves pages unstyled. Returning false lets the built-in server handle an
| existing file itself.
|
*/
if (PHP_SAPI === 'cli-server') {
    $file = __DIR__ . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

    if (is_file($file)) {
        return false;
    }
}

/*
|--------------------------------------------------------------------------
| SkipLyne Front Controller
|--------------------------------------------------------------------------
|
| Every HTTP request enters here (see public/.htaccess). This file boots the
| framework-agnostic core: autoloading, environment, configuration, sessions,
| error handling, route registration and dispatch.
|
*/

use App\Controllers\Admin\CategoryController;
use App\Controllers\Admin\DashboardController;
use App\Controllers\Admin\ItemController as AdminItemController;
use App\Controllers\AuthController;
use App\Controllers\MenuController;
use App\Controllers\NotificationController;
use App\Controllers\OrderController;
use App\Controllers\StaffController;
use App\Helpers\Database;
use App\Helpers\Env;
use App\Helpers\HttpException;
use App\Helpers\Logger;
use App\Helpers\Request;
use App\Helpers\Response;
use App\Helpers\Router;
use App\Helpers\View;
use App\Middleware\AuthMiddleware;
use App\Middleware\RoleMiddleware;
use App\Models\User;

define('BASE_PATH', dirname(__DIR__));

/*
|--------------------------------------------------------------------------
| 1. Autoloading
|--------------------------------------------------------------------------
|
| Composer is the source of truth (PSR-4 App\ -> src/). A fallback loader is
| registered so the project also runs before `composer install` has been run.
|
*/
$composerAutoload = BASE_PATH . '/vendor/autoload.php';

if (is_file($composerAutoload)) {
    require $composerAutoload;
} else {
    spl_autoload_register(static function (string $class): void {
        $prefix = 'App\\';

        if (!str_starts_with($class, $prefix)) {
            return;
        }

        $relative = substr($class, strlen($prefix));
        $file = BASE_PATH . '/src/' . str_replace('\\', '/', $relative) . '.php';

        if (is_file($file)) {
            require $file;
        }
    });

    require BASE_PATH . '/src/Helpers/helpers.php';
}

/*
|--------------------------------------------------------------------------
| 2. Environment & configuration
|--------------------------------------------------------------------------
*/
Env::load(BASE_PATH . '/.env');

$app = require BASE_PATH . '/config/app.php';

$timezone = (string) ($app['timezone'] ?? 'UTC');
date_default_timezone_set($timezone);
mb_internal_encoding('UTF-8');

$debug = (bool) ($app['debug'] ?? false);

error_reporting(E_ALL);
ini_set('display_errors', $debug ? '1' : '0');
ini_set('log_errors', '0');
ini_set('default_charset', 'UTF-8');

Logger::setMinimumLevel((string) ($app['log_level'] ?? 'warning'));

/*
|--------------------------------------------------------------------------
| 3. Error handling
|--------------------------------------------------------------------------
|
| Warnings become exceptions so silent failures surface in development. Error
| pages never expose stack traces unless APP_DEBUG=true.
|
*/
set_error_handler(static function (int $severity, string $message, string $file = '', int $line = 0): bool {
    // Deprecations are noisy but harmless; log-only behaviour is intentional.
    if (in_array($severity, [E_DEPRECATED, E_USER_DEPRECATED], true)) {
        return true;
    }

    // Respect the @ suppression operator.
    if ((error_reporting() & $severity) === 0) {
        return false;
    }

    throw new ErrorException($message, 0, $severity, $file, $line);
});

/*
|--------------------------------------------------------------------------
| 4. Session
|--------------------------------------------------------------------------
*/
if (session_status() !== PHP_SESSION_ACTIVE) {
    $session = $app['session'] ?? [];

    /*
     * Keep session files inside the project (storage/ is not web-accessible).
     * This also avoids permission problems with the system temp directory on
     * shared hosts; fall back to PHP's default when storage is not writable.
     */
    $sessionSavePath = storage_path('sessions');

    if (!is_dir($sessionSavePath)) {
        @mkdir($sessionSavePath, 0775, true);
    }

    if (is_dir($sessionSavePath) && is_writable($sessionSavePath)) {
        ini_set('session.save_path', $sessionSavePath);
    }

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    session_name((string) ($session['name'] ?? 'skipline_session'));
    session_set_cookie_params([
        'lifetime' => max(0, (int) ($session['lifetime'] ?? 120)) * 60,
        'path' => '/',
        'domain' => '',
        'secure' => (bool) ($session['secure'] ?? false) || is_https(),
        'httponly' => true,
        'samesite' => (string) ($session['same_site'] ?? 'Lax'),
    ]);

    try {
        session_start();
    } catch (Throwable $exception) {
        // A broken session store should be visible in logs but must not take
        // the whole site down; auth will simply be unavailable for this request.
        Logger::error('Session could not be started: {error}', ['error' => $exception->getMessage()]);
    }
}

/*
|--------------------------------------------------------------------------
| 5. Baseline security headers
|--------------------------------------------------------------------------
*/
if (!headers_sent()) {
    header_remove('X-Powered-By');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

$request = Request::capture();

/*
|--------------------------------------------------------------------------
| 6. Routes
|--------------------------------------------------------------------------
|
| Phase 1 registered the landing page and a JSON health probe. Phase 2 adds
| authentication. Feature routes are added in the phases that implement their
| controllers.
|
*/
$router = new Router();

/**
 * Landing page with a lightweight self-check so a fresh checkout can verify
 * PHP, configuration, autoloading and database connectivity in one glance.
 */
$router->get('/', static function (Request $request) use ($router): Response {
    $databaseConnected = false;
    $databaseError = null;

    try {
        Database::connection()->query('SELECT 1');
        $databaseConnected = true;
    } catch (Throwable $exception) {
        $databaseError = $exception->getMessage();
        Logger::debug('Database self-check failed: {error}', ['error' => $databaseError]);
    }

    return View::page('welcome', [
        'phpVersion' => PHP_VERSION,
        'environment' => (string) config('app.env', 'production'),
        'debug' => (bool) config('app.debug', false),
        'autoloader' => is_file(BASE_PATH . '/vendor/autoload.php')
            ? 'Composer (vendor/autoload.php)'
            : 'PSR-4 fallback (src/)',
        'timezone' => date_default_timezone_get(),
        'databaseConnected' => $databaseConnected,
        'databaseError' => $databaseError,
        'routes' => $router->routes(),
    ], [
        'title' => 'Home',
        'body_class' => 'page-welcome',
    ]);
});

/**
 * Machine-readable health probe for uptime monitoring / CI smoke tests.
 *
 * Returns 200 when the database responds, 503 otherwise.
 */
$router->get('/health', static function (Request $request): Response {
    $databaseUp = Database::isConnected();

    return Response::json([
        'status' => $databaseUp ? 'ok' : 'degraded',
        'application' => (string) config('app.name', 'SkipLyne'),
        'environment' => (string) config('app.env', 'production'),
        'php' => PHP_VERSION,
        'database' => $databaseUp ? 'up' : 'down',
        'timestamp' => gmdate('c'),
    ], $databaseUp ? 200 : 503);
});

/*
|--------------------------------------------------------------------------
| Authentication (Phase 2)
|--------------------------------------------------------------------------
|
| Login and registration are intentionally public; logout is POST-only and
| requires an authenticated session plus a valid CSRF token.
|
*/
$router->get('/login', [AuthController::class, 'showLogin']);
$router->post('/login', [AuthController::class, 'login']);
$router->get('/register', [AuthController::class, 'showRegister']);
$router->post('/register', [AuthController::class, 'register']);
$router->get('/account', [AuthController::class, 'account'], [
    AuthMiddleware::class,
    RoleMiddleware::allow(...User::ROLES),
]);
$router->post('/logout', [AuthController::class, 'logout'], [AuthMiddleware::class]);

/*
 | Notification inbox — every signed-in role has one. Opening the page (or
 | dismissing an item from the bell) clears it, so the badge returns to zero.
 */
$router->get('/notifications', [NotificationController::class, 'index'], [AuthMiddleware::class]);
$router->post('/notifications/read', [NotificationController::class, 'markAllRead'], [AuthMiddleware::class]);
$router->post('/notifications/{id}/read', [NotificationController::class, 'markRead'], [AuthMiddleware::class]);

/*
|--------------------------------------------------------------------------
| Menu & daily inventory (Phase 3)
|--------------------------------------------------------------------------
|
| Students and teachers can browse the live catalogue. Admins manage menu
| items, image uploads, categories and per-day stock. Every route below is
| protected by both authentication and a role check.
|
*/
$router->get('/menu', [MenuController::class, 'index'], [
    AuthMiddleware::class,
    RoleMiddleware::allow(User::ROLE_STUDENT, User::ROLE_TEACHER),
]);

/*
|--------------------------------------------------------------------------
| Cart & orders (Phase 4)
|--------------------------------------------------------------------------
|
| The cart is stored in the browser, but every checkout is revalidated and
| priced on the server. Staff and admins are not customers, so these routes
| are limited to students and teachers.
|
*/
$orderHistoryMiddleware = [
    AuthMiddleware::class,
    RoleMiddleware::allow(User::ROLE_STUDENT, User::ROLE_TEACHER, User::ROLE_ADMIN),
];

$orderMiddleware = [
    AuthMiddleware::class,
    RoleMiddleware::allow(User::ROLE_STUDENT, User::ROLE_TEACHER),
];

$router->get('/cart', [OrderController::class, 'cart'], $orderMiddleware);
$router->post('/orders', [OrderController::class, 'store'], $orderMiddleware);
$router->get('/orders', [OrderController::class, 'index'], $orderHistoryMiddleware);
$router->post('/orders/history/clear', [OrderController::class, 'clearHistory'], $orderHistoryMiddleware);
$router->get('/orders/{id}', [OrderController::class, 'show'], $orderMiddleware);
$router->get('/orders/{id}/status', [OrderController::class, 'status'], $orderMiddleware);
$router->post('/orders/{id}/cancel', [OrderController::class, 'cancel'], $orderMiddleware);

$adminMiddleware = [
    AuthMiddleware::class,
    RoleMiddleware::allow(User::ROLE_ADMIN),
];

$router->get('/admin', [DashboardController::class, 'index'], $adminMiddleware);
$router->post('/admin/shift', [DashboardController::class, 'saveShift'], $adminMiddleware);
$router->post('/admin/qr', [DashboardController::class, 'uploadQr'], $adminMiddleware);
$router->post('/admin/qr/remove', [DashboardController::class, 'removeQr'], $adminMiddleware);

$router->get('/admin/menu', [AdminItemController::class, 'index'], $adminMiddleware);
$router->get('/admin/menu/create', [AdminItemController::class, 'create'], $adminMiddleware);
$router->post('/admin/menu', [AdminItemController::class, 'store'], $adminMiddleware);
$router->get('/admin/menu/{id}/edit', [AdminItemController::class, 'edit'], $adminMiddleware);
$router->post('/admin/menu/stock', [AdminItemController::class, 'updateStock'], $adminMiddleware);
$router->post('/admin/menu/{id}', [AdminItemController::class, 'update'], $adminMiddleware);
$router->post('/admin/menu/{id}/toggle', [AdminItemController::class, 'toggle'], $adminMiddleware);
$router->post('/admin/menu/{id}/delete', [AdminItemController::class, 'destroy'], $adminMiddleware);

$router->post('/admin/categories', [CategoryController::class, 'store'], $adminMiddleware);
$router->post('/admin/categories/{id}', [CategoryController::class, 'update'], $adminMiddleware);
$router->post('/admin/categories/{id}/toggle', [CategoryController::class, 'toggle'], $adminMiddleware);
$router->post('/admin/categories/{id}/delete', [CategoryController::class, 'destroy'], $adminMiddleware);

/*
|--------------------------------------------------------------------------
| Kitchen queue (Phase 5)
|--------------------------------------------------------------------------
|
| Staff and admins share the live service board. Status changes are POSTed to
| a JSON endpoint; the GET data feed returns the rendered cards for polling.
|
*/
$staffMiddleware = [
    AuthMiddleware::class,
    RoleMiddleware::allow(User::ROLE_STAFF, User::ROLE_ADMIN),
];

$router->get('/staff', static fn (Request $request): Response => Response::redirect('/staff/queue'), $staffMiddleware);
$router->get('/staff/queue', [StaffController::class, 'index'], $staffMiddleware);
$router->post('/staff/shift/start', [StaffController::class, 'startShift'], $staffMiddleware);
$router->post('/staff/shift/end', [StaffController::class, 'endShift'], $staffMiddleware);
$router->get('/staff/queue/data', [StaffController::class, 'data'], $staffMiddleware);
$router->get('/staff/orders/{id}/invoice', [StaffController::class, 'invoice'], $staffMiddleware);
$router->post('/staff/orders/{id}/status', [StaffController::class, 'updateStatus'], $staffMiddleware);

/*
|--------------------------------------------------------------------------
| 7. Dispatch
|--------------------------------------------------------------------------
*/
/**
 * Convert any uncaught throwable into an error response, logging the details
 * server-side before anything is shown to the client.
 */
$renderException = static function (Throwable $exception) use ($request, $debug): Response {
    $isHttp = $exception instanceof HttpException;
    $status = $isHttp ? $exception->statusCode() : 500;
    $headers = $isHttp ? $exception->headers() : [];

    if (!$isHttp || $status >= 500) {
        Logger::exception($exception, $status >= 500 ? 'Server error' : 'HTTP error');
    }

    $message = $isHttp
        ? $exception->getMessage()
        : ($debug ? $exception->getMessage() : 'An unexpected error occurred. Please try again shortly.');

    $detail = null;
    if ($debug && !$isHttp) {
        $detail = $exception::class . ': ' . $exception->getMessage()
            . "\n" . $exception->getFile() . ':' . $exception->getLine()
            . "\n\n" . $exception->getTraceAsString();
    }

    if ($request->wantsJson()) {
        $response = Response::json([
            'error' => true,
            'status' => $status,
            'message' => $message,
        ], $status, $headers);
    } else {
        $response = View::error($status, $message, $detail);

        foreach ($headers as $name => $value) {
            $response->withHeader($name, $value);
        }
    }

    return $response;
};

try {
    $router->dispatch($request)->send();
} catch (Throwable $exception) {
    $renderException($exception)->send();
}
