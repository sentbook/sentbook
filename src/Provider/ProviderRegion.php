<?php

declare(strict_types=1);

namespace App\Provider;

/**
 * Region with a fixed base URL. Arbitrary base URLs are never accepted (spec 5.3).
 */
final readonly class ProviderRegion
{
    public function __construct(
        public string $code,
        public string $baseUrl,
    ) {
        if ('' === $code) {
            throw new \InvalidArgumentException('The region code must not be empty.');
        }

        if (1 !== preg_match('~\Ahttps://[a-z0-9-]+(?:\.[a-z0-9-]+)+\z~', $baseUrl)) {
            throw new \InvalidArgumentException('The base URL must be an https origin without port, path or credentials.');
        }
    }

    public function host(): string
    {
        return substr($this->baseUrl, \strlen('https://'));
    }
}
