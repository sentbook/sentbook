<?php

declare(strict_types=1);

namespace App\Tests\Integration\Http;

use App\Tests\Integration\Http\Fixture\TestCertificateAuthority;
use PHPUnit\Framework\Attributes\RequiresOperatingSystemFamily;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

/**
 * Tests the real transport against a local HTTPS server with synthetic certificates (spec 17.4).
 */
#[RequiresPhpExtension('curl')]
#[RequiresPhpExtension('openssl')]
#[RequiresOperatingSystemFamily('Linux')]
final class OutboundTlsTest extends TestCase
{
    private string $directory;
    private TestCertificateAuthority $authority;
    private string $caFile;

    /** @var list<resource> */
    private array $servers = [];

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/sentbook-tls-' . bin2hex(random_bytes(8));
        mkdir($this->directory, 0o700);
        $this->authority = new TestCertificateAuthority($this->directory, 'trusted');
        $this->caFile = $this->authority->caFile('trusted');
    }

    protected function tearDown(): void
    {
        $this->stopServers();

        $files = glob($this->directory . '/*');
        self::assertIsArray($files);
        foreach ($files as $file) {
            unlink($file);
        }
        rmdir($this->directory);
    }

    public function testTls13IsPreferred(): void
    {
        $port = $this->startServer($this->authority->issue('valid', 'localhost'));

        self::assertSame("200 TLSv1.3\n", $this->request("https://localhost:{$port}/"));
    }

    public function testTls12OnlyServerIsAccepted(): void
    {
        $port = $this->startServer($this->authority->issue('valid', 'localhost'), 'tls12');

        self::assertSame("200 TLSv1.2\n", $this->request("https://localhost:{$port}/"));
    }

    public function testUntrustedIssuerIsRefusedWithoutARetry(): void
    {
        $other = new TestCertificateAuthority($this->directory, 'untrusted');
        $port = $this->startServer($other->issue('foreign', 'localhost'));

        self::assertSame("failed certificate\n", $this->request("https://localhost:{$port}/"));
        $this->assertServerSawOneConnectionAndNoRequest();
    }

    public function testExpiredCertificateIsRefusedWithoutARetry(): void
    {
        $port = $this->startServer($this->authority->issue('expired', 'localhost', -1));

        self::assertSame("failed certificate\n", $this->request("https://localhost:{$port}/"));
        $this->assertServerSawOneConnectionAndNoRequest();
    }

    public function testWrongHostNameIsRefusedWithoutARetry(): void
    {
        $port = $this->startServer($this->authority->issue('wrong', 'other.example.com'));

        self::assertSame("failed host_name\n", $this->request("https://localhost:{$port}/"));
        $this->assertServerSawOneConnectionAndNoRequest();
    }

    public function testReplacedCertificateFromATrustedIssuerIsAccepted(): void
    {
        $first = $this->startServer($this->authority->issue('first', 'localhost'));
        $second = $this->startServer($this->authority->issue('second', 'localhost'));

        self::assertSame(
            "200 TLSv1.3\n200 TLSv1.3\n",
            $this->request("https://localhost:{$first}/", "https://localhost:{$second}/"),
        );
    }

    public function testRedirectIsReturnedAndNotFollowed(): void
    {
        $port = $this->startServer($this->authority->issue('valid', 'localhost'));

        self::assertStringStartsWith('302 ', $this->request("https://localhost:{$port}/redirect"));
        self::assertSame("connection\nrequest GET /redirect HTTP/1.1\n", $this->serverLog());
    }

    public function testRefusedConnectionIsReported(): void
    {
        $port = $this->startServer($this->authority->issue('valid', 'localhost'));
        $this->stopServers();

        self::assertSame("failed connect\n", $this->request("https://localhost:{$port}/"));
    }

    private function stopServers(): void
    {
        foreach ($this->servers as $server) {
            proc_terminate($server, 9);
            proc_close($server);
        }
        $this->servers = [];
    }

    private function assertServerSawOneConnectionAndNoRequest(): void
    {
        self::assertSame("connection\n", $this->serverLog());
    }

    private function serverLog(): string
    {
        return (string) file_get_contents($this->directory . '/server.log');
    }

    private function startServer(string $certificate, string $mode = 'any'): int
    {
        $process = proc_open(
            [\PHP_BINARY, __DIR__ . '/Fixture/server.php', $certificate, $mode, $this->directory . '/server.log'],
            [1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
        );
        self::assertIsResource($process);
        $this->servers[] = $process;

        $port = (int) fgets($pipes[1]);
        self::assertGreaterThan(0, $port, 'The test server did not start.');

        return $port;
    }

    /**
     * Runs the production client in a process that trusts only the test CA.
     */
    private function request(string ...$urls): string
    {
        $process = proc_open(
            [\PHP_BINARY, '-d', 'curl.cainfo=' . $this->caFile, __DIR__ . '/Fixture/client.php', ...array_values($urls)],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            // A clean environment: no proxy settings from the host.
            ['PATH' => (string) getenv('PATH')],
        );
        self::assertIsResource($process);

        $output = (string) stream_get_contents($pipes[1]);
        $errors = (string) stream_get_contents($pipes[2]);
        proc_close($process);

        self::assertStringNotContainsString('synthetic-secret-value', $output . $errors);

        return $output;
    }
}
