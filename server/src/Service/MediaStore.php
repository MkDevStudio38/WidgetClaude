<?php

declare(strict_types=1);

namespace App\Service;

use App\Core\Response;

/**
 * Images envoyées depuis l'administration : logo et favicon du site.
 * Rangées dans storage/uploads/ (hors du dossier public) et servies par l'application.
 * Le contenu du fichier est vérifié (vraie image d'un format accepté), jamais seulement son nom.
 */
final class MediaStore
{
    public const KIND_LOGO = 'logo';
    public const KIND_FAVICON = 'favicon';

    /** Type MIME détecté => extension, par sorte d'image. SVG refusé (il peut contenir du script). */
    private const FORMATS = [
        self::KIND_LOGO => ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'],
        self::KIND_FAVICON => ['image/png' => 'png', 'image/vnd.microsoft.icon' => 'ico', 'image/x-icon' => 'ico'],
    ];

    /** Taille maximale en octets. */
    private const MAX_BYTES = [
        self::KIND_LOGO => 1024 * 1024,
        self::KIND_FAVICON => 512 * 1024,
    ];

    private const CONTENT_TYPES = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'ico' => 'image/x-icon'];

    public function __construct(private readonly string $directory)
    {
    }

    /**
     * Enregistre le fichier envoyé et renvoie son nom.
     *
     * @param array{tmp_name: string, name: string, size: int, error: int} $file
     * @throws MediaException message à afficher à l'utilisateur
     */
    public function store(array $file, string $kind): string
    {
        $formats = self::FORMATS[$kind] ?? throw new \InvalidArgumentException($kind);
        $max = self::MAX_BYTES[$kind];
        $maxLabel = $max >= 1024 * 1024 ? ($max / 1024 / 1024) . ' Mo' : ($max / 1024) . ' Ko';
        $accepted = implode(', ', array_unique(array_map('strtoupper', array_values($formats))));

        if (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            throw new MediaException("L'image est trop lourde : $maxLabel au maximum.");
        }
        if ($file['error'] !== UPLOAD_ERR_OK || !is_file($file['tmp_name'])) {
            throw new MediaException("L'image n'a pas pu être envoyée. Réessaie.");
        }
        $size = (int) filesize($file['tmp_name']);
        if ($size === 0 || $size > $max) {
            throw new MediaException($size === 0 ? "Le fichier est vide." : "L'image est trop lourde : $maxLabel au maximum.");
        }

        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        $extension = $formats[$mime] ?? null;
        if ($extension === null) {
            throw new MediaException("Ce format n'est pas accepté. Formats possibles : $accepted.");
        }
        if ($extension !== 'ico' && @getimagesize($file['tmp_name']) === false) {
            throw new MediaException("Ce fichier n'est pas une image valide.");
        }

        if (!is_dir($this->directory) && !mkdir($this->directory, 0755, true) && !is_dir($this->directory)) {
            throw new \RuntimeException('Dossier des images impossible à créer : ' . $this->directory);
        }
        $name = $kind . '-' . bin2hex(random_bytes(12)) . '.' . $extension;
        if (!copy($file['tmp_name'], $this->directory . '/' . $name)) {
            throw new \RuntimeException("Impossible d'enregistrer l'image dans " . $this->directory);
        }
        @unlink($file['tmp_name']);

        return $name;
    }

    public function delete(?string $name): void
    {
        $path = $name !== null ? $this->path($name) : null;
        if ($path !== null) {
            @unlink($path);
        }
    }

    /** Chemin du fichier, ou null si le nom n'est pas valide ou si le fichier n'existe pas. */
    public function path(string $name): ?string
    {
        if (!preg_match('/^(logo|favicon)-[a-f0-9]{24}\.(jpg|png|webp|ico)$/', $name)) {
            return null;
        }
        $path = $this->directory . '/' . $name;

        return is_file($path) ? $path : null;
    }

    /** Réponse HTTP qui sert l'image (mise en cache longue : le nom change à chaque envoi). */
    public function response(string $name, bool $private): Response
    {
        $path = $this->path($name);
        if ($path === null) {
            return new Response('Image introuvable.', 404, ['Content-Type' => 'text/plain; charset=utf-8']);
        }
        $extension = pathinfo($name, PATHINFO_EXTENSION);

        return new Response((string) file_get_contents($path), 200, [
            'Content-Type' => self::CONTENT_TYPES[$extension],
            'Cache-Control' => ($private ? 'private' : 'public') . ', max-age=31536000, immutable',
        ]);
    }
}
