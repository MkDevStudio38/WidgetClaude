<?php

declare(strict_types=1);

namespace App\Repository;

use App\Core\Database;

/**
 * Réglages globaux de l'application, modifiables dans l'administration.
 */
final class AppSettingsRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    public function get(string $name, mixed $default = null): mixed
    {
        $row = $this->db->fetchOne('SELECT value FROM app_settings WHERE name = ?', [$name]);
        if ($row === null) {
            return $default;
        }

        return json_decode((string) $row['value'], true, 512, JSON_THROW_ON_ERROR);
    }

    public function set(string $name, mixed $value): void
    {
        $this->db->run(
            'INSERT INTO app_settings (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)',
            [$name, json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)],
        );
    }
}
