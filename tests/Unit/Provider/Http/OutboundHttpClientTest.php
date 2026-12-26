<?php

declare(strict_types=1);

namespace App\Tests\Unit\Provider\Http;

use App\Provider\Http\HttpFailure;
use App\Provider\Http\HttpFailureReason;
use App\Provider\Http\OutboundHttpClient;
use App\Provider\Http\OutboundHttpClientFactory;
use App\Provider\ProviderCredential;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class OutboundHttpClientTest extends TestCase
{
    private const string ORIGIN = 'https://api.example.com';
    private const string SECRET = 'synthetic-secret-value';

    public function testResponseIsReturnedCompletely(): void
    {
        $client = self::client(new MockResponse(['{"a":', '1}'], ['http_code' => 200, 'response_headers' => ['X-Test: one']]));

        $response = $client->request('GET', self::ORIGIN . '/v3/logs');

        self::assertSame(200, $response->status);
        self::assertSame('{"a":1}', $response->body);
        self::assertSame('one', $response->header('X-TEST'));
        self::assertNull($response->header('x-absent'));
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function nonSuccessStatuses(): iterable
    {
        yield 'redirect' => [302];
        yield 'bad request' => [400];
        yield 'rate limited' => [429];
        yield 'server error' => [503];
    }

    #[DataProvider('nonSuccessStatuses')]
    public function testNonSuccessStatusesAreResponsesNotExceptions(int $status): void
    {
        $client = self::client(new MockResponse('body', ['http_code' => $status]));

        self::assertSame($status, $client->request('GET', self::ORIGIN . '/')->status);
    }

    public function testCredentialIsSentAsBearerToken(): void
    {
        $response = new MockResponse('');
        self::client($response)->request('GET', self::ORIGIN . '/', credential: new ProviderCredential(self::SECRET));

        $headers = $response->getRequestOptions()['headers'] ?? null;
        self::assertIsArray($headers);
        self::assertContains('Authorization: Bearer ' . self::SECRET, $headers);
    }

    public function testAuthorizationHeaderIsRefused(): void
    {
        $this->expectException(\LogicException::class);

        self::client(new MockResponse(''))->request('GET', self::ORIGIN . '/', ['authorization' => 'anything']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function forbiddenUrls(): iterable
    {
        yield 'other host' => ['https://evil.example.org/'];
        yield 'host as prefix' => ['https://api.example.com.evil.example.org/'];
        yield 'host as user name' => ['https://api.example.com@evil.example.org/'];
        yield 'plain http' => ['http://api.example.com/'];
        yield 'other port' => ['https://api.example.com:8443/'];
        yield 'relative' => ['/v3/logs'];
        yield 'no path' => ['https://api.example.com'];
    }

    #[DataProvider('forbiddenUrls')]
    public function testOtherOriginsAreRefusedBeforeAnyRequest(string $url): void
    {
        $mock = new MockHttpClient();
        $client = new OutboundHttpClient($mock, [self::ORIGIN], 1.0, 100);

        try {
            $client->request('GET', $url);
        } catch (\LogicException) {
            self::assertSame(0, $mock->getRequestsCount());

            return;
        }

        self::fail('The URL was accepted.');
    }

    public function testOversizedBodyIsRefused(): void
    {
        $client = self::client(new MockResponse([str_repeat('a', 60), str_repeat('b', 60)]), maxBodyBytes: 100);

        self::assertSame(HttpFailureReason::BodyTooLarge, self::failure($client)->reason);
    }

    public function testBodyOfExactlyTheMaximumSizeIsAccepted(): void
    {
        $client = self::client(new MockResponse(str_repeat('a', 100)), maxBodyBytes: 100);

        self::assertSame(100, \strlen($client->request('GET', self::ORIGIN . '/')->body));
    }

    public function testFailureContainsNoRequestData(): void
    {
        $client = self::client(new MockResponse('', [
            'error' => 'Could not resolve host for "https://api.example.com/v3/logs/private-id".',
        ]));

        $failure = self::failure($client, '/v3/logs/private-id');

        self::assertSame(HttpFailureReason::Dns, $failure->reason);
        self::assertNull($failure->getPrevious());
        self::assertStringNotContainsString('private-id', $failure->getMessage());
        self::assertStringNotContainsString(self::SECRET, $failure->getMessage());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidOrigins(): iterable
    {
        yield 'plain http' => ['http://api.example.com'];
        yield 'path' => ['https://api.example.com/v3'];
        yield 'credentials' => ['https://user@api.example.com'];
        yield 'newline' => ["https://api.example.com\n"];
        yield 'empty' => [''];
    }

    #[DataProvider('invalidOrigins')]
    public function testFactoryRefusesInvalidOrigins(string $origin): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new OutboundHttpClientFactory())->create([$origin]);
    }

    private static function failure(OutboundHttpClient $client, string $path = '/'): HttpFailure
    {
        try {
            $client->request('GET', self::ORIGIN . $path, credential: new ProviderCredential(self::SECRET));
        } catch (HttpFailure $failure) {
            return $failure;
        }

        self::fail('The request did not fail.');
    }

    /**
     * @param positive-int $maxBodyBytes
     */
    private static function client(MockResponse $response, int $maxBodyBytes = 1000): OutboundHttpClient
    {
        return new OutboundHttpClient(new MockHttpClient($response), [self::ORIGIN], 1.0, $maxBodyBytes);
    }
}
