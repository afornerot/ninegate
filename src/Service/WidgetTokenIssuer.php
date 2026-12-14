<?php

namespace App\Service;

use Firebase\JWT\JWT;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;

/**
 * Émet une assertion JWT RS256 identifiant l'utilisateur courant pour une
 * application externe (handoff d'identité serveur-à-serveur).
 *
 * Le jeton est signé avec la clé privée de Ninegate ; les applications
 * consommatrices ne détiennent que la clé publique et ne peuvent pas signer.
 * Il est court (exp ~60 s), porte une audience (`aud`) et un identifiant
 * unique (`jti`) permettant à l'app d'empêcher le rejeu.
 */
class WidgetTokenIssuer
{
    public function __construct(
        private ParameterBagInterface $params,
    ) {
    }

    /**
     * @param array{id:int|string, username?:?string, email?:?string, displayName?:?string, roles?:array<int,string>} $user
     */
    public function issue(array $user, string $audience, int $ttl = 60): string
    {
        $now = time();

        $payload = [
            'iss' => $this->getIssuer(),
            'aud' => $audience,
            'sub' => (string) ($user['id'] ?? ''),
            'username' => $user['username'] ?? null,
            'email' => $user['email'] ?? null,
            'displayName' => $user['displayName'] ?? null,
            'roles' => array_values($user['roles'] ?? []),
            'iat' => $now,
            'exp' => $now + $ttl,
            'jti' => bin2hex(random_bytes(16)),
        ];

        return JWT::encode($payload, $this->getPrivateKey(), 'RS256');
    }

    private function getIssuer(): string
    {
        $issuer = (string) $this->params->get('widgetAuthIssuer');

        return '' !== $issuer ? $issuer : 'ninegate';
    }

    private function getPrivateKey(): string
    {
        $path = (string) $this->params->get('widgetAuthPrivateKey');
        if ('' === $path) {
            $path = $this->params->get('kernel.project_dir').'/config/jwt/private.pem';
        }

        if (!is_file($path) || !is_readable($path)) {
            throw new \RuntimeException(sprintf('Clé privée du handoff widget introuvable : %s', $path));
        }

        $key = file_get_contents($path);
        if (false === $key || '' === $key) {
            throw new \RuntimeException(sprintf('Clé privée du handoff widget illisible : %s', $path));
        }

        return $key;
    }
}
