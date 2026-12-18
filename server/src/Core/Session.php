<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Accès à la session PHP. Le stockage est injectable pour pouvoir tester sans session réelle.
 */
final class Session
{
    /** @var array<string, mixed> */
    private array $data;

    /** @param array<string, mixed>|null $storage référence vers $_SESSION, ou tableau de test */
    public function __construct(?array &$storage = null)
    {
        if ($storage === null) {
            $storage = [];
        }
        $this->data = &$storage;
    }

    public static function start(bool $secure): self
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_name('widgetclaude_session');
            session_set_cookie_params([
                'lifetime' => 0,
                'path' => '/',
                'secure' => $secure,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            ini_set('session.use_strict_mode', '1');
            session_start();
        }

        return new self($_SESSION);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->data[$key] ?? $default;
    }

    public function set(string $key, mixed $value): void
    {
        $this->data[$key] = $value;
    }

    public function remove(string $key): void
    {
        unset($this->data[$key]);
    }

    /** Lit puis efface une valeur (messages « flash » affichés une seule fois). */
    public function pull(string $key, mixed $default = null): mixed
    {
        $value = $this->get($key, $default);
        $this->remove($key);

        return $value;
    }

    public function flash(string $type, string $message): void
    {
        $messages = $this->get('_flash', []);
        $messages[] = ['type' => $type, 'message' => $message];
        $this->set('_flash', $messages);
    }

    /** Change l'identifiant de session (à faire à chaque connexion ou déconnexion). */
    public function regenerate(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    public function clear(): void
    {
        foreach (array_keys($this->data) as $key) {
            unset($this->data[$key]);
        }
    }
}
