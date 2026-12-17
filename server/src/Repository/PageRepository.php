<?php

declare(strict_types=1);

namespace App\Repository;

use App\Core\Database;

/**
 * Textes des pages (accueil, mise en place), modifiables dans l'administration.
 */
final class PageRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @return array{slug: string, title: string, body: string}|null */
    public function find(string $slug): ?array
    {
        /** @var array{slug: string, title: string, body: string}|null */
        return $this->db->fetchOne('SELECT slug, title, body FROM pages WHERE slug = ?', [$slug]);
    }

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        return $this->db->fetchAll('SELECT slug, title, body, updated_at FROM pages ORDER BY slug');
    }

    public function update(string $slug, string $title, string $body): void
    {
        $this->db->run('UPDATE pages SET title = ?, body = ? WHERE slug = ?', [$title, $body, $slug]);
    }
}
