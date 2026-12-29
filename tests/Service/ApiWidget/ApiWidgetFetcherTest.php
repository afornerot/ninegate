<?php

namespace App\Tests\Service\ApiWidget;

use App\Entity\ApiWidgetConfig;
use App\Entity\User;
use App\Service\ApiWidget\ApiWidgetFetcher;
use App\Service\ApiWidget\ApiWidgetMappingHelper;
use App\Service\ApiWidget\SsrfGuard;
use App\Service\ApiWidget\TemplateRenderer;
use App\Service\VaultCipher;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class ApiWidgetFetcherTest extends TestCase
{
    private function fetcher(HttpClientInterface $client): ApiWidgetFetcher
    {
        $params = new ParameterBag([
            'appEncryptKey' => base64_encode(str_repeat('a', 32)),
            'appEncryptKeys' => '',
            'appEncryptActiveKey' => '',
            'apiWidgetAllowedHosts' => '',
        ]);

        return new ApiWidgetFetcher(
            $client,
            new SsrfGuard($params),
            new TemplateRenderer(),
            new ApiWidgetMappingHelper(),
            new VaultCipher($params),
        );
    }

    private function user(): User
    {
        $user = new User();
        $user->setUsername('alice');
        $user->setEmail('alice@example.com');

        return $user;
    }

    public function testGetSendsQueryAndBearerToken(): void
    {
        $captured = [];
        $client = new MockHttpClient(function (string $method, string $url, array $options) use (&$captured) {
            $captured = ['method' => $method, 'url' => $url, 'options' => $options];

            return new MockResponse('{"data":[{"x":1}]}', ['http_code' => 200]);
        });

        $params = new ParameterBag(['appEncryptKey' => base64_encode(str_repeat('a', 32)), 'appEncryptKeys' => '', 'appEncryptActiveKey' => '', 'apiWidgetAllowedHosts' => '']);
        $cipher = new VaultCipher($params);

        $config = new ApiWidgetConfig();
        $config->setUrl('https://1.1.1.1/data');
        $config->setMethod('GET');
        $config->setAuthType('bearer');
        $config->setSecretEncrypted($cipher->encrypt('tok3n'));
        $config->setParamsTemplate(['user' => '{username}']);

        $result = $this->fetcher($client)->fetch($config, $this->user());

        $this->assertTrue($result['ok']);
        $this->assertSame('GET', $captured['method']);
        $this->assertStringContainsString('user=alice', $captured['url']);
        $this->assertContains('Authorization: Bearer tok3n', $captured['options']['headers']);
    }

    public function testPostSendsJsonBody(): void
    {
        $captured = [];
        $client = new MockHttpClient(function (string $method, string $url, array $options) use (&$captured) {
            $captured = ['method' => $method, 'options' => $options];

            return new MockResponse('{"ok":true}', ['http_code' => 200]);
        });

        $config = new ApiWidgetConfig();
        $config->setUrl('https://1.1.1.1/data');
        $config->setMethod('POST');
        $config->setBodyTemplate(['email' => '{email}']);

        $result = $this->fetcher($client)->fetch($config, $this->user());

        $this->assertTrue($result['ok']);
        $this->assertSame('POST', $captured['method']);
        $this->assertSame('{"email":"alice@example.com"}', $captured['options']['body']);
    }

    public function testAuthFailureIsMapped(): void
    {
        $client = new MockHttpClient(new MockResponse('nope', ['http_code' => 401]));

        $config = new ApiWidgetConfig();
        $config->setUrl('https://1.1.1.1/data');

        $result = $this->fetcher($client)->fetch($config, $this->user());

        $this->assertFalse($result['ok']);
        $this->assertSame('auth_error', $result['code']);
        $this->assertSame(401, $result['status']);
    }

    public function testOversizedResponseIsRejected(): void
    {
        $big = str_repeat('a', 1200000);
        $client = new MockHttpClient(new MockResponse($big, ['http_code' => 200]));

        $config = new ApiWidgetConfig();
        $config->setUrl('https://1.1.1.1/data');

        $result = $this->fetcher($client)->fetch($config, $this->user());

        $this->assertFalse($result['ok']);
        $this->assertSame('response_too_large', $result['code']);
    }

    public function testUserSecretModeUsesProvidedSecret(): void
    {
        $captured = [];
        $client = new MockHttpClient(function (string $method, string $url, array $options) use (&$captured) {
            $captured = ['options' => $options];

            return new MockResponse('{}', ['http_code' => 200]);
        });

        $config = new ApiWidgetConfig();
        $config->setUrl('https://1.1.1.1/data');
        $config->setAuthType('bearer');
        $config->setSecretMode('user');

        $result = $this->fetcher($client)->fetch($config, $this->user(), [], 'user-token');

        $this->assertTrue($result['ok']);
        $this->assertContains('Authorization: Bearer user-token', $captured['options']['headers']);
    }

    public function testUserSecretModeWithoutSecretFails(): void
    {
        $client = new MockHttpClient(new MockResponse('{}', ['http_code' => 200]));

        $config = new ApiWidgetConfig();
        $config->setUrl('https://1.1.1.1/data');
        $config->setAuthType('bearer');
        $config->setSecretMode('user');

        $result = $this->fetcher($client)->fetch($config, $this->user());

        $this->assertFalse($result['ok']);
        $this->assertSame('invalid_config', $result['code']);
    }

    public function testSsrfBlockedDoesNotCallClient(): void
    {
        $called = false;
        $client = new MockHttpClient(function () use (&$called) {
            $called = true;

            return new MockResponse('{}');
        });

        $config = new ApiWidgetConfig();
        $config->setUrl('http://127.0.0.1/admin');

        $result = $this->fetcher($client)->fetch($config, $this->user());

        $this->assertFalse($result['ok']);
        $this->assertSame('ssrf_blocked', $result['code']);
        $this->assertFalse($called);
    }
}
