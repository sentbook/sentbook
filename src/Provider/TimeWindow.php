<?php

declare(strict_types=1);

namespace App\Provider;

/**
 * Half-open UTC time window [start, end) with whole-second boundaries (spec 6.2).
 */
final readonly class TimeWindow
{
    public \DateTimeImmutable $start;
    public \DateTimeImmutable $end;

    public function __construct(\DateTimeImmutable $start, \DateTimeImmutable $end)
    {
        if ('000000' !== $start->format('u') || '000000' !== $end->format('u')) {
            throw new \InvalidArgumentException('Window boundaries must be whole seconds.');
        }

        if ($start >= $end) {
            throw new \InvalidArgumentException('The window start must be before its end.');
        }

        $utc = new \DateTimeZone('UTC');
        $this->start = $start->setTimezone($utc);
        $this->end = $end->setTimezone($utc);
    }

    public function contains(\DateTimeImmutable $time): bool
    {
        return $time >= $this->start && $time < $this->end;
    }

    /**
     * @return positive-int
     */
    public function durationInSeconds(): int
    {
        return max(1, $this->end->getTimestamp() - $this->start->getTimestamp());
    }
}
