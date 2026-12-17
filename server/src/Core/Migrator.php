<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Applique, dans l'ordre, les fichiers migrations/NNN_nom.sql pas encore exécutés.
 * Chaque fichier n'est appliqué qu'une fois (suivi dans la table schema_migrations).
 */
final class Migrator
{
    public function __construct(
        private readonly Database $db,
        private readonly string $directory,
    ) {
    }

    /** @return list<string> noms des migrations appliquées lors de cet appel */
    public function migrate(): array
    {
        $this->db->pdo()->exec(
            'CREATE TABLE IF NOT EXISTS schema_migrations (
                name VARCHAR(255) PRIMARY KEY,
                applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB'
        );

        $done = array_column($this->db->fetchAll('SELECT name FROM schema_migrations'), 'name');
        $files = glob($this->directory . '/*.sql') ?: [];
        sort($files, SORT_STRING);

        $applied = [];
        foreach ($files as $file) {
            $name = basename($file, '.sql');
            if (in_array($name, $done, true)) {
                continue;
            }
            foreach (self::splitStatements((string) file_get_contents($file)) as $statement) {
                // Le DDL MySQL valide implicitement : pas de transaction possible ici.
                $this->db->pdo()->exec($statement);
            }
            $this->db->run('INSERT INTO schema_migrations (name) VALUES (?)', [$name]);
            $applied[] = $name;
        }

        return $applied;
    }

    /** @return list<string> */
    public static function splitStatements(string $sql): array
    {
        $sql = (string) preg_replace('/^\s*--.*$/m', '', $sql);
        $parts = preg_split('/;\s*(?:\R|$)/', $sql) ?: [];

        return array_values(array_filter(array_map('trim', $parts), static fn (string $s): bool => $s !== ''));
    }
}
