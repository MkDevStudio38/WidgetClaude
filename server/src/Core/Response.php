<?php

declare(strict_types=1);

namespace App\Core;

final class Response
{
    /**
     * @param array<string, string> $headers
     * @param list<array{name: string, value: string, expires: int, secure: bool}> $cookies
     */
    public function __construct(
        public readonly string $body = '',
        public readonly int $status = 200,
        public readonly array $headers = [],
        public readonly array $cookies = [],
        public readonly ?string $file = null,
    ) {
    }

    /** Copie de la réponse avec un cookie en plus (expires = 0 : cookie de session ; passé : suppression). */
    public function withCookie(string $name, string $value, int $expires, bool $secure): self
    {
        $cookies = $this->cookies;
        $cookies[] = ['name' => $name, 'value' => $value, 'expires' => $expires, 'secure' => $secure];

        return new self($this->body, $this->status, $this->headers, $cookies, $this->file);
    }

    public static function html(string $body, int $status = 200): self
    {
        return new self($body, $status, ['Content-Type' => 'text/html; charset=utf-8']);
    }

    /** @param array<mixed> $data */
    public static function json(array $data, int $status = 200): self
    {
        return new self(
            (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            $status,
            ['Content-Type' => 'application/json; charset=utf-8'],
        );
    }

    /** Fichier envoyé par morceaux (sans le charger en mémoire), proposé au téléchargement sous downloadName. */
    public static function file(string $path, string $contentType, string $downloadName): self
    {
        return new self('', 200, [
            'Content-Type' => $contentType,
            'Content-Length' => (string) filesize($path),
            'Content-Disposition' => 'attachment; filename="' . $downloadName . '"',
            'Cache-Control' => 'private, no-cache',
        ], [], $path);
    }

    public static function redirect(string $location, int $status = 303): self
    {
        return new self('', $status, ['Location' => $location]);
    }

    public function send(): void
    {
        http_response_code($this->status);
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: same-origin');
        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value);
        }
        foreach ($this->cookies as $cookie) {
            setcookie($cookie['name'], $cookie['value'], [
                'expires' => $cookie['expires'],
                'path' => '/',
                'secure' => $cookie['secure'],
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        if ($this->file !== null) {
            readfile($this->file);

            return;
        }
        echo $this->body;
    }
}
