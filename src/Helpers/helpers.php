<?php

declare(strict_types=1);

use App\Helpers\Env;
use App\Helpers\HttpException;

/*
 * Global helpers.
 *
 * Loaded by Composer's "files" autoload (or by the fallback loader in
 * public/index.php) so they are available to controllers, models and views.
 */

if (!defined('BASE_PATH')) {
    define('BASE_PATH', dirname(__DIR__, 2));
}

/** Absolute path into the project root. */
function base_path(string $path = ''): string
{
    return BASE_PATH . ($path !== '' ? DIRECTORY_SEPARATOR . ltrim($path, '/\\') : '');
}

/** Absolute path into the writable storage directory. */
function storage_path(string $path = ''): string
{
    return base_path('storage' . ($path !== '' ? '/' . ltrim($path, '/\\') : ''));
}

/** Absolute path into the public web root. */
function public_path(string $path = ''): string
{
    return base_path('public' . ($path !== '' ? '/' . ltrim($path, '/\\') : ''));
}

/** Read an environment variable with an optional default. */
function env(string $key, mixed $default = null): mixed
{
    return Env::get($key, $default);
}

/**
 * Read a configuration value using dot notation, e.g. config('app.session.name').
 * Files are required once and cached for the request lifecycle.
 */
function config(string $key, mixed $default = null): mixed
{
    static $files = [];

    $segments = explode('.', $key);
    $file = array_shift($segments);

    if (!array_key_exists($file, $files)) {
        $path = base_path('config/' . $file . '.php');
        $files[$file] = is_file($path) ? require $path : [];
    }

    $value = $files[$file];

    foreach ($segments as $segment) {
        if (!is_array($value) || !array_key_exists($segment, $value)) {
            return $default;
        }

        $value = $value[$segment];
    }

    return $value;
}

/**
 * Escape untrusted output for safe rendering inside HTML.
 *
 * Every dynamic value echoed in a view should pass through this helper.
 */
function e(mixed $value): string
{
    return htmlspecialchars(
        $value === null ? '' : (string) $value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

/**
 * Build a root-relative URL for the current application.
 *
 * Root-relative URLs keep the application portable across ports and hosts
 * (for example localhost:8000 vs localhost:8080) and ensure static assets are
 * requested from the same origin that served the page.
 */
function url(string $path = ''): string
{
    if (preg_match('#^https?://#i', $path) === 1) {
        return $path;
    }

    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
    $base = rtrim(str_replace('\\', '/', dirname($script)), '/');

    if ($base === '.' || $base === '/') {
        $base = '';
    }

    $path = ltrim($path, '/');

    return $base . '/' . $path;
}

/** Build a URL to a file inside public/assets. */
function asset(string $path = ''): string
{
    return url('assets/' . ltrim($path, '/'));
}

/**
 * Format a monetary amount with the configured canteen symbol.
 *
 * Prices are stored as DECIMAL and hydrated to floats, so a single formatter
 * keeps the menu, cart and admin tables consistent.
 */
function money(float|int|string|null $amount): string
{
    $symbol = (string) config('app.canteen.currency_symbol', '₱');

    return $symbol . number_format((float) ($amount ?? 0), 2);
}

/**
 * Resolve a stored media path to a public URL.
 *
 * Database values are relative to the public web root (for example
 * assets/uploads/menu_items/menu-abc123.webp). Remote URLs are passed through
 * unchanged so imported items keep working.
 */
function media_url(?string $path): ?string
{
    if ($path === null || trim($path) === '') {
        return null;
    }

    if (preg_match('#^https?://#i', $path) === 1) {
        return $path;
    }

    return url(ltrim($path, '/'));
}

/** Send a redirect response and terminate the request. */
function redirect(string $path, int $status = 302): never
{
    if (!headers_sent()) {
        header('Location: ' . url($path), true, $status);
    }

    exit;
}

/**
 * Abort the request with an HTTP error. The front controller converts the
 * exception into a styled error page (or JSON for API clients).
 *
 * @param array<string, string> $headers
 */
function abort(int $status, string $message = '', array $headers = []): never
{
    throw new HttpException($status, $message, $headers);
}

/** Whether the current request was made over HTTPS (or via a trusted proxy). */
function is_https(): bool
{
    $https = strtolower((string) ($_SERVER['HTTPS'] ?? ''));

    if ($https !== '' && $https !== 'off') {
        return true;
    }

    return (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
}
