<?php

declare(strict_types=1);

namespace App\Tests\Unit\Provider;

use App\Provider\EndpointClass;
use App\Provider\ListStrategy;
use App\Provider\ProviderCapabilities;
use App\Provider\ProviderRegion;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ProviderCapabilitiesTest extends TestCase
{
    public function testRegionIsFoundByCode(): void
    {
        self::assertSame('api.example.com', self::capabilities()->region('global')->host());
    }

    public function testUnknownRegionIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        self::capabilities()->region('moon');
    }

    public function testEffectiveRetentionCannotExceedDocumentedRetention(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        self::capabilities(effectiveRetention: 30 * 86400 + 1);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unsafeBaseUrls(): iterable
    {
        yield 'plain http' => ['http://api.example.com'];
        yield 'credentials' => ['https://user@api.example.com'];
        yield 'port' => ['https://api.example.com:8443'];
        yield 'path' => ['https://api.example.com/v3'];
        yield 'trailing newline' => ["https://api.example.com\n"];
        yield 'single label' => ['https://localhost'];
        yield 'no host' => ['https://'];
    }

    #[DataProvider('unsafeBaseUrls')]
    public function testUnsafeBaseUrlsAreRejected(string $baseUrl): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new ProviderRegion('global', $baseUrl);
    }

    private static function capabilities(int $effectiveRetention = 29 * 86400): ProviderCapabilities
    {
        return new ProviderCapabilities(
            listStrategy: ListStrategy::WindowedSaturating,
            maxListLimit: 1000,
            documentedRetention: 30 * 86400,
            effectiveRetention: $effectiveRetention,
            timestampGranularity: 1,
            supportsHalfOpenWindows: true,
            supportsDetail: true,
            maxEventsPerDetail: 100,
            supportsEventIdentifiers: true,
            regions: [new ProviderRegion('global', 'https://api.example.com')],
            endpointClasses: [EndpointClass::List, EndpointClass::Detail],
        );
    }
}
