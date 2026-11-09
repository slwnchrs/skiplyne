<?php

declare(strict_types=1);

namespace App\Helpers;

use Throwable;

/**
 * Lightweight file logger writing to storage/logs/app.log.
 *
 * Request-scoped errors are always captured here so that production failures
 * are diagnosable even when display_errors is disabled.
 */
final class Logger
{
    /** @var array<string, int> Severity weights, lowest first. */
    private const LEVELS = [
        'debug' => 100,
        'info' => 200,
        'notice' => 250,
        'warning' => 300,
        'error' => 400,
        'critical' => 500,
    ];

    private static string $minimumLevel = 'warning';
    private static ?string $path = null;

    /** Configure the minimum severity that should be written to disk. */
    public static function setMinimumLevel(string $level): void
    {
        $level = strtolower($level);

        if (array_key_exists($level, self::LEVELS)) {
            self::$minimumLevel = $level;
        }
    }

    /** @param array<string, mixed> $context */
    public static function debug(string $message, array $context = []): void
    {
        self::log('debug', $message, $context);
    }

    /** @param array<string, mixed> $context */
    public static function info(string $message, array $context = []): void
    {
        self::log('info', $message, $context);
    }

    /** @param array<string, mixed> $context */
    public static function warning(string $message, array $context = []): void
    {
        self::log('warning', $message, $context);
    }

    /** @param array<string, mixed> $context */
    public static function error(string $message, array $context = []): void
    {
        self::log('error', $message, $context);
    }

    /** @param array<string, mixed> $context */
    public static function critical(string $message, array $context = []): void
    {
        self::log('critical', $message, $context);
    }

    /**
     * Record an unhandled exception with enough context to reproduce it.
     */
    public static function exception(Throwable $exception, string $message = 'Unhandled exception'): void
    {
        self::log('error', $message, [
            'type' => $exception::class,
            'message' => $exception->getMessage(),
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
            'trace' => explode("\n", $exception->getTraceAsString()),
        ]);
    }

    /**
     * Write a single structured log line.
     *
     * @param array<string, mixed> $context
     */
    public static function log(string $level, string $message, array $context = []): void
    {
        $level = strtolower($level);
        $weight = self::LEVELS[$level] ?? 300;

        if ($weight < (self::LEVELS[self::$minimumLevel] ?? 300)) {
            return;
        }

        $line = sprintf(
            '[%s] %s: %s',
            date('Y-m-d H:i:s'),
            strtoupper($level),
            self::interpolate($message, $context)
        );

        if ($context !== []) {
            $encoded = json_encode($context, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if ($encoded !== false) {
                $line .= ' ' . $encoded;
            }
        }

        self::write($line . PHP_EOL);
    }

    /**
     * Append a line to the log file, creating the log directory if needed.
     * Logging must never break the request, hence the suppression.
     */
    private static function write(string $line): void
    {
        $path = self::$path ??= storage_path('logs/app.log');
        $directory = dirname($path);

        if (!is_dir($directory)) {
            @mkdir($directory, 0775, true);
        }

        @file_put_contents($path, $line, FILE_APPEND | LOCK_EX);
    }

    /**
     * Substitute {placeholder} tokens in the message with context values, then
     * strip those keys from the structured payload to avoid duplication.
     *
     * @param array<string, mixed> $context
     */
    private static function interpolate(string $message, array &$context): string
    {
        foreach ($context as $key => $value) {
            if (!is_scalar($value)) {
                continue;
            }

            $placeholder = '{' . $key . '}';
            if (str_contains($message, $placeholder)) {
                $message = str_replace($placeholder, (string) $value, $message);
                unset($context[$key]);
            }
        }

        return $message;
    }
}
