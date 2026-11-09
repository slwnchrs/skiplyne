<?php

declare(strict_types=1);

namespace App\Helpers;

/**
 * One-request flash messages stored in the session.
 *
 * Controllers call Flash::success()/Flash::error() before redirecting; the
 * shared layout drains and renders the queue on the next request.
 */
final class Flash
{
    private const KEY = '_flash_messages';
    private const OLD_INPUT_KEY = '_old_input';

    /**
     * Queue a message. Allowed types map to CSS classes in the layout.
     */
    public static function add(string $type, string $message): void
    {
        $type = in_array($type, ['success', 'error', 'warning', 'info'], true) ? $type : 'info';

        $_SESSION[self::KEY][] = [
            'type' => $type,
            'message' => $message,
        ];
    }

    public static function success(string $message): void
    {
        self::add('success', $message);
    }

    public static function error(string $message): void
    {
        self::add('error', $message);
    }

    public static function warning(string $message): void
    {
        self::add('warning', $message);
    }

    public static function info(string $message): void
    {
        self::add('info', $message);
    }

    /** Whether at least one unread message is queued. */
    public static function has(): bool
    {
        return !empty($_SESSION[self::KEY]);
    }

    /**
     * Return and clear all queued messages.
     *
     * @return list<array{type: string, message: string}>
     */
    public static function drain(): array
    {
        $messages = $_SESSION[self::KEY] ?? [];
        unset($_SESSION[self::KEY]);

        return is_array($messages) ? array_values($messages) : [];
    }

    /**
     * Remember submitted form values across a redirect (never store passwords).
     *
     * @param array<string, mixed> $input
     */
    public static function setOld(array $input): void
    {
        unset($input['password'], $input['password_confirmation'], $input['_token']);
        $_SESSION[self::OLD_INPUT_KEY] = $input;
    }

    /** Read a remembered value without clearing the store. */
    public static function old(string $key, mixed $default = null): mixed
    {
        $value = $_SESSION[self::OLD_INPUT_KEY][$key] ?? null;

        return $value ?? $default;
    }

    /** Discard remembered form values once they have been rendered. */
    public static function clearOld(): void
    {
        unset($_SESSION[self::OLD_INPUT_KEY]);
    }
}
