<?php

declare(strict_types=1);

/**
 * Database connection settings.
 *
 * Consumed by App\Helpers\Database, which owns the lazily-created PDO
 * singleton. Keeping credentials in a plain config array means the singleton
 * remains PSR-4 autoloadable and testable (the connection can be reset).
 */
return [
    'driver' => (string) env('DB_CONNECTION', 'mysql'),
    'host' => (string) env('DB_HOST', '127.0.0.1'),
    'port' => (int) env('DB_PORT', 3306),
    'database' => (string) env('DB_DATABASE', 'canteen_db'),
    'username' => env('DB_USERNAME', 'root'),
    'password' => env('DB_PASSWORD', ''),
    'charset' => (string) env('DB_CHARSET', 'utf8mb4'),
    'collation' => 'utf8mb4_unicode_ci',

    /*
     * Optional SQLite file, useful for isolated integration tests. The MySQL
     * DSN is used unless DB_CONNECTION=sqlite.
     */
    'sqlite_path' => (string) env('DB_SQLITE_PATH', storage_path('database.sqlite')),

    /*
     * Connection options merged into the PDO constructor options.
     */
    'options' => [
        PDO::ATTR_TIMEOUT => 5,
    ],
];
