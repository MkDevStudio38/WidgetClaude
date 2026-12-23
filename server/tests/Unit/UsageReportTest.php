<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Service\Provider;
use App\Service\UsageReport;
use PHPUnit\Framework\TestCase;

final class UsageReportTest extends TestCase
{
    private const NOW = 1_800_000_000;

    public function testReadsStatusLineFields(): void
    {
        $report = UsageReport::fromArray([
            'profile' => 'Perso',
            'rate_limits' => [
                'five_hour' => ['used_percentage' => 23.5, 'resets_at' => self::NOW + 3600],
                'seven_day' => ['used_percentage' => 41, 'resets_at' => self::NOW + 5 * 86400],
            ],
            'context_window' => ['total_input_tokens' => 15500, 'total_output_tokens' => 1200],
            'cost' => ['total_cost_usd' => 0.42],
            'model' => ['display_name' => 'Opus'],
            'version' => '2.1.300',
        ], self::NOW);

        self::assertSame(Provider::Claude, $report->provider);
        self::assertSame('Perso', $report->profile);
        self::assertSame(23.5, $report->fiveHourPct);
        self::assertSame(self::NOW + 3600, $report->fiveHourResetsAt);
        self::assertSame(41.0, $report->sevenDayPct);
        self::assertSame(16700, $report->contextTokens);
        self::assertSame(0.42, $report->sessionCostUsd);
        self::assertSame('Opus', $report->model);
        self::assertSame('2.1.300', $report->clientVersion);
    }

    public function testOneWindowIsEnoughAndProfileHasADefault(): void
    {
        $report = UsageReport::fromArray(['rate_limits' => ['seven_day' => ['used_percentage' => 10]]], self::NOW);

        self::assertSame(UsageReport::DEFAULT_PROFILE, $report->profile);
        self::assertNull($report->fiveHourPct);
        self::assertSame(10.0, $report->sevenDayPct);
        self::assertNull($report->sevenDayResetsAt);
    }

    public function testReadsTheProvider(): void
    {
        $report = UsageReport::fromArray(['provider' => 'chatgpt', 'rate_limits' => ['seven_day' => ['used_percentage' => 10]]], self::NOW);

        self::assertSame(Provider::ChatGpt, $report->provider);
    }

    public function testPercentageIsClamped(): void
    {
        $report = UsageReport::fromArray(['rate_limits' => ['five_hour' => ['used_percentage' => -5]]], self::NOW);
        self::assertSame(0.0, $report->fiveHourPct);
    }

    /** @return iterable<string, array{0: array<mixed>}> */
    public static function invalidPayloads(): iterable
    {
        yield 'sans seuils' => [['profile' => 'Perso']];
        yield 'IA inconnue' => [['provider' => 'inconnue', 'rate_limits' => ['five_hour' => ['used_percentage' => 1]]]];
        yield 'pourcentage texte' => [['rate_limits' => ['five_hour' => ['used_percentage' => '23']]]];
        yield 'remise à zéro trop lointaine' => [['rate_limits' => ['five_hour' => ['used_percentage' => 1, 'resets_at' => self::NOW + 30 * 86400]]]];
        yield 'remise à zéro en millisecondes' => [['rate_limits' => ['seven_day' => ['used_percentage' => 1, 'resets_at' => self::NOW * 1000]]]];
        yield 'profil avec balise' => [['profile' => '<b>x</b>', 'rate_limits' => ['five_hour' => ['used_percentage' => 1]]]];
        yield 'profil trop long' => [['profile' => str_repeat('a', 41), 'rate_limits' => ['five_hour' => ['used_percentage' => 1]]]];
    }

    /** @param array<mixed> $payload */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalidPayloads')]
    public function testRejectsInvalidPayloads(array $payload): void
    {
        $this->expectException(\InvalidArgumentException::class);
        UsageReport::fromArray($payload, self::NOW);
    }
}
