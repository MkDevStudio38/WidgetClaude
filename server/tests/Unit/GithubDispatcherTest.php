<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Service\GithubDispatcher;
use PHPUnit\Framework\TestCase;

final class GithubDispatcherTest extends TestCase
{
    public function testValidation(): void
    {
        self::assertTrue(GithubDispatcher::validRepo('MkDevStudio38/WidgetClaude'));
        self::assertFalse(GithubDispatcher::validRepo('../etc'));
        self::assertTrue(GithubDispatcher::validWorkflow('releve.yml'));
        self::assertFalse(GithubDispatcher::validWorkflow('releve.sh'));
        self::assertTrue(GithubDispatcher::validToken('github_pat_' . str_repeat('A1_', 20)));
        self::assertFalse(GithubDispatcher::validToken('wc_abc'));
    }

    public function testCheckReturnsDefaultBranch(): void
    {
        $calls = [];
        $github = new GithubDispatcher(function (string $method, string $url, string $token, ?string $body) use (&$calls): array {
            $calls[] = "$method $url";

            return str_ends_with($url, '/repos/moi/releve') ? [200, '{"default_branch":"trunk"}'] : [200, '{}'];
        });
        $result = $github->check('moi/releve', 'releve.yml', 'github_pat_x');
        self::assertTrue($result['ok']);
        self::assertSame('trunk', $result['ref']);
        self::assertSame('GET https://api.github.com/repos/moi/releve/actions/workflows/releve.yml', $calls[1]);
    }

    public function testDispatchSendsRefAndExplainsErrors(): void
    {
        $sent = null;
        $ok = new GithubDispatcher(function (string $method, string $url, string $token, ?string $body) use (&$sent): array {
            $sent = [$method, $url, $token, $body];

            return [204, ''];
        });
        self::assertTrue($ok->dispatch('moi/releve', 'releve.yml', 'main', 'github_pat_x')['ok']);
        self::assertSame(['POST', 'https://api.github.com/repos/moi/releve/actions/workflows/releve.yml/dispatches', 'github_pat_x', '{"ref":"main"}'], $sent);

        $refused = new GithubDispatcher(fn (): array => [401, '']);
        $result = $refused->dispatch('moi/releve', 'releve.yml', 'main', 'github_pat_x');
        self::assertFalse($result['ok']);
        self::assertStringContainsString('expiré', $result['message']);
    }
}
