<?php

declare(strict_types=1);

namespace App\Helpers;

/**
 * Immutable snapshot of the current HTTP request.
 *
 * Controllers receive this object instead of reaching into superglobals, which
 * keeps input handling consistent and makes controllers easier to test.
 */
final class Request
{
    /**
     * @param array<string, mixed>  $query
     * @param array<string, mixed>  $body
     * @param array<string, mixed>  $files
     * @param array<string, string> $headers
     * @param array<string, mixed>  $server
     * @param array<string, string> $routeParams
     */
    private function __construct(
        private string $method,
        private string $path,
        private array $query,
        private array $body,
        private array $files,
        private array $headers,
        private array $server,
        private array $routeParams = [],
    ) {
    }

    /**
     * Capture the incoming request from PHP's superglobals, including JSON
     * bodies and HTML form method overrides (`_method`).
     */
    public static function capture(): self
    {
        $server = $_SERVER;
        $method = strtoupper((string) ($server['REQUEST_METHOD'] ?? 'GET'));

        $override = $_POST['_method'] ?? $server['HTTP_X_HTTP_METHOD_OVERRIDE'] ?? null;
        if (is_string($override)) {
            $override = strtoupper($override);
            if (in_array($override, ['PUT', 'PATCH', 'DELETE'], true)) {
                $method = $override;
            }
        }

        $uri = (string) ($server['REQUEST_URI'] ?? '/');
        $path = rawurldecode((string) (parse_url($uri, PHP_URL_PATH) ?: '/'));
        $path = '/' . trim($path, '/');
        $path = $path === '/' ? '/' : rtrim($path, '/');

        $body = $_POST;
        $contentType = strtolower((string) ($server['CONTENT_TYPE'] ?? $server['HTTP_CONTENT_TYPE'] ?? ''));

        if (str_contains($contentType, 'application/json')) {
            $raw = file_get_contents('php://input');
            $decoded = json_decode($raw === false ? '' : $raw, true);

            if (is_array($decoded)) {
                $body = $decoded;
            }
        }

        return new self(
            $method,
            $path,
            $_GET,
            $body,
            $_FILES,
            self::captureHeaders($server),
            $server
        );
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function isMethod(string ...$methods): bool
    {
        return in_array($this->method, array_map('strtoupper', $methods), true);
    }

    /**
     * Read an input value, preferring the request body over the query string.
     */
    public function input(string $key, mixed $default = null): mixed
    {
        return $this->body[$key] ?? $this->query[$key] ?? $default;
    }

    public function query(string $key, mixed $default = null): mixed
    {
        return $this->query[$key] ?? $default;
    }

    /** @return array<string, mixed> Query string plus parsed body. */
    public function all(): array
    {
        return array_merge($this->query, $this->body);
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->body) || array_key_exists($key, $this->query);
    }

    /** @return array<string, mixed>|null */
    public function file(string $key): ?array
    {
        $file = $this->files[$key] ?? null;

        return is_array($file) ? $file : null;
    }

    public function header(string $name, ?string $default = null): ?string
    {
        return $this->headers[strtolower($name)] ?? $default;
    }

    public function isJson(): bool
    {
        return str_contains(strtolower((string) $this->header('content-type', '')), 'application/json');
    }

    public function isAjax(): bool
    {
        return strtolower((string) $this->header('x-requested-with', '')) === 'xmlhttprequest';
    }

    /** Whether the client prefers a JSON response (Fetch API / XHR). */
    public function wantsJson(): bool
    {
        return $this->isJson()
            || $this->isAjax()
            || str_contains(strtolower((string) $this->header('accept', '')), 'application/json');
    }

    public function ip(): ?string
    {
        return isset($this->server['REMOTE_ADDR']) ? (string) $this->server['REMOTE_ADDR'] : null;
    }

    public function userAgent(): ?string
    {
        return isset($this->server['HTTP_USER_AGENT']) ? (string) $this->server['HTTP_USER_AGENT'] : null;
    }

    public function isSecure(): bool
    {
        return is_https();
    }

    /** @param array<string, string> $params */
    public function setRouteParams(array $params): void
    {
        $this->routeParams = $params;
    }

    /** Read a value captured from a `{placeholder}` in the route pattern. */
    public function route(string $key, mixed $default = null): mixed
    {
        return $this->routeParams[$key] ?? $default;
    }

    /** @return array<string, string> */
    public function routeParams(): array
    {
        return $this->routeParams;
    }

    /**
     * Normalise getallheaders() output, falling back to CGI-style $_SERVER keys.
     *
     * @param array<string, mixed> $server
     * @return array<string, string>
     */
    private static function captureHeaders(array $server): array
    {
        $headers = function_exists('getallheaders') ? getallheaders() : [];

        if (!is_array($headers) || $headers === []) {
            $headers = [];

            foreach ($server as $key => $value) {
                if (str_starts_with($key, 'HTTP_')) {
                    $headers[str_replace('_', '-', substr($key, 5))] = (string) $value;
                } elseif (in_array($key, ['CONTENT_TYPE', 'CONTENT_LENGTH'], true)) {
                    $headers[str_replace('_', '-', $key)] = (string) $value;
                }
            }
        }

        $normalised = [];
        foreach ($headers as $name => $value) {
            $normalised[strtolower((string) $name)] = (string) $value;
        }

        return $normalised;
    }
}
