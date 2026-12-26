<?php

declare(strict_types=1);

namespace App\Provider;

/**
 * One delivery event with allowlisted attributes only (spec 5.5, 7.4).
 */
final readonly class ProviderEvent
{
    public \DateTimeImmutable $occurredAt;

    /**
     * @param string                           $type       raw provider event type, also for unknown types
     * @param array<string, bool|int|string>   $attributes allowlisted attributes; absent values are left out
     */
    public function __construct(
        public string $eventId,
        public EventIdentityKind $identityKind,
        public string $type,
        public EventClass $eventClass,
        \DateTimeImmutable $occurredAt,
        public array $attributes = [],
    ) {
        if ('' === $eventId || '' === $type) {
            throw new \InvalidArgumentException('An event needs an identity and a type.');
        }

        $this->occurredAt = $occurredAt->setTimezone(new \DateTimeZone('UTC'));
    }
}
