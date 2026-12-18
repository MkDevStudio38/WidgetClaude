<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Écrit les emails dans un fichier au lieu de les envoyer (développement et tests).
 */
final class LogMailer implements Mailer
{
    /** @var list<array{to: string, subject: string, body: string}> */
    public array $sent = [];

    public function __construct(private readonly ?string $logFile = null)
    {
    }

    public function send(string $to, string $subject, string $textBody): void
    {
        $this->sent[] = ['to' => $to, 'subject' => $subject, 'body' => $textBody];

        if ($this->logFile !== null) {
            $entry = sprintf("[%s] À : %s\nObjet : %s\n\n%s\n%s\n", gmdate('c'), $to, $subject, $textBody, str_repeat('-', 60));
            file_put_contents($this->logFile, $entry, FILE_APPEND | LOCK_EX);
        }
    }
}
