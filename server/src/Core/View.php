<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Rendu de gabarits PHP (dossier templates/). Chaque page est insérée dans un layout.
 * Dans un gabarit, toujours échapper les valeurs avec $e(...).
 */
final class View
{
    /** @param array<string, mixed> $shared variables disponibles dans tous les gabarits */
    public function __construct(
        private readonly string $directory,
        private array $shared = [],
    ) {
    }

    public static function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * URL d'un fichier de public/ suivie de sa date de modification (?v=…) :
     * après une mise à jour, les navigateurs et caches rechargent le fichier au lieu de garder l'ancien.
     */
    public static function asset(string $path): string
    {
        $file = dirname(__DIR__, 2) . '/public/' . ltrim($path, '/');
        $mtime = is_file($file) ? filemtime($file) : false;

        return $mtime !== false ? $path . '?v=' . $mtime : $path;
    }

    public function share(string $key, mixed $value): void
    {
        $this->shared[$key] = $value;
    }

    /** @param array<string, mixed> $data */
    public function render(string $template, array $data = [], ?string $layout = 'layout/main'): string
    {
        $content = $this->renderFile($template, $data);
        if ($layout === null) {
            return $content;
        }

        return $this->renderFile($layout, $data + ['content' => $content]);
    }

    /** @param array<string, mixed> $data */
    private function renderFile(string $template, array $data): string
    {
        if (!preg_match('#^[a-z0-9_/-]+$#', $template)) {
            throw new \InvalidArgumentException('Nom de gabarit invalide : ' . $template);
        }
        $file = $this->directory . '/' . $template . '.php';
        if (!is_file($file)) {
            throw new \RuntimeException('Gabarit introuvable : ' . $template);
        }

        $vars = $data + $this->shared + ['e' => [self::class, 'e'], 'asset' => [self::class, 'asset']];

        return (static function (string $__file, array $__vars): string {
            extract($__vars, EXTR_SKIP);
            ob_start();
            try {
                require $__file;
            } finally {
                $__output = (string) ob_get_clean();
            }

            return $__output;
        })($file, $vars);
    }
}
