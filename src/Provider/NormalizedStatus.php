<?php

declare(strict_types=1);

namespace App\Provider;

/**
 * Provider-neutral message status (spec 5.4).
 */
enum NormalizedStatus: string
{
    case Processing = 'processing';
    case Deferred = 'deferred';
    case Delivered = 'delivered';
    case Bounced = 'bounced';
    case Blocked = 'blocked';
    case Dropped = 'dropped';
    case Unknown = 'unknown';

    /**
     * Transient statuses are expected to change. "Final" only means unlikely to change:
     * any later change reported by the provider must still be accepted.
     */
    public function isTransient(): bool
    {
        return match ($this) {
            self::Processing, self::Deferred, self::Unknown => true,
            self::Delivered, self::Bounced, self::Blocked, self::Dropped => false,
        };
    }
}
