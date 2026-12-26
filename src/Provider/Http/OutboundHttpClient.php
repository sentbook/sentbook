<?php

declare(strict_types=1);

namespace App\Provider\Http;

use App\Provider\ProviderCredential;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TimeoutExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * The only way to send outbound HTTP requests (spec 3.1, 3.4). Created by OutboundHttpClientFactory.
 *
 * Callers choose method, URL, headers and body. They cannot pass transport options,
 * so TLS verification, redirects and limits cannot be changed for a request.
 */
final readonly class OutboundHttpClient
{
    /**
     * @param non-empty-list<string> $allowedOrigins for example "https://api.example.com"
     * @param positive-int           $maxBodyBytes
     */
    public function __construct(
        private HttpClientInterface $client,
        private array $allowedOrigins,
        private float $connectTimeout,
        private int $maxBodyBytes,
    ) {}

    /**
     * @param array<string, string> $headers without Authorization, which comes only from the credential
     *
     * @throws HttpFailure     if no complete response was received
     * @throws \LogicException if the URL is not allowed or a credential is passed as a header
     */
    public function request(
        string $method,
        string $url,
        array $headers = [],
        ?string $body = null,
        ?ProviderCredential $credential = null,
    ): OutboundResponse {
        $this->assertAllowedOrigin($url);

        foreach (array_keys($headers) as $name) {
            if ('authorization' === strtolower($name)) {
                throw new \LogicException('Pass the credential separately, not as a header.');
            }
        }

        $options = ['headers' => $headers];
        if (null !== $body) {
            $options['body'] = $body;
        }
        if (null !== $credential) {
            $options['auth_bearer'] = $credential->reveal();
        }

        $reason = null;
        $response = null;

        try {
            $response = $this->client->request($method, $url, $options);

            return $this->read($response);
        } catch (HttpFailure $failure) {
            $reason = $failure->reason;
        } catch (TimeoutExceptionInterface) {
            $reason = HttpFailureReason::Timeout;
        } catch (ExceptionInterface $e) {
            $reason = HttpFailureReason::fromTransportMessage($e->getMessage());
        }

        $response?->cancel();

        // Thrown here, outside the catch blocks, so that nothing of the original exception is attached.
        throw new HttpFailure($reason);
    }

    /**
     * @throws ExceptionInterface
     * @throws HttpFailure
     */
    private function read(ResponseInterface $response): OutboundResponse
    {
        $body = '';
        $complete = false;

        // The library ends a stream after reporting a timeout, so waiting longer needs a new stream.
        // Only the last chunk proves that the response is complete.
        while (!$complete) {
            foreach ($this->client->stream($response, $this->connectTimeout) as $chunk) {
                if ($chunk->isTimeout()) {
                    // The library has no separate connect timeout. Silence after the connection
                    // is established is allowed until the total time limit.
                    if (!$this->isConnected($response)) {
                        throw new HttpFailure(HttpFailureReason::Timeout);
                    }

                    continue;
                }

                if ($chunk->isFirst()) {
                    // Reading the status here keeps error statuses from being thrown as exceptions.
                    $response->getStatusCode();
                }

                $body .= $chunk->getContent();
                $complete = $chunk->isLast();

                if (\strlen($body) > $this->maxBodyBytes) {
                    throw new HttpFailure(HttpFailureReason::BodyTooLarge);
                }
            }
        }

        $headers = [];
        foreach ($response->getHeaders(false) as $name => $values) {
            $headers[strtolower($name)] = $values;
        }

        return new OutboundResponse($response->getStatusCode(), $headers, $body);
    }

    private function isConnected(ResponseInterface $response): bool
    {
        $time = $response->getInfo('pretransfer_time');

        return is_numeric($time) && $time > 0;
    }

    private function assertAllowedOrigin(string $url): void
    {
        foreach ($this->allowedOrigins as $origin) {
            // The slash prevents "https://api.example.com.evil.test" and "https://api.example.com@evil.test".
            if (str_starts_with($url, $origin . '/')) {
                return;
            }
        }

        throw new \LogicException('The request URL is not on the allowlist of outbound hosts.');
    }
}
