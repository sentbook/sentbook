<?php

declare(strict_types=1);

namespace App\Provider;

/**
 * What is needed to talk to a provider: a region from the adapter's allowlist and a credential.
 */
final readonly class ConnectionContext
{
    public function __construct(
        public string $region,
        public ProviderCredential $credential,
    ) {
        if ('' === $region) {
            throw new \InvalidArgumentException('The region must not be empty.');
        }
    }
}
