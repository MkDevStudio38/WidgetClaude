<?php

declare(strict_types=1);

namespace App\Repository;

use App\Core\Database;

final class UserRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @return array<string, mixed>|null */
    public function findById(int $id): ?array
    {
        return $this->db->fetchOne('SELECT * FROM users WHERE id = ?', [$id]);
    }

    /** @return array<string, mixed>|null */
    public function findByEmail(string $email): ?array
    {
        return $this->db->fetchOne('SELECT * FROM users WHERE email = ?', [$email]);
    }

    public function create(string $email, string $displayName, string $passwordHash, bool $isAdmin = false): int
    {
        $this->db->run(
            'INSERT INTO users (email, display_name, password_hash, is_admin) VALUES (?, ?, ?, ?)',
            [$email, $displayName, $passwordHash, $isAdmin ? 1 : 0],
        );

        return $this->db->lastInsertId();
    }

    public function updatePasswordHash(int $id, string $passwordHash): void
    {
        $this->db->run('UPDATE users SET password_hash = ? WHERE id = ?', [$passwordHash, $id]);
    }

    public function setAdmin(int $id, bool $isAdmin): void
    {
        $this->db->run('UPDATE users SET is_admin = ? WHERE id = ?', [$isAdmin ? 1 : 0, $id]);
    }

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        return $this->db->fetchAll('SELECT id, email, display_name, is_admin, created_at FROM users ORDER BY display_name');
    }

    public function delete(int $id): void
    {
        $this->db->run('DELETE FROM users WHERE id = ?', [$id]);
    }

    public function count(): int
    {
        return (int) ($this->db->fetchOne('SELECT COUNT(*) AS n FROM users')['n'] ?? 0);
    }
}
