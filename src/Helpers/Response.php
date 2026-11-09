<?php

declare(strict_types=1);

namespace App\Helpers;

/**
 * Simple HTTP response value object.
 *
 * Controllers return a Response (or a plain string / array, which the router
 * converts automatically) instead of echoing directly. This keeps status codes
 * and headers explicit and makes responses testable.
 */
final class Response
{
    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        private string $body = '',
        private int $status = 200,
        private array $headers = [],
    ) {
    }

    /** Build an HTML/text response. */
    public static function html(string $body, int $status = 200, array $headers = []): self
    {
        return new self($body, $status, ['Content-Type' => 'text/html; charset=UTF-8'] + $headers);
    }

    /** Build a JSON response for Fetch API / polling endpoints. */
    public static function json(mixed $data, int $status = 200, array $headers = []): self
    {
        $json = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return new self(
            $json === false ? '{"error":"Failed to encode response."}' : $json,
            $status,
            ['Content-Type' => 'application/json; charset=UTF-8'] + $headers
        );
    }

    /** Build a redirect response. */
    public static function redirect(string $location, int $status = 302): self
    {
        return new self('', $status, ['Location' => url($location)]);
    }

    /** Build an empty 204 response. */
    public static function noContent(): self
    {
        return new self('', 204);
    }

    public function status(): int
    {
        return $this->status;
    }

    public function body(): string
    {
        return $this->body;
    }

    /** @return array<string, string> */
    public function headers(): array
    {
        return $this->headers;
    }

    /** Attach or replace a single header. */
    public function withHeader(string $name, string $value): self
    {
        $this->headers[$name] = $value;

        return $this;
    }

    /**
     * Emit the status line, headers and body. HEAD requests and no-content
     * statuses deliberately omit the body.
     */
    public function send(): void
    {
        if (!headers_sent()) {
            http_response_code($this->status);

            foreach ($this->headers as $name => $value) {
                header($name . ': ' . $value, true);
            }
        }

        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

        if ($method === 'HEAD' || in_array($this->status, [204, 304], true)) {
            return;
        }

        echo $this->body;
    }
}
