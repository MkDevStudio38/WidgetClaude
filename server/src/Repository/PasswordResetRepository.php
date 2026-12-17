<?php

declare(strict_types=1);

namespace App\Repository;

use App\Core\Database;

/**
 * Jetons de réinitialisation de mot de passe. Seule l'empreinte SHA-256 du jeton est stockée.
 */
final class PasswordResetRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /** Crée un jeton et invalide les précédents. Renvoie le jeton en clair (à envoyer par email). */
    public function create(int $userId, int $validMinutes): string
    {
        $token = bin2hex(random_bytes(32));

        $this->db->run(
            'UPDATE password_resets SET used_at = UTC_TIMESTAMP() WHERE user_id = ? AND used_at IS NULL',
            [$userId],
        );
        $this->db->run(
            'INSERT INTO password_resets (user_id, token_hash, expires_at)
             VALUES (?, ?, UTC_TIMESTAMP() + INTERVAL ? MINUTE)',
            [$userId, hash('sha256', $token), $validMinutes],
        );

        return $token;
    }

    /** Renvoie l'id utilisateur si le jeton est valide (non utilisé, non expiré). */
    public function findValidUserId(string $token): ?int
    {
        $row = $this->db->fetchOne(
            'SELECT user_id FROM password_resets
             WHERE token_hash = ? AND used_at IS NULL AND expires_at > UTC_TIMESTAMP()',
            [hash('sha256', $token)],
        );

        return $row === null ? null : (int) $row['user_id'];
    }

    public function markUsed(string $token): void
    {
        $this->db->run(
            'UPDATE password_resets SET used_at = UTC_TIMESTAMP() WHERE token_hash = ?',
            [hash('sha256', $token)],
        );
    }
}
