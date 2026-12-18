<?php

declare(strict_types=1);

namespace App\Service;

use App\Repository\GithubReleveRepository;

/**
 * Lance les relevés programmés : déchiffre le jeton GitHub de chaque ligne et déclenche son workflow.
 * Appelé par la tâche cron Hostinger (bin/lancer-releves.php) et par le bouton « Lancer maintenant ».
 */
final class ReleveLauncher
{
    public function __construct(
        private readonly GithubReleveRepository $releves,
        private readonly SecretBox $box,
        private readonly GithubDispatcher $github,
    ) {
    }

    /** @param array<string, mixed> $row */
    public function launch(array $row): bool
    {
        $token = $this->box->decrypt((string) $row['token_enc']);
        $result = $token === null
            ? ['ok' => false, 'message' => 'Jeton GitHub illisible sur le serveur : enregistre-le de nouveau.']
            : $this->github->dispatch((string) $row['repo'], (string) $row['workflow'], (string) $row['ref'], $token);
        $this->releves->markResult((int) $row['id'], $result['ok'], $result['message']);

        return $result['ok'];
    }

    /** @return array{launched: int, failed: int} */
    public function launchDue(): array
    {
        $launched = $failed = 0;
        foreach ($this->releves->due() as $row) {
            $this->launch($row) ? $launched++ : $failed++;
        }

        return ['launched' => $launched, 'failed' => $failed];
    }
}
