<?php

declare(strict_types=1);

namespace App\Repository;

use App\Core\Database;

/**
 * Enregistre les échecs de connexion pour limiter les tentatives (force brute).
 */
final class LoginAttemptRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    public function record(string $email, string $ip): void
    {
        $this->db->run(
            'INSERT INTO login_attempts (email, ip, attempted_at) VALUES (?, ?, UTC_TIMESTAMP())',
            [$email, $ip],
        );
    }

    public function countForEmail(string $email, int $minutes): int
    {
        $row = $this->db->fetchOne(
            'SELECT COUNT(*) AS n FROM login_attempts
             WHERE email = ? AND attempted_at > UTC_TIMESTAMP() - INTERVAL ? MINUTE',
            [$email, $minutes],
        );

        return (int) ($row['n'] ?? 0);
    }

    public function countForIp(string $ip, int $minutes): int
    {
        $row = $this->db->fetchOne(
            'SELECT COUNT(*) AS n FROM login_attempts
             WHERE ip = ? AND attempted_at > UTC_TIMESTAMP() - INTERVAL ? MINUTE',
            [$ip, $minutes],
        );

        return (int) ($row['n'] ?? 0);
    }

    public function clearForEmail(string $email): void
    {
        $this->db->run('DELETE FROM login_attempts WHERE email = ?', [$email]);
    }

    public function purgeOlderThan(int $minutes): void
    {
        $this->db->run(
            'DELETE FROM login_attempts WHERE attempted_at < UTC_TIMESTAMP() - INTERVAL ? MINUTE',
            [$minutes],
        );
    }
}
