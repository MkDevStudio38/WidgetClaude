<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Données envoyées par les scripts (status line de Claude Code, relevé ChatGPT), vérifiées.
 *
 * Forme attendue (sous-ensemble du JSON que Claude Code passe à la status line) :
 * {
 *   "provider": "claude",   (facultatif, « claude » par défaut : voir Provider)
 *   "profile": "Perso",
 *   "rate_limits": {"five_hour": {"used_percentage": 23.5, "resets_at": 1738425600},
 *                   "seven_day": {"used_percentage": 41.2, "resets_at": 1738857600}},
 *   "context_window": {"total_input_tokens": 15500, "total_output_tokens": 1200},
 *   "cost": {"total_cost_usd": 0.42},
 *   "model": {"display_name": "Opus"},
 *   "version": "2.1.300"
 * }
 */
final class UsageReport
{
    public const DEFAULT_PROFILE = 'Principal';

    private function __construct(
        public readonly Provider $provider,
        public readonly string $profile,
        public readonly ?float $fiveHourPct,
        public readonly ?int $fiveHourResetsAt,
        public readonly ?float $sevenDayPct,
        public readonly ?int $sevenDayResetsAt,
        public readonly ?float $sessionCostUsd,
        public readonly ?int $contextTokens,
        public readonly ?string $model,
        public readonly ?string $clientVersion,
    ) {
    }

    /**
     * @param array<mixed> $data JSON décodé
     * @param int $now heure du serveur (secondes Unix), pour vérifier les dates de remise à zéro
     * @throws \InvalidArgumentException message renvoyé tel quel au script
     */
    public static function fromArray(array $data, int $now): self
    {
        $provider = $data['provider'] ?? Provider::Claude->value;
        $provider = is_string($provider) ? Provider::tryFrom($provider) : null;
        if ($provider === null) {
            throw new \InvalidArgumentException('provider inconnu. Valeurs possibles : ' . implode(', ', array_column(Provider::cases(), 'value')) . '.');
        }

        $profile = $data['profile'] ?? self::DEFAULT_PROFILE;
        if (!is_string($profile)) {
            throw new \InvalidArgumentException('profile doit être un texte.');
        }
        $profile = trim($profile) === '' ? self::DEFAULT_PROFILE : trim($profile);
        if (!preg_match('/^[\p{L}\p{N} ._-]{1,40}$/u', $profile)) {
            throw new \InvalidArgumentException('profile : 1 à 40 lettres, chiffres, espaces, points, tirets ou soulignés.');
        }

        $limits = is_array($data['rate_limits'] ?? null) ? $data['rate_limits'] : [];
        [$fivePct, $fiveReset] = self::window($limits['five_hour'] ?? null, 'five_hour', $now, 6 * 3600);
        [$sevenPct, $sevenReset] = self::window($limits['seven_day'] ?? null, 'seven_day', $now, 8 * 86400);
        if ($fivePct === null && $sevenPct === null) {
            throw new \InvalidArgumentException('rate_limits.five_hour ou rate_limits.seven_day est requis.');
        }

        $context = is_array($data['context_window'] ?? null) ? $data['context_window'] : [];
        $tokens = null;
        foreach (['total_input_tokens', 'total_output_tokens'] as $key) {
            $value = $context[$key] ?? null;
            if (is_int($value) && $value >= 0) {
                $tokens = ($tokens ?? 0) + $value;
            }
        }
        $tokens = $tokens === null ? null : min($tokens, 4_000_000_000);

        $cost = $data['cost']['total_cost_usd'] ?? null;
        $cost = is_int($cost) || is_float($cost) ? max(0.0, min((float) $cost, 999_999.0)) : null;

        $model = $data['model']['display_name'] ?? ($data['model']['id'] ?? null);
        $model = is_string($model) && $model !== '' ? mb_substr($model, 0, 100) : null;

        $version = $data['version'] ?? null;
        $version = is_string($version) && preg_match('/^[0-9A-Za-z.+-]{1,30}$/', $version) ? $version : null;

        return new self($provider, $profile, $fivePct, $fiveReset, $sevenPct, $sevenReset, $cost, $tokens, $model, $version);
    }

    /**
     * @return array{0: ?float, 1: ?int}
     */
    private static function window(mixed $window, string $name, int $now, int $maxAhead): array
    {
        if ($window === null) {
            return [null, null];
        }
        if (!is_array($window)) {
            throw new \InvalidArgumentException("rate_limits.$name doit être un objet.");
        }
        $pct = $window['used_percentage'] ?? null;
        if (!is_int($pct) && !is_float($pct)) {
            throw new \InvalidArgumentException("rate_limits.$name.used_percentage doit être un nombre.");
        }
        $pct = round(max(0.0, min((float) $pct, 999.99)), 2);

        $reset = $window['resets_at'] ?? null;
        if ($reset !== null) {
            if (!is_int($reset) || $reset < $now - 86400 || $reset > $now + $maxAhead) {
                throw new \InvalidArgumentException("rate_limits.$name.resets_at doit être une date Unix (secondes) plausible.");
            }
        }

        return [$pct, $reset];
    }
}
