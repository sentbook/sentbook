<?php

declare(strict_types=1);

namespace App\Provider;

/**
 * Known provider limitation, shown to administrators (spec 7.6).
 */
final readonly class ProviderLimitation
{
    public function __construct(
        public string $code,
        public string $description,
    ) {}
}
