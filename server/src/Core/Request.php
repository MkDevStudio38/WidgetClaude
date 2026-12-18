<?php

declare(strict_types=1);

namespace App\Core;

final class Request
{
    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $post
     * @param array<string, mixed> $server
     * @param array<string, mixed> $cookies
     * @param array<string, mixed> $files fichiers envoyés ($_FILES)
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        private readonly array $query = [],
        private readonly array $post = [],
        private readonly array $server = [],
        private readonly ?string $rawBody = null,
        private readonly array $cookies = [],
        private readonly array $files = [],
    ) {
    }

    public static function fromGlobals(): self
    {
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $path = (string) (parse_url($uri, PHP_URL_PATH) ?? '/');
        $path = '/' . trim(rawurldecode($path), '/');

        return new self(
            strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')),
            $path,
            $_GET,
            $_POST,
            $_SERVER,
            (string) file_get_contents('php://input'),
            $_COOKIE,
            $_FILES,
        );
    }

    public function query(string $key, ?string $default = null): ?string
    {
        $value = $this->query[$key] ?? $default;

        return is_string($value) ? $value : $default;
    }

    /**
     * Liste de valeurs d'URL (paramètre « cle[]=a&cle[]=b ») : seules les valeurs texte sont gardées.
     *
     * @return list<string>
     */
    public function queryList(string $key): array
    {
        $value = $this->query[$key] ?? [];
        if (!is_array($value)) {
            return [];
        }

        return array_values(array_filter($value, 'is_string'));
    }

    public function input(string $key, ?string $default = null): ?string
    {
        $value = $this->post[$key] ?? $default;

        return is_string($value) ? $value : $default;
    }

    /**
     * Liste envoyée par un formulaire (ex. ids[]=1&ids[]=2).
     *
     * @return list<string>
     */
    public function inputList(string $key): array
    {
        $value = $this->post[$key] ?? [];
        if (!is_array($value)) {
            return [];
        }

        return array_values(array_filter($value, 'is_string'));
    }

    /**
     * Fichier envoyé par un formulaire (enctype multipart), ou null si aucun fichier n'a été choisi.
     *
     * @return array{tmp_name: string, name: string, size: int, error: int}|null
     */
    public function file(string $key): ?array
    {
        $file = $this->files[$key] ?? null;
        if (!is_array($file) || !is_string($file['tmp_name'] ?? null) || !is_int($file['error'] ?? null)) {
            return null;
        }
        if ($file['error'] === UPLOAD_ERR_NO_FILE) {
            return null;
        }

        return [
            'tmp_name' => $file['tmp_name'],
            'name' => (string) ($file['name'] ?? ''),
            'size' => (int) ($file['size'] ?? 0),
            'error' => $file['error'],
        ];
    }

    public function cookie(string $name): ?string
    {
        $value = $this->cookies[$name] ?? null;

        return is_string($value) ? $value : null;
    }

    public function rawBody(): string
    {
        return $this->rawBody ?? '';
    }

    /** En-tête HTTP, ex. header('X-GitHub-Event'). */
    public function header(string $name): ?string
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        // Certains serveurs (Apache en CGI/FastCGI) ne transmettent Authorization qu'après une réécriture.
        $value = $this->server[$key] ?? $this->server['REDIRECT_' . $key] ?? null;

        return is_string($value) ? $value : null;
    }

    public function ip(): string
    {
        return (string) ($this->server['REMOTE_ADDR'] ?? '0.0.0.0');
    }

    public function isSecure(): bool
    {
        $https = $this->server['HTTPS'] ?? '';
        $proto = $this->server['HTTP_X_FORWARDED_PROTO'] ?? '';

        return ($https !== '' && $https !== 'off') || $proto === 'https';
    }
}
