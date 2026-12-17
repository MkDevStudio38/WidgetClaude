<?php

declare(strict_types=1);

namespace App\Repository;

use App\Core\Database;

/**
 * Invitations à s'inscrire. Seule l'empreinte SHA-256 du jeton est stockée.
 */
final class InvitationRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /** Crée une invitation et renvoie le jeton en clair (à mettre dans le lien d'inscription). */
    public function create(?string $email, int $createdBy, int $validDays): string
    {
        $token = bin2hex(random_bytes(24));
        $this->db->run(
            'INSERT INTO invitations (token_hash, email, created_by, expires_at)
             VALUES (?, ?, ?, UTC_TIMESTAMP() + INTERVAL ? DAY)',
            [hash('sha256', $token), $email, $createdBy, $validDays],
        );

        return $token;
    }

    /** @return array<string, mixed>|null invitation valide (non utilisée, non expirée) */
    public function findValid(string $token): ?array
    {
        if ($token === '') {
            return null;
        }

        return $this->db->fetchOne(
            'SELECT * FROM invitations WHERE token_hash = ? AND used_at IS NULL AND expires_at > UTC_TIMESTAMP()',
            [hash('sha256', $token)],
        );
    }

    public function markUsed(int $id, int $userId): void
    {
        $this->db->run(
            'UPDATE invitations SET used_at = UTC_TIMESTAMP(), used_by = ? WHERE id = ?',
            [$userId, $id],
        );
    }

    public function delete(int $id): void
    {
        $this->db->run('DELETE FROM invitations WHERE id = ? AND used_at IS NULL', [$id]);
    }

    /** @return list<array<string, mixed>> */
    public function recent(int $limit = 50): array
    {
        return $this->db->fetchAll(
            'SELECT i.*, u.email AS used_by_email,
                    (i.used_at IS NULL AND i.expires_at <= UTC_TIMESTAMP()) AS expired
             FROM invitations i
             LEFT JOIN users u ON u.id = i.used_by
             ORDER BY i.created_at DESC, i.id DESC
             LIMIT ' . max(1, $limit),
        );
    }
}
