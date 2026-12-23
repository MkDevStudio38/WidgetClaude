<?php

declare(strict_types=1);

namespace App\Controller;

use App\Core\Request;
use App\Core\Response;
use App\Repository\ApiTokenRepository;
use App\Repository\UsageRepository;
use App\Service\Provider;
use App\Service\UsageReport;

/**
 * API JSON appelée par les scripts (envoi) et par l'application Android (lecture).
 * Authentification : en-tête « Authorization: Bearer wc_… » (ou « X-Api-Key: wc_… »).
 */
final class ApiController
{
    private const MAX_BODY_BYTES = 16 * 1024;

    public function __construct(
        private readonly ApiTokenRepository $tokens,
        private readonly UsageRepository $usage,
    ) {
    }

    public function push(Request $request): Response
    {
        $userId = $this->authenticate($request);
        if ($userId === null) {
            return self::error(401, 'Jeton manquant ou invalide.');
        }
        $body = $request->rawBody();
        if (strlen($body) > self::MAX_BODY_BYTES) {
            return self::error(413, 'Données trop volumineuses.');
        }
        try {
            $data = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
            if (!is_array($data)) {
                throw new \InvalidArgumentException('Le corps doit être un objet JSON.');
            }
            $report = UsageReport::fromArray($data, time());
        } catch (\JsonException) {
            return self::error(400, 'JSON invalide.');
        } catch (\InvalidArgumentException $e) {
            return self::error(422, $e->getMessage());
        }

        if (!$this->usage->hasProfile($userId, $report->provider, $report->profile)
            && $this->usage->countProfiles($userId) >= UsageRepository::MAX_PROFILES_PER_USER) {
            return self::error(422, 'Nombre maximal de profils atteint (' . UsageRepository::MAX_PROFILES_PER_USER . '). Supprime un profil dans ton espace.');
        }
        $this->usage->save($userId, $report);

        return Response::json(['ok' => true, 'provider' => $report->provider->value, 'profile' => $report->profile]);
    }

    /**
     * Les premières versions de l'application ne distinguent pas les IA : sans « ?providers=all », Claude seul.
     */
    public function read(Request $request): Response
    {
        $userId = $this->authenticate($request);
        if ($userId === null) {
            return self::error(401, 'Jeton manquant ou invalide.');
        }
        $only = $request->query('providers') === 'all' ? null : Provider::Claude;
        $profiles = array_map([UsageRepository::class, 'toApi'], $this->usage->forUser($userId, $only));

        return new Response(
            (string) json_encode(['server_time' => time(), 'profiles' => $profiles], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            200,
            ['Content-Type' => 'application/json; charset=utf-8', 'Cache-Control' => 'no-store'],
        );
    }

    private function authenticate(Request $request): ?int
    {
        $header = (string) ($request->header('Authorization') ?? '');
        $token = preg_match('/^Bearer\s+(\S+)$/i', $header, $m) ? $m[1] : (string) ($request->header('X-Api-Key') ?? '');

        return $token === '' ? null : $this->tokens->findUserId($token);
    }

    private static function error(int $status, string $message): Response
    {
        return Response::json(['ok' => false, 'error' => $message], $status);
    }
}
