<?php

declare(strict_types=1);

namespace App\Provider\Http;

/**
 * Complete HTTP response of any status, including redirects and errors.
 */
final readonly class OutboundResponse
{
    /**
     * @param array<string, list<string>> $headers keys in lower case
     */
    public function __construct(
        public int $status,
        public array $headers,
        public string $body,
    ) {}

    /**
     * First value of a header, or null if it is absent.
     */
    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)][0] ?? null;
    }
}
