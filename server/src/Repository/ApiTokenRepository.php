<?php

declare(strict_types=1);

namespace App\Repository;

use App\Core\Database;

/**
 * Jetons d'accès à l'API (« wc_… »). Le jeton n'est affiché qu'une fois, à sa création :
 * seule son empreinte SHA-256 est gardée, avec ses 4 derniers caractères pour le reconnaître.
 */
final class ApiTokenRepository
{
    public const PREFIX = 'wc_';
    public const MAX_PER_USER = 20;

    public function __construct(private readonly Database $db)
    {
    }

    /** Crée un jeton et renvoie sa valeur en clair. */
    public function create(int $userId, string $name): string
    {
        $token = self::PREFIX . bin2hex(random_bytes(24));
        $this->db->run(
            'INSERT INTO api_tokens (user_id, name, token_hash, token_hint) VALUES (?, ?, ?, ?)',
            [$userId, $name, hash('sha256', $token), '…' . substr($token, -4)],
        );

        return $token;
    }

    /** Renvoie l'id du compte propriétaire du jeton, ou null si le jeton est inconnu. */
    public function findUserId(string $token): ?int
    {
        if (!preg_match('/^wc_[0-9a-f]{48}$/', $token)) {
            return null;
        }
        $row = $this->db->fetchOne('SELECT id, user_id, last_used_at FROM api_tokens WHERE token_hash = ?', [hash('sha256', $token)]);
        if ($row === null) {
            return null;
        }
        // Date de dernière utilisation, mise à jour au plus une fois par minute.
        $this->db->run(
            'UPDATE api_tokens SET last_used_at = UTC_TIMESTAMP()
             WHERE id = ? AND (last_used_at IS NULL OR last_used_at < UTC_TIMESTAMP() - INTERVAL 1 MINUTE)',
            [(int) $row['id']],
        );

        return (int) $row['user_id'];
    }

    /** @return list<array<string, mixed>> */
    public function forUser(int $userId): array
    {
        return $this->db->fetchAll(
            'SELECT id, name, token_hint, created_at, last_used_at FROM api_tokens WHERE user_id = ? ORDER BY created_at DESC, id DESC',
            [$userId],
        );
    }

    public function countForUser(int $userId): int
    {
        return (int) ($this->db->fetchOne('SELECT COUNT(*) AS n FROM api_tokens WHERE user_id = ?', [$userId])['n'] ?? 0);
    }

    public function delete(int $userId, int $id): void
    {
        $this->db->run('DELETE FROM api_tokens WHERE id = ? AND user_id = ?', [$id, $userId]);
    }
}
