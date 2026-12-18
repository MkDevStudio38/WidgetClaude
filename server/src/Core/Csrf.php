<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Jeton anti-CSRF lié à la session, à placer dans chaque formulaire (champ _csrf).
 */
final class Csrf
{
    private const KEY = '_csrf_token';

    public function __construct(private readonly Session $session)
    {
    }

    public function token(): string
    {
        $token = $this->session->get(self::KEY);
        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            $this->session->set(self::KEY, $token);
        }

        return $token;
    }

    public function isValid(?string $submitted): bool
    {
        $token = $this->session->get(self::KEY);

        return is_string($token) && $token !== '' && is_string($submitted) && hash_equals($token, $submitted);
    }

    public function field(): string
    {
        return '<input type="hidden" name="_csrf" value="' . View::e($this->token()) . '">';
    }
}
