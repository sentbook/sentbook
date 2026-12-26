<?php

declare(strict_types=1);

namespace App\Provider;

/**
 * Details of one message record as the provider returned them, reduced to allowlisted fields (spec 5.5).
 */
final readonly class MessageDetail
{
    /**
     * @param array<string, bool|int|list<string>|string> $attributes         allowlisted top-level fields
     * @param list<ProviderEvent>                         $events             in no guaranteed order
     * @param int                                         $rejectedEventCount events dropped because they were malformed
     */
    public function __construct(
        public string $providerMessageId,
        public NormalizedStatus $status,
        public string $providerStatus,
        public ?string $sender,
        public ?string $recipient,
        public ?string $subject,
        public SchemaFlags $schemaFlags,
        public array $attributes,
        public array $events,
        public int $rejectedEventCount = 0,
        public bool $subjectTruncated = false,
    ) {
        if ('' === $providerMessageId || '' === $providerStatus) {
            throw new \InvalidArgumentException('The provider message ID and status must not be empty.');
        }

        if ($rejectedEventCount < 0) {
            throw new \InvalidArgumentException('The rejected event count must not be negative.');
        }
    }

    /**
     * Number of events in the response, including rejected ones. Truncation is decided from this value.
     */
    public function receivedEventCount(): int
    {
        return \count($this->events) + $this->rejectedEventCount;
    }
}
