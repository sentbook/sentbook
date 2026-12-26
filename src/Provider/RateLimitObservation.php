<?php

declare(strict_types=1);

namespace App\Provider;

/**
 * Rate-limit information from one response (spec 6.8).
 *
 * The reset value is kept raw, because its meaning is provider-specific and only provisionally known.
 */
final readonly class RateLimitObservation
{
    public function __construct(
        public EndpointClass $endpointClass,
        public \DateTimeImmutable $observedAt,
        public ?int $limit = null,
        public ?int $remaining = null,
        public ?string $rawReset = null,
        public ?int $retryAfterSeconds = null,
    ) {
        if (null !== $retryAfterSeconds && $retryAfterSeconds < 0) {
            throw new \InvalidArgumentException('Retry-After must not be negative.');
        }
    }

    /**
     * Limit and remaining may be used only together and only when they are consistent.
     */
    public function hasUsableCounters(): bool
    {
        return null !== $this->limit
            && null !== $this->remaining
            && $this->remaining >= 0
            && $this->remaining <= $this->limit;
    }
}
