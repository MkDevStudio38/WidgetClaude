<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\App;
use App\Core\Config;
use App\Core\Database;
use App\Core\Migrator;
use App\Core\Request;
use App\Core\Session;
use App\Repository\ApiTokenRepository;
use App\Repository\UserRepository;
use App\Service\LogMailer;
use PHPUnit\Framework\TestCase;

/**
 * Parcours complet de l'API sur une vraie base MySQL (variables TEST_DB_*), ignoré sans base.
 */
final class ApiTest extends TestCase
{
    private Database $db;
    private App $app;

    protected function setUp(): void
    {
        $host = getenv('TEST_DB_HOST');
        if ($host === false || $host === '') {
            self::markTestSkipped('Base de test absente (TEST_DB_HOST).');
        }
        $config = new Config([
            'DB_HOST' => $host,
            'DB_PORT' => (string) (getenv('TEST_DB_PORT') ?: '3306'),
            'DB_NAME' => (string) (getenv('TEST_DB_NAME') ?: 'widgetclaude_test'),
            'DB_USER' => (string) (getenv('TEST_DB_USER') ?: 'widgetclaude'),
            'DB_PASSWORD' => (string) (getenv('TEST_DB_PASSWORD') ?: 'widgetclaude'),
            'APP_URL' => 'https://widget.test',
        ]);
        $this->db = Database::fromConfig($config);
        $this->db->pdo()->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($this->db->fetchAll('SHOW TABLES') as $row) {
            $this->db->pdo()->exec('DROP TABLE `' . array_values($row)[0] . '`');
        }
        $this->db->pdo()->exec('SET FOREIGN_KEY_CHECKS = 1');
        (new Migrator($this->db, dirname(__DIR__, 2) . '/migrations'))->migrate();

        $this->app = new App($config, $this->db, new Session(), new LogMailer(), dirname(__DIR__, 2));
    }

    private function token(string $email): string
    {
        $users = new UserRepository($this->db);
        $id = $users->create($email, 'Test', password_hash('motdepasse-test', PASSWORD_DEFAULT));

        return (new ApiTokenRepository($this->db))->create($id, 'PC');
    }

    /** @return array<mixed> */
    private function call(string $method, string $token, ?array $body = null, int $expected = 200, array $query = []): array
    {
        $request = new Request($method, '/api/v1/usage', $query, [], ['HTTP_AUTHORIZATION' => 'Bearer ' . $token], $body === null ? null : (string) json_encode($body));
        $response = $this->app->handle($request);
        self::assertSame($expected, $response->status, $response->body);

        return json_decode($response->body, true, 512, JSON_THROW_ON_ERROR);
    }

    public function testPushThenRead(): void
    {
        $token = $this->token('a@test.fr');
        $resets = time() + 3600;
        $this->call('POST', $token, ['profile' => 'Perso', 'rate_limits' => ['five_hour' => ['used_percentage' => 12.5, 'resets_at' => $resets]]]);
        $this->call('POST', $token, ['profile' => 'Perso', 'rate_limits' => ['five_hour' => ['used_percentage' => 30, 'resets_at' => $resets], 'seven_day' => ['used_percentage' => 50]]]);
        $this->call('POST', $token, ['profile' => 'Pro', 'rate_limits' => ['seven_day' => ['used_percentage' => 5]]]);

        $data = $this->call('GET', $token);
        self::assertCount(2, $data['profiles']);
        self::assertSame('Perso', $data['profiles'][0]['profile']);
        self::assertEquals(30, $data['profiles'][0]['five_hour']['used_percentage']);
        self::assertSame($resets, $data['profiles'][0]['five_hour']['resets_at']);
        self::assertEquals(50, $data['profiles'][0]['seven_day']['used_percentage']);
        self::assertNull($data['profiles'][1]['five_hour']['used_percentage']);
    }

    public function testProvidersAreSeparateAndOldAppsOnlySeeClaude(): void
    {
        $token = $this->token('ia@test.fr');
        $this->call('POST', $token, ['provider' => 'chatgpt', 'rate_limits' => ['seven_day' => ['used_percentage' => 60]]]);
        $this->call('POST', $token, ['rate_limits' => ['five_hour' => ['used_percentage' => 20]]]);

        $all = $this->call('GET', $token, query: ['providers' => 'all'])['profiles'];
        self::assertSame(['claude', 'chatgpt'], array_column($all, 'provider'));
        self::assertSame(['Claude', 'ChatGPT'], array_column($all, 'provider_label'));
        self::assertSame(['Principal', 'Principal'], array_column($all, 'profile'));
        self::assertEquals(60, $all[1]['seven_day']['used_percentage']);

        self::assertSame(['claude'], array_column($this->call('GET', $token)['profiles'], 'provider'));
    }

    public function testMigrationKeepsExistingRowsAsClaude(): void
    {
        $token = $this->token('ancien@test.fr');
        $this->call('POST', $token, ['profile' => 'Perso', 'rate_limits' => ['five_hour' => ['used_percentage' => 42]]]);
        // Retour au schéma précédent, puis nouvelle application de la migration.
        $this->db->pdo()->exec('ALTER TABLE usage_snapshots DROP PRIMARY KEY, DROP COLUMN provider, ADD PRIMARY KEY (user_id, profile)');
        $this->db->run('DELETE FROM schema_migrations WHERE name = ?', ['003_plusieurs_ia']);
        self::assertSame(['003_plusieurs_ia'], (new Migrator($this->db, dirname(__DIR__, 2) . '/migrations'))->migrate());

        $profiles = $this->call('GET', $token)['profiles'];
        self::assertSame('claude', $profiles[0]['provider']);
        self::assertEquals(42, $profiles[0]['five_hour']['used_percentage']);
    }

    public function testAccountsAreIsolated(): void
    {
        $alice = $this->token('alice@test.fr');
        $bob = $this->token('bob@test.fr');
        $this->call('POST', $alice, ['rate_limits' => ['five_hour' => ['used_percentage' => 99]]]);

        self::assertSame([], $this->call('GET', $bob)['profiles']);
        self::assertCount(1, $this->call('GET', $alice)['profiles']);
    }

    public function testRejectsBadTokenAndBadPayload(): void
    {
        $this->call('GET', 'wc_' . str_repeat('0', 48), null, 401);
        $token = $this->token('c@test.fr');
        $this->call('POST', $token, ['profile' => 'x'], 422);
    }
}
