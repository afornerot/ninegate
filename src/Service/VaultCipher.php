<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;

final class VaultCipher
{
    private const CIPHER = 'aes-256-gcm';

    /** @var array<string, string> version => clé binaire 32 octets */
    private array $keys = [];

    private string $activeVersion = 'v1';

    public function __construct(ParameterBagInterface $parameterBag)
    {
        $this->loadKeys($parameterBag);
    }

    public function encrypt(string $plaintext): string
    {
        return $this->encryptWith($plaintext, $this->activeVersion);
    }

    public function encryptWith(string $plaintext, string $version): string
    {
        $key = $this->keys[$version] ?? null;
        if (null === $key) {
            throw new \RuntimeException(sprintf('Version de clé inconnue : %s', $version));
        }

        $iv = random_bytes(12);
        $tag = '';
        $ciphertext = openssl_encrypt($plaintext, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag, '', 16);
        if (false === $ciphertext) {
            throw new \RuntimeException('Chiffrement impossible');
        }

        return $version.':'.base64_encode($iv.$tag.$ciphertext);
    }

    public function decrypt(string $payload): string
    {
        [$version, $raw] = $this->splitPayload($payload);

        $key = $this->keys[$version] ?? null;
        if (null === $key) {
            throw new \RuntimeException(sprintf('Version de clé inconnue : %s', $version));
        }

        $decoded = base64_decode($raw, true);
        if (false === $decoded || strlen($decoded) < 28) {
            throw new \RuntimeException('Chiffré corrompu');
        }
        $iv = substr($decoded, 0, 12);
        $tag = substr($decoded, 12, 16);
        $plaintext = openssl_decrypt(substr($decoded, 28), self::CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag);
        if (false === $plaintext) {
            throw new \RuntimeException('Déchiffrement impossible');
        }

        return $plaintext;
    }

    /**
     * Version de clé utilisée pour un chiffré donné.
     */
    public function versionOf(string $payload): string
    {
        [$version] = $this->splitPayload($payload);

        return $version;
    }

    /**
     * Indique si un chiffré doit être re-chiffré avec la version active.
     */
    public function needsRotation(string $payload): bool
    {
        return $this->versionOf($payload) !== $this->activeVersion;
    }

    public function getActiveVersion(): string
    {
        return $this->activeVersion;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function splitPayload(string $payload): array
    {
        if (!preg_match('/^(v\d+):(.+)$/s', $payload, $matches)) {
            throw new \RuntimeException('Format de chiffré inconnu');
        }

        return [$matches[1], $matches[2]];
    }

    private function loadKeys(ParameterBagInterface $parameterBag): void
    {
        $raw = (string) $parameterBag->get('appEncryptKeys');
        $active = (string) $parameterBag->get('appEncryptActiveKey');

        if ('' !== trim($raw)) {
            foreach (explode(',', $raw) as $entry) {
                $entry = trim($entry);
                if ('' === $entry) {
                    continue;
                }
                if (!str_contains($entry, ':')) {
                    throw new \RuntimeException('APP_ENCRYPT_KEYS doit contenir des paires version:clé');
                }
                [$version, $b64] = explode(':', $entry, 2);
                $version = trim($version);
                if (!preg_match('/^v\d+$/', $version)) {
                    throw new \RuntimeException(sprintf('Version de clé invalide : %s', $version));
                }
                $this->keys[$version] = $this->decodeKey($b64, $version);
            }
        }

        if ([] === $this->keys) {
            $this->keys['v1'] = $this->decodeKey((string) $parameterBag->get('appEncryptKey'), 'v1');
            $active = 'v1';
        }

        if ('' === $active) {
            $active = 'v1';
        }
        if (!isset($this->keys[$active])) {
            throw new \RuntimeException(sprintf('APP_ENCRYPT_ACTIVE_KEY référence une version absente du keyring : %s', $active));
        }

        $this->activeVersion = $active;
    }

    private function decodeKey(string $b64, string $version): string
    {
        $decoded = base64_decode(trim($b64), true);
        if (false === $decoded || 32 !== strlen($decoded)) {
            throw new \RuntimeException(sprintf('La clé de chiffrement %s doit être une clé base64 de 32 octets', $version));
        }

        return $decoded;
    }
}
