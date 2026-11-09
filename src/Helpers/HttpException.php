<?php

declare(strict_types=1);

namespace App\Helpers;

use RuntimeException;

/**
 * Exception representing an intentional HTTP error (404, 403, 405, ...).
 *
 * The front controller renders these as styled error pages, or as JSON when
 * the client is an API consumer.
 */
final class HttpException extends RuntimeException
{
    /** @var array<int, string> */
    private const REASONS = [
        400 => 'Bad Request',
        401 => 'Unauthorized',
        403 => 'Forbidden',
        404 => 'Not Found',
        405 => 'Method Not Allowed',
        409 => 'Conflict',
        419 => 'Page Expired',
        422 => 'Unprocessable Content',
        429 => 'Too Many Requests',
        500 => 'Server Error',
        503 => 'Service Unavailable',
    ];

    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        private readonly int $statusCode,
        string $message = '',
        private readonly array $headers = [],
    ) {
        parent::__construct(
            $message !== '' ? $message : self::reasonPhrase($statusCode),
            $statusCode
        );
    }

    public function statusCode(): int
    {
        return $this->statusCode;
    }

    /** @return array<string, string> */
    public function headers(): array
    {
        return $this->headers;
    }

    public static function notFound(string $message = 'The page you are looking for could not be found.'): self
    {
        return new self(404, $message);
    }

    /** @param list<string> $allowed */
    public static function methodNotAllowed(array $allowed, string $message = ''): self
    {
        return new self(
            405,
            $message !== '' ? $message : 'This route does not accept that request method.',
            ['Allow' => implode(', ', $allowed)]
        );
    }

    public static function forbidden(string $message = 'You do not have permission to access this page.'): self
    {
        return new self(403, $message);
    }

    public static function badRequest(string $message = 'The request could not be processed.'): self
    {
        return new self(400, $message);
    }

    /** Human-readable reason phrase for a status code. */
    public static function reasonPhrase(int $status): string
    {
        return self::REASONS[$status] ?? 'HTTP Error';
    }
}
