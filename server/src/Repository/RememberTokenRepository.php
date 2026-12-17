<?php

declare(strict_types=1);

namespace App\Repository;

use App\Core\Database;

/**
 * Jetons de connexion persistante. Le cookie contient « sélecteur:validateur » :
 * le sélecteur sert à retrouver la ligne, seule l'empreinte SHA-256 du validateur est stockée.
 */
final class RememberTokenRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /** Crée un jeton et renvoie la valeur à mettre dans le cookie. */
    public function create(int $userId, int $validDays): string
    {
        $selector = bin2hex(random_bytes(12));
        $validator = bin2hex(random_bytes(32));

        $this->db->run(
            'INSERT INTO remember_tokens (user_id, selector, validator_hash, expires_at)
             VALUES (?, ?, ?, UTC_TIMESTAMP() + INTERVAL ? DAY)',
            [$userId, $selector, hash('sha256', $validator), $validDays],
        );
        // Ménage des jetons expirés (tous comptes confondus)
        $this->db->run('DELETE FROM remember_tokens WHERE expires_at <= UTC_TIMESTAMP()');

        return $selector . ':' . $validator;
    }

    /**
     * Renvoie l'id utilisateur si la valeur du cookie correspond à un jeton valide,
     * et prolonge alors sa validité (durée glissante).
     */
    public function consume(string $cookie, int $validDays): ?int
    {
        [$selector, $validator] = self::split($cookie) ?? [null, null];
        if ($selector === null) {
            return null;
        }

        $row = $this->db->fetchOne(
            'SELECT id, user_id, validator_hash FROM remember_tokens
             WHERE selector = ? AND expires_at > UTC_TIMESTAMP()',
            [$selector],
        );
        if ($row === null || !hash_equals((string) $row['validator_hash'], hash('sha256', $validator))) {
            return null;
        }

        $this->db->run(
            'UPDATE remember_tokens
             SET last_used_at = UTC_TIMESTAMP(), expires_at = UTC_TIMESTAMP() + INTERVAL ? DAY
             WHERE id = ?',
            [$validDays, (int) $row['id']],
        );

        return (int) $row['user_id'];
    }

    public function delete(string $cookie): void
    {
        $parts = self::split($cookie);
        if ($parts !== null) {
            $this->db->run('DELETE FROM remember_tokens WHERE selector = ?', [$parts[0]]);
        }
    }

    /** Déconnecte tous les appareils d'un compte (ex. après un changement de mot de passe). */
    public function deleteForUser(int $userId): void
    {
        $this->db->run('DELETE FROM remember_tokens WHERE user_id = ?', [$userId]);
    }

    /** @return array{0: string, 1: string}|null */
    private static function split(string $cookie): ?array
    {
        if (!preg_match('/^([0-9a-f]{24}):([0-9a-f]{64})$/', $cookie, $m)) {
            return null;
        }

        return [$m[1], $m[2]];
    }
}
