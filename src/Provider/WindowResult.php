<?php

declare(strict_types=1);

namespace App\Provider;

/**
 * Result of one list query (spec 4.1, 5.6).
 */
final readonly class WindowResult
{
    /**
     * @param list<MessageSummary> $messages  valid items only
     * @param int                  $rawCount  items in the response, including invalid ones
     * @param bool                 $saturated whether the provider's limit was reached, decided from $rawCount
     */
    public function __construct(
        public ResponseOutcome $outcome,
        public array $messages,
        public int $rawCount,
        public bool $saturated,
        public RateLimitObservation $rateLimit,
        public ?int $httpStatus = null,
    ) {
        $validCount = \count($messages);

        $consistent = match ($outcome) {
            ResponseOutcome::Ok => $rawCount > 0 && $validCount === $rawCount,
            // A created time outside the window keeps every item valid but still gives this outcome.
            ResponseOutcome::InvalidItems => $rawCount > 0 && $validCount <= $rawCount,
            default => 0 === $rawCount && 0 === $validCount && !$saturated,
        };

        if (!$consistent) {
            throw new \InvalidArgumentException('The window result does not match its outcome.');
        }
    }

    /**
     * Whether the queried window may be marked as scanned. A saturated window still has to be split.
     */
    public function provesScan(): bool
    {
        return $this->outcome->isEvidence();
    }
}
