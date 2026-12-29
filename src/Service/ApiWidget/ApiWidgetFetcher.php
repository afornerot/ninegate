<?php

namespace App\Service\ApiWidget;

use App\Entity\ApiWidgetConfig;
use App\Entity\User;
use App\Service\VaultCipher;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Exécute l'appel HTTP d'un widget API via Symfony HttpClient derrière un
 * proxy durci : auth, templates, timeout, taille de réponse, SSRF.
 */
class ApiWidgetFetcher
{
    public const MAX_RESPONSE_BYTES = 1048576; // 1 MiB
    private const TIMEOUT = 5.0;
    private const MAX_CONNECT_DURATION = 3.0;
    private const MAX_DURATION = 8.0;

    public function __construct(
        private HttpClientInterface $httpClient,
        private SsrfGuard $ssrfGuard,
        private TemplateRenderer $templateRenderer,
        private ApiWidgetMappingHelper $mappingHelper,
        private VaultCipher $vaultCipher,
    ) {
    }

    /**
     * @return array{ok: true, status: int, body: string, contentType: string, durationMs: int}
     *                                                                                          |array{ok: false, code: string, message: string, status: int|null}
     */
    public function fetch(ApiWidgetConfig $config, User $user, array $extra = [], ?string $userSecret = null): array
    {
        $started = microtime(true);
        $url = trim($config->getUrl());
        if ('' === $url) {
            return $this->error('missing_url', 'Aucune URL configurée.');
        }

        try {
            $target = $this->ssrfGuard->check($url);
        } catch (SsrfException $e) {
            return $this->error('ssrf_blocked', $e->getMessage());
        }

        $method = in_array($config->getMethod(), ApiWidgetConfig::METHODS, true) ? $config->getMethod() : 'GET';

        try {
            $headers = $this->buildHeaders($config, $user, $extra);
            $params = $this->templateRenderer->renderArray($config->getParamsTemplate(), $user, $extra);
            $body = $this->templateRenderer->renderArray($config->getBodyTemplate(), $user, $extra);

            $options = [
                'headers' => $headers,
                'timeout' => self::TIMEOUT,
                'max_connect_duration' => self::MAX_CONNECT_DURATION,
                'max_duration' => self::MAX_DURATION,
                'max_redirects' => 0,
            ];
            if (null !== $target['ip']) {
                $options['resolve'] = [$target['host'] => $target['ip']];
            }

            $options = $this->applyAuth($config, $options, $params, $userSecret);

            if ([] !== $params) {
                $options['query'] = $params;
            }

            if ('POST' === $method) {
                if ('form' === $config->getBodyFormat()) {
                    $options['body'] = $body;
                } else {
                    $options['json'] = $body;
                }
            }

            $response = $this->httpClient->request($method, $url, $options);
            $status = $response->getStatusCode();
        } catch (TransportExceptionInterface $e) {
            return $this->error('transport_error', 'Service distant injoignable ou expiré.');
        } catch (\InvalidArgumentException $e) {
            return $this->error('invalid_config', $e->getMessage());
        } catch (\Throwable $e) {
            return $this->error('proxy_error', 'Erreur lors de l\'appel au service distant.');
        }

        try {
            $contentType = (string) ($response->getHeaders(false)['content-type'][0] ?? '');

            $declaredLength = $response->getHeaders(false)['content-length'][0] ?? null;
            if (null !== $declaredLength && (int) $declaredLength > self::MAX_RESPONSE_BYTES) {
                $response->cancel();

                return $this->error('response_too_large', 'Réponse trop volumineuse.', $status);
            }

            $bodyText = '';
            foreach ($this->httpClient->stream($response) as $chunk) {
                $bodyText .= $chunk->getContent();
                if (strlen($bodyText) > self::MAX_RESPONSE_BYTES) {
                    $response->cancel();

                    return $this->error('response_too_large', 'Réponse trop volumineuse.', $status);
                }
            }
        } catch (TransportExceptionInterface $e) {
            $response->cancel();

            return $this->error('timeout', 'Délai d\'attente dépassé.', null);
        } catch (\Throwable) {
            $response->cancel();

            return $this->error('transport_error', 'Lecture de la réponse impossible.', $status);
        }

        if ($status >= 400) {
            return match (true) {
                401 === $status || 403 === $status => $this->error('auth_error', 'Authentification refusée par le service distant.', $status),
                404 === $status => $this->error('not_found', 'Ressource distante introuvable.', $status),
                default => $this->error('http_error', sprintf('Le service distant a répondu HTTP %d.', $status), $status),
            };
        }

        return [
            'ok' => true,
            'status' => $status,
            'body' => $bodyText,
            'contentType' => $contentType,
            'durationMs' => (int) round((microtime(true) - $started) * 1000),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function buildHeaders(ApiWidgetConfig $config, User $user, array $extra): array
    {
        $headers = ['Accept' => 'application/json, text/plain;q=0.9, */*;q=0.5'];
        $rendered = $this->templateRenderer->renderArray($config->getHeadersTemplate(), $user, $extra);

        foreach ($rendered as $name => $value) {
            $name = trim((string) $name);
            if ('' === $name || $this->mappingHelper->isForbiddenHeader($name)) {
                continue;
            }
            if (!preg_match('/^[A-Za-z0-9!#$%&\'*+.^_`|~-]+$/', $name)) {
                continue;
            }
            if (is_array($value)) {
                continue;
            }
            $headers[$name] = $this->templateRenderer->assertSafeHeaderValue((string) $value);
        }

        return $headers;
    }

    /**
     * @param array<string, mixed> $options
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    private function applyAuth(ApiWidgetConfig $config, array $options, array &$params, ?string $userSecret = null): array
    {
        $authType = $config->getAuthType();
        if ('none' === $authType) {
            return $options;
        }

        if ($config->usesSharedSecret()) {
            $secret = $this->decryptSecret($config);
        } else {
            $secret = (null !== $userSecret && '' !== $userSecret) ? $userSecret : null;
            if (null === $secret) {
                throw new \InvalidArgumentException('Secret utilisateur requis pour ce widget.');
            }
        }

        switch ($authType) {
            case 'bearer':
                if (null === $secret) {
                    throw new \InvalidArgumentException('Secret Bearer manquant.');
                }
                $options['headers']['Authorization'] = $this->templateRenderer->assertSafeHeaderValue('Bearer '.$secret);
                break;

            case 'api_key_header':
                if (null === $secret || '' === trim((string) $config->getAuthName())) {
                    throw new \InvalidArgumentException('Nom ou valeur de clé API manquant.');
                }
                $options['headers'][$config->getAuthName()] = $this->templateRenderer->assertSafeHeaderValue($secret);
                break;

            case 'api_key_query':
                if (null === $secret || '' === trim((string) $config->getAuthName())) {
                    throw new \InvalidArgumentException('Nom ou valeur de clé API manquant.');
                }
                $params[$config->getAuthName()] = $secret;
                break;

            case 'basic':
                if (null === $secret) {
                    throw new \InvalidArgumentException('Mot de passe Basic manquant.');
                }
                $options['auth_basic'] = [(string) $config->getAuthUsername(), $secret];
                break;
        }

        return $options;
    }

    private function decryptSecret(ApiWidgetConfig $config): ?string
    {
        $cipher = $config->getSecretEncrypted();
        if (null === $cipher || '' === $cipher) {
            return null;
        }

        return $this->vaultCipher->decrypt($cipher);
    }

    /**
     * @return array{ok: false, code: string, message: string, status: int|null}
     */
    private function error(string $code, string $message, ?int $status = null): array
    {
        return ['ok' => false, 'code' => $code, 'message' => $message, 'status' => $status];
    }
}
