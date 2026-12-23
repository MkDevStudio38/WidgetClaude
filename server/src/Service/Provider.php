<?php

declare(strict_types=1);

namespace App\Service;

/**
 * IA suivies. Pour en ajouter une : une ligne ici et un script qui envoie ses chiffres.
 * L'application Android reçoit le nom par l'API et n'a pas besoin d'être mise à jour.
 */
enum Provider: string
{
    case Claude = 'claude';
    case ChatGpt = 'chatgpt';

    public function label(): string
    {
        return match ($this) {
            self::Claude => 'Claude',
            self::ChatGpt => 'ChatGPT',
        };
    }
}
