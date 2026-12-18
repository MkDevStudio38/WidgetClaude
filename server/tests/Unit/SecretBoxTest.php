<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Service\SecretBox;
use PHPUnit\Framework\TestCase;

final class SecretBoxTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/secretbox-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        @unlink($this->dir . '/cle.key');
        @rmdir($this->dir);
    }

    public function testRoundTripAndKeyCreatedOnce(): void
    {
        $box = new SecretBox($this->dir . '/cle.key');
        $stored = $box->encrypt('github_pat_secret');
        self::assertStringNotContainsString('secret', $stored);
        self::assertSame(0600, fileperms($this->dir . '/cle.key') & 0777);
        self::assertSame('github_pat_secret', (new SecretBox($this->dir . '/cle.key'))->decrypt($stored));
        self::assertNotSame($stored, $box->encrypt('github_pat_secret'));
    }

    public function testTamperedOrForeignDataIsRejected(): void
    {
        $box = new SecretBox($this->dir . '/cle.key');
        $stored = $box->encrypt('abc');
        $raw = base64_decode(substr($stored, 3));
        $raw[strlen($raw) - 1] = chr(ord($raw[strlen($raw) - 1]) ^ 1);
        self::assertNull($box->decrypt('v1:' . base64_encode($raw)));
        self::assertNull($box->decrypt('n/importe/quoi'));

        unlink($this->dir . '/cle.key');
        self::assertNull((new SecretBox($this->dir . '/cle.key'))->decrypt($stored));
    }
}
