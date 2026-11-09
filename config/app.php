<?php

declare(strict_types=1);

/**
 * Application configuration.
 *
 * Values are resolved from the environment (.env) once, at boot time, by the
 * front controller. Anything that is likely to differ between machines belongs
 * here rather than being hard-coded inside controllers or models.
 */
return [
    'name' => (string) env('APP_NAME', 'SkipLyne'),
    'env' => (string) env('APP_ENV', 'production'),
    'debug' => (bool) env('APP_DEBUG', false),
    'url' => rtrim((string) env('APP_URL', 'http://localhost:8000'), '/'),
    'timezone' => (string) env('APP_TIMEZONE', 'UTC'),
    'log_level' => (string) env('LOG_LEVEL', 'warning'),

    /*
     * Session cookie hardening. The front controller applies these values
     * before session_start() is called.
     */
    'session' => [
        'name' => (string) env('SESSION_NAME', 'skipline_session'),
        'lifetime' => (int) env('SESSION_LIFETIME', 120), // minutes
        'secure' => (bool) env('SESSION_SECURE_COOKIE', false),
        'same_site' => 'Lax',
    ],

    /*
     * Business rules used by the ordering workflow (Phases 3-5).
     */
    'canteen' => [
        'currency' => (string) env('CANTEEN_CURRENCY', 'NGN'),
        'currency_symbol' => (string) env('CANTEEN_CURRENCY_SYMBOL', '₦'),
        'pickup_slot_minutes' => max(5, (int) env('CANTEEN_PICKUP_SLOT_MINUTES', 15)),
        'max_items_per_order' => max(1, (int) env('CANTEEN_MAX_ORDER_ITEMS', 20)),
    ],

    /*
     * Menu image uploads. The MIME whitelist and size cap are enforced again
     * inside the admin upload handler; these are the shared defaults.
     */
    'uploads' => [
        'max_size' => max(0, (int) env('UPLOAD_MAX_SIZE', 2 * 1024 * 1024)),
        'menu_items_path' => 'assets/uploads/menu_items',
        'allowed_mimes' => [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
        ],
    ],
];
