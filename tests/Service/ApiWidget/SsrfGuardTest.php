<?php

namespace App\Tests\Service\ApiWidget;

use App\Service\ApiWidget\SsrfException;
use App\Service\ApiWidget\SsrfGuard;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;

class SsrfGuardTest extends TestCase
{
    private function guard(string $allowedHosts = ''): SsrfGuard
    {
        return new SsrfGuard(new ParameterBag(['apiWidgetAllowedHosts' => $allowedHosts]));
    }

    public function testRejectsNonHttpSchemes(): void
    {
        $this->expectException(SsrfException::class);
        $this->guard()->check('ftp://example.com/file');
    }

    public function testRejectsLoopbackAndPrivateIps(): void
    {
        foreach (['http://127.0.0.1/admin', 'http://10.0.0.5/', 'http://192.168.1.10/', 'http://169.254.169.254/latest', 'http://[::1]/'] as $url) {
            try {
                $this->guard()->check($url);
                $this->fail(sprintf('URL should be blocked: %s', $url));
            } catch (SsrfException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testAllowlistedHostBypassesPrivateBlock(): void
    {
        $result = $this->guard('127.0.0.1')->check('http://127.0.0.1:8080/api');

        $this->assertSame('127.0.0.1', $result['ip']);
        $this->assertSame(8080, $result['port']);
    }

    public function testPublicIpPasses(): void
    {
        $result = $this->guard()->check('https://1.1.1.1/data');

        $this->assertSame('1.1.1.1', $result['ip']);
        $this->assertSame('https', $result['scheme']);
    }

    public function testRejectsCredentialsInUrl(): void
    {
        $this->expectException(SsrfException::class);
        $this->guard('example.com')->check('https://user:pass@example.com/');
    }

    public function testRejectsLocalhostHostname(): void
    {
        $this->expectException(SsrfException::class);
        $this->guard()->check('http://localhost/');
    }
}
