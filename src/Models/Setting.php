<?php

declare(strict_types=1);

namespace App\Models;

use App\Helpers\Database;
use PDO;

/**
 * Small key/value store for admin-controlled application settings.
 *
 * Currently holds the uploaded cashless-payment QR image path.
 */
final class Setting
{
    public const QR_IMAGE = 'cashless_qr_path';

    private ?PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo;
    }

    /** Read a setting, or $default when it has never been saved. */
    public function get(string $key, ?string $default = null): ?string
    {
        $statement = $this->db()->prepare(
            'SELECT setting_value FROM app_settings WHERE setting_key = :key LIMIT 1'
        );
        $statement->execute(['key' => $key]);
        $value = $statement->fetchColumn();

        return $value === false ? $default : (string) $value;
    }

    /** Insert or replace a setting value. */
    public function set(string $key, ?string $value): void
    {
        $statement = $this->db()->prepare(
            'INSERT INTO app_settings (setting_key, setting_value)
             VALUES (:key, :value)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
        );
        $statement->execute([
            'key' => $key,
            'value' => $value,
        ]);
    }

    /** Remove a setting entirely. */
    public function forget(string $key): void
    {
        $statement = $this->db()->prepare('DELETE FROM app_settings WHERE setting_key = :key');
        $statement->execute(['key' => $key]);
    }

    private function db(): PDO
    {
        return $this->pdo ??= Database::connection();
    }
}
