<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;

final class VaultCipher
{
    private const CIPHER = 'aes-256-gcm';
    private const PREFIX = 'v1:';
    private string $key;

    public function __construct(ParameterBagInterface $parameterBag)
    {
        $decoded = base64_decode((string) $parameterBag->get('appEncryptKey'), true);
        if (false === $decoded || 32 !== strlen($decoded)) {
            throw new \RuntimeException('APP_ENCRYPT_KEY doit être une clé base64 de 32 octets');
        }
        $this->key = $decoded;
    }

    public function encrypt(string $plaintext): string
    {
        $iv = random_bytes(12);
        $tag = '';
        $ciphertext = openssl_encrypt($plaintext, self::CIPHER, $this->key, OPENSSL_RAW_DATA, $iv, $tag, '', 16);
        if (false === $ciphertext) {
            throw new \RuntimeException('Chiffrement impossible');
        }

        return self::PREFIX.base64_encode($iv.$tag.$ciphertext);
    }

    public function decrypt(string $payload): string
    {
        if (!str_starts_with($payload, self::PREFIX)) {
            throw new \RuntimeException('Format de chiffré inconnu');
        }
        $raw = base64_decode(substr($payload, strlen(self::PREFIX)), true);
        if (false === $raw || strlen($raw) < 28) {
            throw new \RuntimeException('Chiffré corrompu');
        }
        $iv = substr($raw, 0, 12);
        $tag = substr($raw, 12, 16);
        $plaintext = openssl_decrypt(substr($raw, 28), self::CIPHER, $this->key, OPENSSL_RAW_DATA, $iv, $tag);
        if (false === $plaintext) {
            throw new \RuntimeException('Déchiffrement impossible');
        }

        return $plaintext;
    }
}
