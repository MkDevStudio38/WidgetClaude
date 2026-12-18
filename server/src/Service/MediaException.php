<?php

declare(strict_types=1);

namespace App\Service;

/** Image refusée (format, taille…) : le message s'affiche tel quel à l'utilisateur. */
final class MediaException extends \RuntimeException
{
}
