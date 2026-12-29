<?php

namespace App\Tests\Service;

use App\Service\VaultCipher;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;

class VaultCipherTest extends TestCase
{
    private function cipher(?string $key = null): VaultCipher
    {
        return new VaultCipher(new ParameterBag([
            'appEncryptKey' => base64_encode($key ?? str_repeat('a', 32)),
            'appEncryptKeys' => '',
            'appEncryptActiveKey' => '',
        ]));
    }

    private function keyring(string $keyV1, string $keyV2, string $active = 'v2'): VaultCipher
    {
        return new VaultCipher(new ParameterBag([
            'appEncryptKey' => '',
            'appEncryptKeys' => sprintf('v1:%s,v2:%s', base64_encode($keyV1), base64_encode($keyV2)),
            'appEncryptActiveKey' => $active,
        ]));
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

    public function testVersionedKeyringEncryptsWithActiveKey(): void
    {
        $cipher = $this->keyring(str_repeat('a', 32), str_repeat('b', 32));

        $payload = $cipher->encrypt('secret');

        $this->assertStringStartsWith('v2:', $payload);
        $this->assertSame('v2', $cipher->versionOf($payload));
        $this->assertSame('secret', $cipher->decrypt($payload));
        $this->assertFalse($cipher->needsRotation($payload));
    }

    public function testOldVersionRemainsDecryptableAndDetectedForRotation(): void
    {
        $v1Only = new VaultCipher(new ParameterBag([
            'appEncryptKey' => base64_encode(str_repeat('a', 32)),
            'appEncryptKeys' => '',
            'appEncryptActiveKey' => '',
        ]));
        $payload = $v1Only->encrypt('legacy');

        $keyring = $this->keyring(str_repeat('a', 32), str_repeat('b', 32), 'v2');

        $this->assertSame('legacy', $keyring->decrypt($payload));
        $this->assertTrue($keyring->needsRotation($payload));
        $this->assertStringStartsWith('v2:', $keyring->encrypt($keyring->decrypt($payload)));
    }

    public function testUnknownKeyVersionFails(): void
    {
        $cipher = $this->keyring(str_repeat('a', 32), str_repeat('b', 32));
        $foreign = $this->keyring(str_repeat('c', 32), str_repeat('d', 32));

        $payload = $foreign->encrypt('x');

        $this->expectException(\RuntimeException::class);
        $cipher->decrypt($payload);
    }

    public function testInvalidKeyringFormatFails(): void
    {
        $this->expectException(\RuntimeException::class);
        new VaultCipher(new ParameterBag([
            'appEncryptKey' => '',
            'appEncryptKeys' => 'not-a-pair',
            'appEncryptActiveKey' => '',
        ]));
    }
}
