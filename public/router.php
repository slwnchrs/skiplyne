<?php

declare(strict_types=1);

/**
 * Router script for PHP's built-in development server.
 *
 * Usage: php -S localhost:8000 -t public public/router.php
 *
 * Existing non-PHP assets are served by the built-in server; everything else
 * (including any .php path) is handed to the front controller, mirroring the
 * Apache rewrite rules in production.
 */
$uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
$path = rawurldecode((string) (parse_url($uri, PHP_URL_PATH) ?: '/'));
$candidate = realpath(__DIR__ . $path);

if (
    $candidate !== false
    && str_starts_with($candidate, __DIR__ . DIRECTORY_SEPARATOR)
    && is_file($candidate)
    && strtolower(pathinfo($candidate, PATHINFO_EXTENSION)) !== 'php'
) {
    return false;
}

require __DIR__ . '/index.php';
