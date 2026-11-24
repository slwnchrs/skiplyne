<?php

declare(strict_types=1);

namespace App\Models;

use App\Helpers\Database;
use DateTimeImmutable;
use InvalidArgumentException;
use PDO;

/**
 * Admin-recorded start and end of each service day.
 *
 * Replaces the old "Sold out today" flag: the dashboard graph uses these
 * timestamps (together with order data) to show what actually happened during
 * a shift instead of a single boolean.
 */
final class ServiceShift
{
    private ?PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo;
    }

    /**
     * Whether a shift is currently open for service.
     *
     * @param array<string, mixed>|null $shift
     */
    public static function isActive(?array $shift): bool
    {
        return is_array($shift)
            && !empty($shift['started_at'])
            && empty($shift['ended_at']);
    }

    /** The shift record for a date, or null when nothing was recorded. */
    public function forDate(string $date): ?array
    {
        $statement = $this->db()->prepare(
            'SELECT id, shift_date, started_at, ended_at, created_at, updated_at
             FROM service_shifts
             WHERE shift_date = :date
             LIMIT 1'
        );
        $statement->execute(['date' => $date]);
        $row = $statement->fetch();

        return is_array($row) ? $row : null;
    }

    /**
     * Save the start/end times for a date. Blank values clear that endpoint.
     *
     * @throws InvalidArgumentException for malformed input or an end before start
     */
    public function save(string $date, mixed $startedAt, mixed $endedAt): array
    {
        $date = self::normaliseDate($date);
        $start = self::normaliseDateTime($startedAt);
        $end = self::normaliseDateTime($endedAt);

        if ($start !== null && $end !== null && strtotime($end) < strtotime($start)) {
            throw new InvalidArgumentException('The shift end cannot be earlier than its start.');
        }

        $statement = $this->db()->prepare(
            'INSERT INTO service_shifts (shift_date, started_at, ended_at)
             VALUES (:date, :started_at, :ended_at)
             ON DUPLICATE KEY UPDATE started_at = VALUES(started_at), ended_at = VALUES(ended_at)'
        );
        $statement->execute([
            'date' => $date,
            'started_at' => $start,
            'ended_at' => $end,
        ]);

        return $this->forDate($date) ?? [];
    }

    /**
     * Clock in: open today's shift at the current time, or reopen a finished
     * one. An already-open shift is left untouched so a second staff member
     * tapping "Start shift" does not reset the recorded start.
     */
    public function start(string $date): array
    {
        $date = self::normaliseDate($date);
        $existing = $this->forDate($date);

        if (self::isActive($existing)) {
            return $existing;
        }

        $statement = $this->db()->prepare(
            'INSERT INTO service_shifts (shift_date, started_at, ended_at)
             VALUES (:date, :started_at, NULL)
             ON DUPLICATE KEY UPDATE started_at = VALUES(started_at), ended_at = NULL'
        );
        $statement->execute([
            'date' => $date,
            'started_at' => date('Y-m-d H:i:s'),
        ]);

        return $this->forDate($date) ?? [];
    }

    /**
     * Clock out: stamp the end of an open shift.
     *
     * @throws InvalidArgumentException when no shift has been started yet
     */
    public function end(string $date): array
    {
        $date = self::normaliseDate($date);
        $existing = $this->forDate($date);

        if ($existing === null || empty($existing['started_at'])) {
            throw new InvalidArgumentException('Start your shift before ending it.');
        }

        if (!empty($existing['ended_at'])) {
            return $existing;
        }

        $statement = $this->db()->prepare(
            'UPDATE service_shifts SET ended_at = :ended_at WHERE shift_date = :date'
        );
        $statement->execute([
            'ended_at' => date('Y-m-d H:i:s'),
            'date' => $date,
        ]);

        return $this->forDate($date) ?? [];
    }

    /** Normalise a calendar date, falling back to today. */
    public static function normaliseDate(mixed $date): string
    {
        $fallback = date('Y-m-d');

        if (!is_string($date) || trim($date) === '') {
            return $fallback;
        }

        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', trim($date));
        $errors = DateTimeImmutable::getLastErrors();

        if (
            $parsed === false
            || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
            || $parsed->format('Y-m-d') !== trim($date)
        ) {
            return $fallback;
        }

        return trim($date);
    }

    /** Accept datetime-local values and store them as MySQL DATETIME. */
    private static function normaliseDateTime(mixed $value): ?string
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }

        $value = trim($value);
        $formats = ['Y-m-d\TH:i', 'Y-m-d\TH:i:s', 'Y-m-d H:i:s', 'Y-m-d H:i'];

        foreach ($formats as $format) {
            $parsed = DateTimeImmutable::createFromFormat('!' . $format, $value);

            if ($parsed !== false) {
                return $parsed->format('Y-m-d H:i:s');
            }
        }

        throw new InvalidArgumentException('Enter a valid shift date and time.');
    }

    private function db(): PDO
    {
        return $this->pdo ??= Database::connection();
    }
}
