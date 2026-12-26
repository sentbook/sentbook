<?php

declare(strict_types=1);

namespace App\Provider\Http;

use Symfony\Component\HttpClient\CurlHttpClient;

/**
 * Creates every outbound HTTP client with the same fixed rules (spec 3.4, 6.8, ADR-0002, ADR-0003).
 */
final readonly class OutboundHttpClientFactory
{
    private const float CONNECT_TIMEOUT_SECONDS = 10.0;
    private const float TOTAL_TIMEOUT_SECONDS = 60.0;
    private const int MAX_BODY_BYTES = 16 * 1024 * 1024;

    /**
     * TLS 1.2 is the minimum; TLS 1.3 is negotiated when the server supports it. The key exchange
     * groups and the CA store are left to the TLS library and the operating system on purpose.
     */
    private const array TRANSPORT_OPTIONS = [
        'verify_peer' => true,
        'verify_host' => true,
        'crypto_method' => \STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT,
        'max_redirects' => 0,
        'timeout' => self::TOTAL_TIMEOUT_SECONDS,
        'max_duration' => self::TOTAL_TIMEOUT_SECONDS,
        // The body is collected once, by OutboundHttpClient, with a size limit.
        'buffer' => false,
        'headers' => ['User-Agent' => 'Sentbook'],
    ];

    /**
     * @param non-empty-list<string> $allowedOrigins for example "https://api.example.com"
     */
    public function create(array $allowedOrigins): OutboundHttpClient
    {
        if (!\extension_loaded('curl')) {
            throw new \LogicException('The PHP extension "curl" is required for outbound connections.');
        }

        foreach ($allowedOrigins as $origin) {
            if (1 !== preg_match('~\Ahttps://[a-z0-9.-]+(?::\d{1,5})?\z~', $origin)) {
                throw new \InvalidArgumentException('An allowed origin must be an https origin without path or credentials.');
            }
        }

        return new OutboundHttpClient(
            // No server push: Sentbook only reads responses that it asked for.
            new CurlHttpClient(self::TRANSPORT_OPTIONS, 1, 0),
            $allowedOrigins,
            self::CONNECT_TIMEOUT_SECONDS,
            self::MAX_BODY_BYTES,
        );
    }
}
