<?php

declare(strict_types=1);

namespace App\Repository;

use App\Core\Database;

/**
 * Relevés programmés lancés par le site : un dépôt GitHub (et son workflow) par ligne, jeton GitHub chiffré.
 */
final class GithubReleveRepository
{
    public const MAX_PER_USER = 5;
    /** Écart minimal entre deux lancements automatiques d'un même relevé. */
    public const MIN_INTERVAL_MINUTES = 25;

    public function __construct(private readonly Database $db)
    {
    }

    public function save(int $userId, string $repo, string $workflow, string $ref, string $tokenEnc, string $hint): void
    {
        $this->db->run(
            'INSERT INTO github_releves (user_id, repo, workflow, ref, token_enc, token_hint) VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE ref = VALUES(ref), token_enc = VALUES(token_enc), token_hint = VALUES(token_hint), last_status = NULL',
            [$userId, $repo, $workflow, $ref, $tokenEnc, $hint],
        );
    }

    /** @return list<array<string, mixed>> */
    public function forUser(int $userId): array
    {
        return $this->db->fetchAll(
            'SELECT id, repo, workflow, ref, token_hint, last_run_at, last_ok_at, last_status, created_at
             FROM github_releves WHERE user_id = ? ORDER BY repo, workflow',
            [$userId],
        );
    }

    /** @return array<string, mixed>|null */
    public function find(int $userId, int $id): ?array
    {
        return $this->db->fetchOne('SELECT * FROM github_releves WHERE id = ? AND user_id = ?', [$id, $userId]);
    }

    public function countForUser(int $userId): int
    {
        return (int) ($this->db->fetchOne('SELECT COUNT(*) AS n FROM github_releves WHERE user_id = ?', [$userId])['n'] ?? 0);
    }

    /**
     * Relevés à lancer : jamais lancés, ou lancés il y a au moins MIN_INTERVAL_MINUTES.
     *
     * @return list<array<string, mixed>>
     */
    public function due(): array
    {
        return $this->db->fetchAll(
            'SELECT * FROM github_releves
             WHERE last_run_at IS NULL OR last_run_at <= UTC_TIMESTAMP() - INTERVAL ' . self::MIN_INTERVAL_MINUTES . ' MINUTE
             ORDER BY id',
        );
    }

    public function markResult(int $id, bool $ok, string $status): void
    {
        $this->db->run(
            'UPDATE github_releves SET last_run_at = UTC_TIMESTAMP(), last_status = ?' . ($ok ? ', last_ok_at = UTC_TIMESTAMP()' : '') . ' WHERE id = ?',
            [mb_substr($status, 0, 255), $id],
        );
    }

    public function delete(int $userId, int $id): void
    {
        $this->db->run('DELETE FROM github_releves WHERE id = ? AND user_id = ?', [$id, $userId]);
    }
}
