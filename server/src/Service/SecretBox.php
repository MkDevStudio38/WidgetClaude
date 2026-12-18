<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Chiffrement des secrets gardés en base (jetons GitHub des relevés) en AES-256-GCM.
 * La clé est un fichier du serveur (storage/app/cle-secrets.key), créé au premier besoin
 * et jamais versionné ni écrasé par le déploiement. Sans ce fichier, les jetons sont illisibles.
 */
final class SecretBox
{
    private const CIPHER = 'aes-256-gcm';

    public function __construct(private readonly string $keyFile)
    {
    }

    public function encrypt(string $plain): string
    {
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, self::CIPHER, $this->key(), OPENSSL_RAW_DATA, $iv, $tag);
        if ($cipher === false) {
            throw new \RuntimeException('Chiffrement impossible.');
        }

        return 'v1:' . base64_encode($iv . $tag . $cipher);
    }

    /** Renvoie le texte clair, ou null si le secret est illisible (clé changée ou donnée abîmée). */
    public function decrypt(string $stored): ?string
    {
        if (!str_starts_with($stored, 'v1:')) {
            return null;
        }
        $raw = base64_decode(substr($stored, 3), true);
        if ($raw === false || strlen($raw) < 29) {
            return null;
        }
        $plain = openssl_decrypt(substr($raw, 28), self::CIPHER, $this->key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));

        return $plain === false ? null : $plain;
    }

    private function key(): string
    {
        if (!is_file($this->keyFile)) {
            $dir = dirname($this->keyFile);
            if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
                throw new \RuntimeException("Dossier de la clé introuvable : $dir");
            }
            $handle = @fopen($this->keyFile, 'x');
            if ($handle !== false) {
                fwrite($handle, bin2hex(random_bytes(32)));
                fclose($handle);
                @chmod($this->keyFile, 0600);
            }
        }
        $hex = trim((string) file_get_contents($this->keyFile));
        if (!preg_match('/^[0-9a-f]{64}$/', $hex)) {
            throw new \RuntimeException('Clé de chiffrement invalide : ' . $this->keyFile);
        }

        return (string) hex2bin($hex);
    }
}
