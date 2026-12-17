<?php

declare(strict_types=1);

namespace App\Service;

interface Mailer
{
    public function send(string $to, string $subject, string $textBody): void;
}
