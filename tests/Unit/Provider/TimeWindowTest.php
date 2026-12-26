<?php

declare(strict_types=1);

namespace App\Tests\Unit\Provider;

use App\Provider\TimeWindow;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TimeWindowTest extends TestCase
{
    public function testStartIsInsideAndEndIsOutside(): void
    {
        $window = self::window('2026-01-01T00:00:00Z', '2026-01-01T01:00:00Z');

        self::assertTrue($window->contains(new \DateTimeImmutable('2026-01-01T00:00:00Z')));
        self::assertTrue($window->contains(new \DateTimeImmutable('2026-01-01T00:59:59Z')));
        self::assertFalse($window->contains(new \DateTimeImmutable('2026-01-01T01:00:00Z')));
        self::assertFalse($window->contains(new \DateTimeImmutable('2025-12-31T23:59:59Z')));
    }

    public function testBoundariesAreConvertedToUtc(): void
    {
        $window = self::window('2026-01-01T02:00:00+02:00', '2026-01-01T03:00:00+02:00');

        self::assertSame('2026-01-01T00:00:00 UTC', $window->start->format('Y-m-d\TH:i:s e'));
        self::assertSame('2026-01-01T01:00:00 UTC', $window->end->format('Y-m-d\TH:i:s e'));
    }

    public function testDurationIgnoresDaylightSavingChanges(): void
    {
        $zone = new \DateTimeZone('Europe/Berlin');
        $window = new TimeWindow(
            new \DateTimeImmutable('2026-03-29 00:00:00', $zone),
            new \DateTimeImmutable('2026-03-30 00:00:00', $zone),
        );

        self::assertSame(23 * 3600, $window->durationInSeconds());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidWindows(): iterable
    {
        yield 'empty' => ['2026-01-01T00:00:00Z', '2026-01-01T00:00:00Z'];
        yield 'reversed' => ['2026-01-01T00:00:01Z', '2026-01-01T00:00:00Z'];
        yield 'fractional start' => ['2026-01-01T00:00:00.5Z', '2026-01-01T00:00:02Z'];
        yield 'fractional end' => ['2026-01-01T00:00:00Z', '2026-01-01T00:00:01.000001Z'];
    }

    #[DataProvider('invalidWindows')]
    public function testInvalidWindowsAreRejected(string $start, string $end): void
    {
        $this->expectException(\InvalidArgumentException::class);

        self::window($start, $end);
    }

    private static function window(string $start, string $end): TimeWindow
    {
        return new TimeWindow(new \DateTimeImmutable($start), new \DateTimeImmutable($end));
    }
}
