<?php

declare(strict_types=1);

namespace App\Helpers;

use RuntimeException;
use Throwable;

/**
 * Thin view renderer.
 *
 * Views are plain PHP files under /views. View::page() wraps a view in the
 * shared header/footer layout and returns a ready-to-send Response, while
 * View::render() returns just the fragment (used for partials).
 */
final class View
{
    /** Render a view fragment with extracted data and return the HTML string. */
    public static function render(string $view, array $data = []): string
    {
        $file = self::resolve($view);

        extract($data, EXTR_SKIP);

        ob_start();

        try {
            require $file;

            return (string) ob_get_clean();
        } catch (Throwable $exception) {
            ob_end_clean();

            throw $exception;
        }
    }

    /**
     * Render a full page: layouts/header + view + layouts/footer.
     *
     * @param array<string, mixed> $data
     * @param array{
     *     title?: string,
     *     body_class?: string,
     *     styles?: list<string>,
     *     scripts?: list<string>,
     *     status?: int
     * } $options
     */
    public static function page(string $view, array $data = [], array $options = []): Response
    {
        $title = (string) ($options['title'] ?? config('app.name', 'SkipLyne'));
        $pageClass = (string) ($options['body_class'] ?? '');
        $pageStyles = $options['styles'] ?? [];
        $pageScripts = $options['scripts'] ?? [];
        $status = (int) ($options['status'] ?? 200);

        $html = self::render('layouts/header', compact('title', 'pageClass', 'pageStyles', 'pageScripts'))
            . self::render($view, $data)
            . self::render('layouts/footer', compact('pageScripts'));

        return Response::html($html, $status);
    }

    /**
     * Render a full-page HTTP error using the shared layout.
     */
    public static function error(int $status, string $message = '', ?string $detail = null): Response
    {
        $reason = HttpException::reasonPhrase($status);

        return self::page('errors.error', [
            'status' => $status,
            'reason' => $reason,
            'message' => $message !== '' ? $message : $reason,
            'detail' => $detail,
        ], [
            'title' => $status . ' ' . $reason,
            'body_class' => 'page-error',
            'status' => $status,
        ]);
    }

    /**
     * Resolve a dot-notated view name to an absolute path.
     *
     * @throws RuntimeException when the view file does not exist
     */
    private static function resolve(string $view): string
    {
        $relative = str_replace(['.', '\\'], '/', $view);
        $path = base_path('views/' . $relative . '.php');

        if (!is_file($path)) {
            throw new RuntimeException("View [{$view}] not found at {$path}");
        }

        return $path;
    }
}
