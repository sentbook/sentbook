<?php

declare(strict_types=1);

namespace App\Tests\Unit\Provider;

use App\Provider\ProviderCredential;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ProviderCredentialTest extends TestCase
{
    private const string SECRET = 'synthetic-secret-value';

    public function testSecretIsAvailableOnlyWhenRevealed(): void
    {
        $credential = new ProviderCredential(self::SECRET);

        self::assertSame(self::SECRET, $credential->reveal());

        ob_start();
        var_dump($credential);
        $dumped = (string) ob_get_clean();

        self::assertStringNotContainsString(self::SECRET, $dumped);
        self::assertStringNotContainsString(self::SECRET, print_r($credential, true));
        self::assertStringNotContainsString(self::SECRET, var_export($credential, true));
        self::assertStringNotContainsString(self::SECRET, (string) json_encode($credential));
    }

    public function testSerializationIsRefused(): void
    {
        $this->expectException(\LogicException::class);

        serialize(new ProviderCredential(self::SECRET));
    }

    public function testEmptySecretIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new ProviderCredential('');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidSecrets(): iterable
    {
        yield 'header injection' => ["value\r\nX-Injected: 1"];
        yield 'trailing newline' => ["value\n"];
        yield 'space' => ['two words'];
    }

    #[DataProvider('invalidSecrets')]
    public function testInvalidSecretsAreRejectedWithoutBeingRepeated(string $secret): void
    {
        try {
            new ProviderCredential($secret);
        } catch (\InvalidArgumentException $e) {
            self::assertStringNotContainsString($secret, (string) $e);

            return;
        }

        self::fail('The secret was accepted.');
    }
}
