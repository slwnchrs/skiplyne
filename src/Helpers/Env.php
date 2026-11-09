<?php

declare(strict_types=1);

namespace App\Helpers;

/**
 * Minimal, dependency-free .env parser.
 *
 * Supports comments, `export` prefixes, quoted values and the common boolean /
 * null keywords. Values are exposed through env() and also exported to
 * $_ENV / getenv() so third-party libraries see the same configuration.
 */
final class Env
{
    /** @var array<string, string> */
    private static array $vars = [];

    /**
     * Load key/value pairs from a dotenv file. Missing files are ignored so the
     * application can boot from real environment variables in production.
     */
    public static function load(string $path): void
    {
        if (!is_file($path) || !is_readable($path)) {
            return;
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES) ?: [];

        foreach ($lines as $line) {
            $line = trim($line);

            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            if (str_starts_with($line, 'export ')) {
                $line = ltrim(substr($line, 7));
            }

            $pair = self::split($line);
            if ($pair === null) {
                continue;
            }

            [$key, $value] = $pair;
            self::$vars[$key] = $value;
            $_ENV[$key] = $value;

            // Do not clobber values injected by the hosting environment.
            if (getenv($key) === false) {
                putenv($key . '=' . $value);
            }
        }
    }

    /**
     * Read a configuration value with .env values taking precedence over the
     * process environment, and cast the common scalar keywords.
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        $raw = self::$vars[$key] ?? $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);

        if ($raw === false || $raw === null) {
            return $default;
        }

        return self::cast((string) $raw);
    }

    /** Determine whether the given key was provided at all. */
    public static function has(string $key): bool
    {
        return array_key_exists($key, self::$vars)
            || array_key_exists($key, $_ENV)
            || getenv($key) !== false;
    }

    /** @return array<string, string> All values parsed from the last loaded file. */
    public static function all(): array
    {
        return self::$vars;
    }

    /**
     * Split a single `KEY=value` line into its key/value pair.
     *
     * @return array{0: string, 1: string}|null
     */
    private static function split(string $line): ?array
    {
        $position = strpos($line, '=');
        if ($position === false) {
            return null;
        }

        $key = trim(substr($line, 0, $position));
        $value = trim(substr($line, $position + 1));

        if (preg_match('/^[A-Za-z_][A-Za-z0-9_.]*$/', $key) !== 1) {
            return null;
        }

        $quote = $value[0] ?? '';
        if ($quote === '"' || $quote === "'") {
            if (strlen($value) >= 2 && str_ends_with($value, $quote)) {
                $value = substr($value, 1, -1);

                if ($quote === '"') {
                    $value = str_replace(
                        ['\n', '\r', '\t', '\"'],
                        ["\n", "\r", "\t", '"'],
                        $value
                    );
                }
            }

            return [$key, $value];
        }

        // Only unquoted values have inline comments stripped, so passwords
        // containing '#' survive intact when quoted.
        $value = preg_replace('/\s+#.*$/', '', $value) ?? $value;

        return [$key, trim($value)];
    }

    /** Cast dotenv's magic keywords to their PHP equivalents. */
    private static function cast(string $value): mixed
    {
        return match (strtolower($value)) {
            'true', '(true)' => true,
            'false', '(false)' => false,
            'null', '(null)' => null,
            'empty', '(empty)' => '',
            default => $value,
        };
    }
}
