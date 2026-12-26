<?php

declare(strict_types=1);

namespace App\Provider;

/**
 * One message record from a provider list: one message to one recipient (spec 1, 5.6, 5.7).
 */
final readonly class MessageSummary
{
    /** Raw status recorded when the provider sent none (spec 5.6). */
    public const string MISSING_STATUS = '<missing>';

    public \DateTimeImmutable $providerCreatedAt;

    public function __construct(
        public string $providerMessageId,
        \DateTimeImmutable $providerCreatedAt,
        public NormalizedStatus $status,
        public string $providerStatus,
        public ?string $sender,
        public ?string $recipient,
        public ?string $subject,
        public ?string $reason,
        public SchemaFlags $schemaFlags,
        public bool $subjectTruncated = false,
        public bool $reasonTruncated = false,
    ) {
        if ('' === $providerMessageId) {
            throw new \InvalidArgumentException('The provider message ID must not be empty.');
        }

        if ('' === $providerStatus) {
            throw new \InvalidArgumentException('The provider status must not be empty.');
        }

        $this->providerCreatedAt = $providerCreatedAt->setTimezone(new \DateTimeZone('UTC'));
    }
}
