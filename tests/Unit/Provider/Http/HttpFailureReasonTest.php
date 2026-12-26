<?php

declare(strict_types=1);

namespace App\Tests\Unit\Provider\Http;

use App\Provider\Http\HttpFailureReason;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HttpFailureReasonTest extends TestCase
{
    /**
     * @return iterable<string, array{string, HttpFailureReason}>
     */
    public static function messages(): iterable
    {
        yield 'dns' => ['Could not resolve host: api.example.com', HttpFailureReason::Dns];
        yield 'refused' => ['Failed to connect to api.example.com port 443 after 1 ms: Couldn\'t connect to server', HttpFailureReason::Connect];
        yield 'timeout' => ['Operation timed out after 60001 milliseconds with 0 bytes received', HttpFailureReason::Timeout];
        yield 'connect timeout' => ['Failed to connect to api.example.com port 443 after 10000 ms: Timeout was reached', HttpFailureReason::Timeout];
        yield 'issuer' => ['SSL certificate problem: unable to get local issuer certificate', HttpFailureReason::Certificate];
        yield 'expired' => ['SSL certificate problem: certificate has expired', HttpFailureReason::Certificate];
        yield 'host name' => ['SSL: no alternative certificate subject name matches target hostname \'api.example.com\'', HttpFailureReason::HostName];
        yield 'handshake' => ['OpenSSL/3.5.1: error:0A000126:SSL routines::unexpected eof while reading', HttpFailureReason::TlsHandshake];
        yield 'unknown' => ['Something new happened', HttpFailureReason::Other];
    }

    #[DataProvider('messages')]
    public function testReasonIsDerivedFromTheTransportMessage(string $message, HttpFailureReason $expected): void
    {
        self::assertSame($expected, HttpFailureReason::fromTransportMessage($message));
    }
}
