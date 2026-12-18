<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Config;
use App\Core\Database;
use App\Core\Migrator;
use App\Repository\GithubReleveRepository;
use App\Repository\UserRepository;
use App\Service\GithubDispatcher;
use App\Service\ReleveLauncher;
use App\Service\SecretBox;
use PHPUnit\Framework\TestCase;

/**
 * Relevés programmés lancés par le site, sur une vraie base MySQL (variables TEST_DB_*), ignoré sans base.
 */
final class ReleveTest extends TestCase
{
    private Database $db;
    private string $keyFile;

    protected function setUp(): void
    {
        $host = getenv('TEST_DB_HOST');
        if ($host === false || $host === '') {
            self::markTestSkipped('Base de test absente (TEST_DB_HOST).');
        }
        $this->db = Database::fromConfig(new Config([
            'DB_HOST' => $host,
            'DB_PORT' => (string) (getenv('TEST_DB_PORT') ?: '3306'),
            'DB_NAME' => (string) (getenv('TEST_DB_NAME') ?: 'widgetclaude_test'),
            'DB_USER' => (string) (getenv('TEST_DB_USER') ?: 'widgetclaude'),
            'DB_PASSWORD' => (string) (getenv('TEST_DB_PASSWORD') ?: 'widgetclaude'),
        ]));
        $this->db->pdo()->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($this->db->fetchAll('SHOW TABLES') as $row) {
            $this->db->pdo()->exec('DROP TABLE `' . array_values($row)[0] . '`');
        }
        $this->db->pdo()->exec('SET FOREIGN_KEY_CHECKS = 1');
        (new Migrator($this->db, dirname(__DIR__, 2) . '/migrations'))->migrate();
        $this->keyFile = sys_get_temp_dir() . '/releve-test-' . bin2hex(random_bytes(4)) . '.key';
    }

    protected function tearDown(): void
    {
        @unlink($this->keyFile);
    }

    public function testLaunchDueRunsEachReleveOnceThenWaits(): void
    {
        $users = new UserRepository($this->db);
        $alice = $users->create('alice@test.fr', 'Alice', 'x');
        $bob = $users->create('bob@test.fr', 'Bob', 'x');
        $releves = new GithubReleveRepository($this->db);
        $box = new SecretBox($this->keyFile);
        $releves->save($alice, 'alice/releve', 'releve.yml', 'main', $box->encrypt('github_pat_alice'), '…lice');
        $releves->save($bob, 'bob/releve', 'releve.yml', 'main', $box->encrypt('github_pat_bob'), '…_bob');

        $tokens = [];
        $github = new GithubDispatcher(function (string $method, string $url, string $token) use (&$tokens): array {
            $tokens[] = $token;

            return [$token === 'github_pat_bob' ? 403 : 204, ''];
        });
        $launcher = new ReleveLauncher($releves, $box, $github);

        self::assertSame(['launched' => 1, 'failed' => 1], $launcher->launchDue());
        self::assertSame(['github_pat_alice', 'github_pat_bob'], $tokens);
        self::assertSame(['launched' => 0, 'failed' => 0], $launcher->launchDue());

        $bobRow = $releves->forUser($bob)[0];
        self::assertNull($bobRow['last_ok_at']);
        self::assertStringContainsString('Actions', (string) $bobRow['last_status']);
        self::assertNotNull($releves->forUser($alice)[0]['last_ok_at']);
        self::assertNull($releves->find($alice, (int) $bobRow['id']));
    }
}
