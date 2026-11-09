<?php

declare(strict_types=1);

namespace App\Helpers;

/**
 * Centralised input normalisation and CSRF protection.
 *
 * Controllers never trust raw request input. Values are normalised here first,
 * then validated for business rules inside the controller. Output escaping is
 * handled separately by the global e() helper at render time.
 */
final class Sanitizer
{
    /** Session key holding the per-session CSRF token. */
    private const CSRF_KEY = '_csrf_token';

    /**
     * Normalise free-text input: trim, strip control characters and enforce a
     * maximum length. HTML is deliberately preserved here because escaping is
     * an output concern (see e()); storing the raw text keeps data lossless.
     */
    public static function text(mixed $value, int $maxLength = 255): string
    {
        if (!is_scalar($value)) {
            return '';
        }

        $text = trim((string) $value);
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text) ?? '';

        if ($maxLength > 0) {
            $text = mb_substr($text, 0, $maxLength);
        }

        return $text;
    }

    /** Normalise an email address to a lowercase, trimmed, length-safe value. */
    public static function email(mixed $value): string
    {
        return mb_strtolower(self::text($value, 190));
    }

    /**
     * Normalise a password without trimming it (spaces are valid characters)
     * and cap it at 72 bytes, the maximum bcrypt will consume.
     */
    public static function password(mixed $value): string
    {
        if (!is_scalar($value)) {
            return '';
        }

        return mb_substr((string) $value, 0, 72);
    }

    /** Normalise an integer, returning null when the value is not numeric. */
    public static function int(mixed $value, int $min = PHP_INT_MIN, int $max = PHP_INT_MAX): ?int
    {
        if (!is_scalar($value) || trim((string) $value) === '') {
            return null;
        }

        $filtered = filter_var(trim((string) $value), FILTER_VALIDATE_INT);

        if ($filtered === false) {
            return null;
        }

        return max($min, min($max, (int) $filtered));
    }

    /** Interpret common HTML/checkbox boolean representations. */
    public static function bool(mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? false;
    }

    /** Normalise a role identifier to lowercase snake_case. */
    public static function role(mixed $value): string
    {
        $role = mb_strtolower(self::text($value, 20));

        return preg_match('/^[a-z]+$/', $role) === 1 ? $role : '';
    }

    /**
     * Produce a safe, collision-resistant filename from a user-supplied name.
     * A random suffix is added by the upload handler, not here.
     */
    public static function filename(mixed $value, int $maxLength = 100): string
    {
        $name = basename(self::text($value, 255));
        $name = preg_replace('/[^A-Za-z0-9._-]+/', '-', $name) ?? '';
        $name = trim($name, '-._');

        return $name === '' ? 'file' : mb_substr($name, 0, $maxLength);
    }

    /** Escape a value for HTML output; small alias for the global e() helper. */
    public static function escape(mixed $value): string
    {
        return e($value);
    }

    /**
     * Return this session's CSRF token, generating it on first use.
     */
    public static function csrfToken(): string
    {
        if (!isset($_SESSION[self::CSRF_KEY]) || !is_string($_SESSION[self::CSRF_KEY])) {
            $_SESSION[self::CSRF_KEY] = bin2hex(random_bytes(32));
        }

        return $_SESSION[self::CSRF_KEY];
    }

    /** Render a hidden CSRF input for a classic HTML form. */
    public static function csrfField(): string
    {
        return '<input type="hidden" name="_token" value="' . e(self::csrfToken()) . '">';
    }

    /** Replace the current token, e.g. after a successful login. */
    public static function rotateCsrf(): string
    {
        unset($_SESSION[self::CSRF_KEY]);

        return self::csrfToken();
    }

    /**
     * Constant-time comparison of a submitted token with the session token.
     */
    public static function verifyCsrf(?string $token): bool
    {
        $expected = $_SESSION[self::CSRF_KEY] ?? null;

        if (!is_string($expected) || $expected === '' || $token === null || $token === '') {
            return false;
        }

        return hash_equals($expected, $token);
    }

    /**
     * Verify the token supplied either as a form field or as the
     * X-CSRF-Token header (used by Fetch API requests).
     */
    public static function verifyRequest(Request $request): bool
    {
        $token = $request->input('_token');

        if (!is_string($token) || $token === '') {
            $token = $request->header('x-csrf-token');
        }

        return self::verifyCsrf(is_string($token) ? $token : null);
    }
}
