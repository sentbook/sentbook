<?php

declare(strict_types=1);

namespace App\Provider;

/**
 * Result of one detail request (spec 4.1, 5.6).
 */
final readonly class DetailResult
{
    public function __construct(
        public ResponseOutcome $outcome,
        public ?MessageDetail $detail,
        public RateLimitObservation $rateLimit,
        public ?int $httpStatus = null,
    ) {
        $consistent = match ($outcome) {
            ResponseOutcome::Ok => null !== $detail && $detail->receivedEventCount() > 0,
            ResponseOutcome::OkEmpty => null !== $detail && 0 === $detail->receivedEventCount(),
            // Malformed events are counted in the detail and do not change the outcome (spec 5.6, 7.6).
            ResponseOutcome::InvalidItems => false,
            default => null === $detail,
        };

        if (!$consistent) {
            throw new \InvalidArgumentException('The detail result does not match its outcome.');
        }
    }
}
