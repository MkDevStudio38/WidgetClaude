<?php

declare(strict_types=1);

namespace App\Service;

/**
 * APK de l'application Android déposé sur le serveur par le workflow de déploiement :
 * widget-claude.apk et widget-claude.json (version, date de compilation, signée ou non).
 */
final class ApkStore
{
    public const FILE = 'widget-claude.apk';
    public const INFO = 'widget-claude.json';
    public const CONTENT_TYPE = 'application/vnd.android.package-archive';

    public function __construct(private readonly string $dir)
    {
    }

    /** Chemin de l'APK, ou null s'il n'a pas encore été déposé. */
    public function path(): ?string
    {
        $path = rtrim($this->dir, '/') . '/' . self::FILE;

        return is_file($path) ? $path : null;
    }

    /**
     * Informations affichées dans l'espace, ou null sans APK.
     *
     * @return array{version: string, date: ?string, signed: bool, size: int}|null
     */
    public function info(): ?array
    {
        $path = $this->path();
        if ($path === null) {
            return null;
        }
        $meta = json_decode((string) @file_get_contents(rtrim($this->dir, '/') . '/' . self::INFO), true);
        $meta = is_array($meta) ? $meta : [];

        return [
            'version' => is_string($meta['version'] ?? null) ? $meta['version'] : '',
            'date' => is_string($meta['date'] ?? null) ? $meta['date'] : null,
            'signed' => ($meta['signed'] ?? false) === true,
            'size' => (int) filesize($path),
        ];
    }
}
