<?php

namespace App\Tests\Service;

use App\Service\VaultCipher;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;

class VaultCipherTest extends TestCase
{
    private function cipher(?string $key = null): VaultCipher
    {
        return new VaultCipher(new ParameterBag(['appEncryptKey' => base64_encode($key ?? str_repeat('a', 32))]));
    }

    public function testRoundTrip(): void
    {
        $cipher = $this->cipher();

        $this->assertSame('s3cr3t', $cipher->decrypt($cipher->encrypt('s3cr3t')));
    }

    public function testEncryptUsesRandomIvAndPrefix(): void
    {
        $cipher = $this->cipher();

        $first = $cipher->encrypt('same');
        $second = $cipher->encrypt('same');

        $this->assertNotSame($first, $second);
        $this->assertStringStartsWith('v1:', $first);
        $this->assertStringStartsWith('v1:', $second);
    }

    public function testWrongKeyFails(): void
    {
        $payload = $this->cipher()->encrypt('x');

        $this->expectException(\RuntimeException::class);
        $this->cipher(str_repeat('b', 32))->decrypt($payload);
    }
}
