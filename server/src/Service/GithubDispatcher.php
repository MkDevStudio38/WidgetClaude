<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Appels à l'API GitHub pour les relevés programmés : vérifier l'accès au workflow, puis le lancer
 * (événement workflow_dispatch). Le transport HTTP est injectable pour les tests.
 */
final class GithubDispatcher
{
    public const API = 'https://api.github.com';

    /** @var callable(string, string, string, ?string): array{0: int, 1: string} */
    private $transport;

    /** @param (callable(string, string, string, ?string): array{0: int, 1: string})|null $transport méthode, URL, jeton, corps JSON → [statut, corps] */
    public function __construct(?callable $transport = null)
    {
        $this->transport = $transport ?? self::curl(...);
    }

    public static function validRepo(string $repo): bool
    {
        return (bool) preg_match('#^[A-Za-z0-9-]{1,39}/[A-Za-z0-9._-]{1,100}$#', $repo);
    }

    public static function validWorkflow(string $workflow): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9._-]{1,96}\.ya?ml$/', $workflow);
    }

    public static function validToken(string $token): bool
    {
        return (bool) preg_match('/^(github_pat_|ghp_)[A-Za-z0-9_]{20,250}$/', $token);
    }

    /**
     * Vérifie que le jeton voit le dépôt et le workflow, et renvoie la branche par défaut.
     *
     * @return array{ok: bool, ref: string, message: string}
     */
    public function check(string $repo, string $workflow, string $token): array
    {
        [$status, $body] = ($this->transport)('GET', self::API . '/repos/' . $repo, $token, null);
        if ($status !== 200) {
            return ['ok' => false, 'ref' => '', 'message' => self::explain($status, 'dépôt')];
        }
        $ref = (string) (json_decode($body, true)['default_branch'] ?? 'main');
        [$status] = ($this->transport)('GET', self::API . '/repos/' . $repo . '/actions/workflows/' . rawurlencode($workflow), $token, null);
        if ($status !== 200) {
            return ['ok' => false, 'ref' => $ref, 'message' => self::explain($status, 'workflow')];
        }

        return ['ok' => true, 'ref' => $ref, 'message' => 'Accès vérifié.'];
    }

    /** @return array{ok: bool, message: string} */
    public function dispatch(string $repo, string $workflow, string $ref, string $token): array
    {
        [$status] = ($this->transport)(
            'POST',
            self::API . '/repos/' . $repo . '/actions/workflows/' . rawurlencode($workflow) . '/dispatches',
            $token,
            (string) json_encode(['ref' => $ref]),
        );

        return in_array($status, [200, 204], true)
            ? ['ok' => true, 'message' => 'Relevé lancé.']
            : ['ok' => false, 'message' => self::explain($status, 'workflow')];
    }

    private static function explain(int $status, string $what): string
    {
        return match ($status) {
            0 => 'GitHub ne répond pas. Nouvel essai au prochain passage.',
            401 => 'Jeton GitHub refusé (expiré ou supprimé). Enregistre un nouveau jeton.',
            403 => 'Le jeton GitHub n\'a pas le droit « Actions : lecture et écriture » sur ce dépôt.',
            404 => $what === 'dépôt'
                ? 'Dépôt introuvable avec ce jeton : vérifie le nom et que le jeton donne accès à ce dépôt.'
                : 'Workflow introuvable : vérifie le nom du fichier dans .github/workflows/.',
            422 => 'GitHub refuse le lancement : le workflow doit contenir « workflow_dispatch: ».',
            default => "GitHub a répondu $status.",
        };
    }

    /** @return array{0: int, 1: string} */
    private static function curl(string $method, string $url, string $token, ?string $body): array
    {
        $ch = curl_init($url);
        $headers = [
            'Accept: application/vnd.github+json',
            'Authorization: Bearer ' . $token,
            'X-GitHub-Api-Version: 2022-11-28',
            'User-Agent: widget-claude-relais',
        ];
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 20,
        ]);
        $response = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        return [$response === false ? 0 : $status, is_string($response) ? $response : ''];
    }
}
