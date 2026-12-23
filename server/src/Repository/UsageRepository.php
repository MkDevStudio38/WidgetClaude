<?php

declare(strict_types=1);

namespace App\Repository;

use App\Core\Database;
use App\Service\Provider;
use App\Service\UsageReport;

/**
 * Dernier état connu de chaque abonnement d'un compte (une ligne par IA et par profil, écrasée à chaque envoi).
 */
final class UsageRepository
{
    public const MAX_PROFILES_PER_USER = 10;

    public function __construct(private readonly Database $db)
    {
    }

    public function save(int $userId, UsageReport $report): void
    {
        $this->db->run(
            'INSERT INTO usage_snapshots
                (user_id, provider, profile, five_hour_pct, five_hour_resets_at, seven_day_pct, seven_day_resets_at,
                 session_cost_usd, context_tokens, model, client_version, received_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())
             ON DUPLICATE KEY UPDATE
                five_hour_pct = VALUES(five_hour_pct), five_hour_resets_at = VALUES(five_hour_resets_at),
                seven_day_pct = VALUES(seven_day_pct), seven_day_resets_at = VALUES(seven_day_resets_at),
                session_cost_usd = VALUES(session_cost_usd), context_tokens = VALUES(context_tokens),
                model = VALUES(model), client_version = VALUES(client_version), received_at = VALUES(received_at)',
            [
                $userId,
                $report->provider->value,
                $report->profile,
                $report->fiveHourPct,
                self::datetime($report->fiveHourResetsAt),
                $report->sevenDayPct,
                self::datetime($report->sevenDayResetsAt),
                $report->sessionCostUsd,
                $report->contextTokens,
                $report->model,
                $report->clientVersion,
            ],
        );
    }

    public function hasProfile(int $userId, Provider $provider, string $profile): bool
    {
        return $this->db->fetchOne('SELECT 1 AS ok FROM usage_snapshots WHERE user_id = ? AND provider = ? AND profile = ?', [$userId, $provider->value, $profile]) !== null;
    }

    public function countProfiles(int $userId): int
    {
        return (int) ($this->db->fetchOne('SELECT COUNT(*) AS n FROM usage_snapshots WHERE user_id = ?', [$userId])['n'] ?? 0);
    }

    /**
     * Claude d'abord, puis les autres IA.
     *
     * @return list<array<string, mixed>>
     */
    public function forUser(int $userId, ?Provider $only = null): array
    {
        return $this->db->fetchAll(
            "SELECT * FROM usage_snapshots WHERE user_id = ? AND (? = '' OR provider = ?)
             ORDER BY provider <> 'claude', provider, profile",
            [$userId, $only?->value ?? '', $only?->value ?? ''],
        );
    }

    public function delete(int $userId, string $provider, string $profile): void
    {
        $this->db->run('DELETE FROM usage_snapshots WHERE user_id = ? AND provider = ? AND profile = ?', [$userId, $provider, $profile]);
    }

    /**
     * Forme renvoyée par l'API : dates en secondes Unix (UTC), pourcentages en nombres.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function toApi(array $row): array
    {
        $num = static fn (mixed $v): ?float => $v === null ? null : (float) $v;

        return [
            'provider' => (string) $row['provider'],
            'provider_label' => Provider::tryFrom((string) $row['provider'])?->label() ?? (string) $row['provider'],
            'profile' => (string) $row['profile'],
            'five_hour' => ['used_percentage' => $num($row['five_hour_pct']), 'resets_at' => self::epoch($row['five_hour_resets_at'])],
            'seven_day' => ['used_percentage' => $num($row['seven_day_pct']), 'resets_at' => self::epoch($row['seven_day_resets_at'])],
            'session' => [
                'cost_usd' => $num($row['session_cost_usd']),
                'context_tokens' => $row['context_tokens'] === null ? null : (int) $row['context_tokens'],
                'model' => $row['model'],
            ],
            'client_version' => $row['client_version'],
            'received_at' => self::epoch($row['received_at']),
        ];
    }

    private static function datetime(?int $epoch): ?string
    {
        return $epoch === null ? null : gmdate('Y-m-d H:i:s', $epoch);
    }

    private static function epoch(mixed $datetime): ?int
    {
        if (!is_string($datetime) || $datetime === '') {
            return null;
        }
        $time = strtotime($datetime . ' UTC');

        return $time === false ? null : $time;
    }
}
