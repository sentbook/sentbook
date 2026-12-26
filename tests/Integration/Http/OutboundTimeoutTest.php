<?php

declare(strict_types=1);

namespace App\Tests\Integration\Http;

use App\Provider\Http\HttpFailure;
use App\Provider\Http\HttpFailureReason;
use App\Provider\Http\OutboundHttpClient;
use PHPUnit\Framework\Attributes\RequiresOperatingSystemFamily;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\CurlHttpClient;

/**
 * Tests with real sockets that the connect limit covers only the connection phase.
 */
#[RequiresPhpExtension('curl')]
#[RequiresOperatingSystemFamily('Linux')]
final class OutboundTimeoutTest extends TestCase
{
    /** @var resource|null */
    private $server;

    protected function tearDown(): void
    {
        if (null !== $this->server) {
            proc_terminate($this->server, 9);
            proc_close($this->server);
        }
    }

    public function testSlowResponseIsAllowedAfterTheConnectionIsEstablished(): void
    {
        $origin = 'http://127.0.0.1:' . $this->startServer(900);

        self::assertSame('slow', self::client($origin, 0.2, 10.0)->request('GET', $origin . '/')->body);
    }

    public function testConnectionThatIsNeverCompletedTimesOut(): void
    {
        // The TCP connection opens, but the TLS handshake is never answered.
        $origin = 'https://127.0.0.1:' . $this->startServer(-1);
        $start = hrtime(true);

        self::assertSame(HttpFailureReason::Timeout, self::failure(self::client($origin, 0.3, 30.0), $origin));
        self::assertLessThan(10.0, (hrtime(true) - $start) / 1e9);
    }

    public function testTotalTimeIsLimited(): void
    {
        $origin = 'http://127.0.0.1:' . $this->startServer(-1);

        self::assertSame(HttpFailureReason::Timeout, self::failure(self::client($origin, 0.2, 1.0), $origin));
    }

    private static function failure(OutboundHttpClient $client, string $origin): HttpFailureReason
    {
        try {
            $client->request('GET', $origin . '/');
        } catch (HttpFailure $failure) {
            return $failure->reason;
        }

        self::fail('The request did not fail.');
    }

    private static function client(string $origin, float $connectTimeout, float $totalTimeout): OutboundHttpClient
    {
        return new OutboundHttpClient(
            new CurlHttpClient(['no_proxy' => '127.0.0.1', 'timeout' => $totalTimeout, 'max_duration' => $totalTimeout]),
            [$origin],
            $connectTimeout,
            1000,
        );
    }

    private function startServer(int $delay): int
    {
        $process = proc_open(
            [\PHP_BINARY, __DIR__ . '/Fixture/slow-server.php', (string) $delay],
            [1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
        );
        self::assertIsResource($process);
        $this->server = $process;

        return (int) fgets($pipes[1]);
    }
}
