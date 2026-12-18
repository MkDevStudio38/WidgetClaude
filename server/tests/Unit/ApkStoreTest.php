<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Response;
use App\Service\ApkStore;
use PHPUnit\Framework\TestCase;

final class ApkStoreTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/apk-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . '/*') ?: []);
        rmdir($this->dir);
    }

    public function testWithoutApk(): void
    {
        $store = new ApkStore($this->dir);
        self::assertNull($store->path());
        self::assertNull($store->info());
    }

    public function testInfoAndDownload(): void
    {
        file_put_contents($this->dir . '/widget-claude.apk', str_repeat('x', 2048));
        file_put_contents($this->dir . '/widget-claude.json', '{"version":"0.1.0","date":"2026-12-18T08:30:00Z","signed":false}');
        $store = new ApkStore($this->dir);

        self::assertSame(['version' => '0.1.0', 'date' => '2026-12-18T08:30:00Z', 'signed' => false, 'size' => 2048], $store->info());

        $response = Response::file((string) $store->path(), ApkStore::CONTENT_TYPE, ApkStore::FILE);
        self::assertSame('application/vnd.android.package-archive', $response->headers['Content-Type']);
        self::assertSame('2048', $response->headers['Content-Length']);
        self::assertStringContainsString('widget-claude.apk', $response->headers['Content-Disposition']);
        self::assertSame((string) $store->path(), $response->file);
    }

    public function testMissingMetadata(): void
    {
        file_put_contents($this->dir . '/widget-claude.apk', 'x');
        $info = (new ApkStore($this->dir))->info();
        self::assertSame('', $info['version'] ?? null);
        self::assertFalse($info['signed'] ?? true);
    }
}
