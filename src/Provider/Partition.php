<?php

declare(strict_types=1);

namespace App\Provider;

/**
 * Best-effort restriction of a saturated window to one provider status (spec 6.5).
 *
 * Partitioned results are never proof of completeness.
 */
final readonly class Partition
{
    public function __construct(public string $providerStatus)
    {
        if ('' === $providerStatus) {
            throw new \InvalidArgumentException('The partition status must not be empty.');
        }
    }
}
