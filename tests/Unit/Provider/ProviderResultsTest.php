<?php

declare(strict_types=1);

namespace App\Tests\Unit\Provider;

use App\Provider\DetailResult;
use App\Provider\EndpointClass;
use App\Provider\EventClass;
use App\Provider\EventIdentityKind;
use App\Provider\MessageDetail;
use App\Provider\MessageSummary;
use App\Provider\NormalizedStatus;
use App\Provider\ProviderEvent;
use App\Provider\RateLimitObservation;
use App\Provider\ResponseOutcome;
use App\Provider\SchemaFlags;
use App\Provider\WindowResult;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ProviderResultsTest extends TestCase
{
    public function testValidResponsesProveAScan(): void
    {
        self::assertTrue(self::windowResult(ResponseOutcome::Ok, 1, 1)->provesScan());
        self::assertTrue(self::windowResult(ResponseOutcome::OkEmpty, 0, 0)->provesScan());
    }

    public function testPartlyInvalidResponseKeepsValidItemsButProvesNothing(): void
    {
        $result = self::windowResult(ResponseOutcome::InvalidItems, 1, 2);

        self::assertCount(1, $result->messages);
        self::assertFalse($result->provesScan());
    }

    /**
     * @return iterable<string, array{ResponseOutcome, int, int, bool}>
     */
    public static function inconsistentWindowResults(): iterable
    {
        yield 'ok without items' => [ResponseOutcome::Ok, 0, 0, false];
        yield 'ok with a hidden invalid item' => [ResponseOutcome::Ok, 1, 2, false];
        yield 'empty with items' => [ResponseOutcome::OkEmpty, 1, 1, false];
        yield 'more valid items than received' => [ResponseOutcome::InvalidItems, 2, 1, false];
        yield 'items after an HTTP error' => [ResponseOutcome::HttpError, 1, 1, false];
        yield 'saturated failure' => [ResponseOutcome::TransportError, 0, 0, true];
    }

    #[DataProvider('inconsistentWindowResults')]
    public function testInconsistentWindowResultsAreRejected(
        ResponseOutcome $outcome,
        int $validCount,
        int $rawCount,
        bool $saturated,
    ): void {
        $this->expectException(\InvalidArgumentException::class);

        self::windowResult($outcome, $validCount, $rawCount, $saturated);
    }

    public function testRejectedEventsCountTowardsTheReceivedEvents(): void
    {
        $result = new DetailResult(ResponseOutcome::Ok, self::detail(events: 1, rejected: 1), self::rateLimit());

        self::assertSame(2, $result->detail?->receivedEventCount());
    }

    /**
     * @return iterable<string, array{ResponseOutcome, MessageDetail|null}>
     */
    public static function inconsistentDetailResults(): iterable
    {
        yield 'ok without detail' => [ResponseOutcome::Ok, null];
        yield 'ok without events' => [ResponseOutcome::Ok, self::detail(events: 0)];
        yield 'empty with events' => [ResponseOutcome::OkEmpty, self::detail(events: 1)];
        yield 'error with detail' => [ResponseOutcome::HttpError, self::detail(events: 0)];
        yield 'list-only outcome' => [ResponseOutcome::InvalidItems, self::detail(events: 1)];
    }

    #[DataProvider('inconsistentDetailResults')]
    public function testInconsistentDetailResultsAreRejected(ResponseOutcome $outcome, ?MessageDetail $detail): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new DetailResult($outcome, $detail, self::rateLimit());
    }

    public function testRateLimitCountersAreUsableOnlyWhenConsistent(): void
    {
        self::assertTrue(self::rateLimit(600, 0)->hasUsableCounters());
        self::assertFalse(self::rateLimit(600, 601)->hasUsableCounters());
        self::assertFalse(self::rateLimit(600, -1)->hasUsableCounters());
        self::assertFalse(self::rateLimit(600, null)->hasUsableCounters());
        self::assertFalse(self::rateLimit(null, 5)->hasUsableCounters());
    }

    public function testMessageTimesAreConvertedToUtc(): void
    {
        $message = self::message('2026-01-01T02:00:00+02:00');

        self::assertSame('2026-01-01T00:00:00 UTC', $message->providerCreatedAt->format('Y-m-d\TH:i:s e'));
    }

    private static function windowResult(
        ResponseOutcome $outcome,
        int $validCount,
        int $rawCount,
        bool $saturated = false,
    ): WindowResult {
        $messages = [];
        for ($i = 0; $i < $validCount; ++$i) {
            $messages[] = self::message();
        }

        return new WindowResult($outcome, $messages, $rawCount, $saturated, self::rateLimit());
    }

    private static function message(string $createdAt = '2026-01-01T00:00:00Z'): MessageSummary
    {
        return new MessageSummary(
            providerMessageId: 'synthetic-message',
            providerCreatedAt: new \DateTimeImmutable($createdAt),
            status: NormalizedStatus::Delivered,
            providerStatus: 'delivered',
            sender: 'sender@example.com',
            recipient: 'recipient@example.org',
            subject: 'Synthetic subject',
            reason: null,
            schemaFlags: SchemaFlags::none(),
        );
    }

    private static function detail(int $events, int $rejected = 0): MessageDetail
    {
        $list = [];
        for ($i = 0; $i < $events; ++$i) {
            $list[] = new ProviderEvent(
                'synthetic-event-' . $i,
                EventIdentityKind::Provider,
                'delivered',
                EventClass::Delivery,
                new \DateTimeImmutable('2026-01-01T00:00:00Z'),
            );
        }

        return new MessageDetail(
            providerMessageId: 'synthetic-message',
            status: NormalizedStatus::Delivered,
            providerStatus: 'delivered',
            sender: null,
            recipient: null,
            subject: null,
            schemaFlags: SchemaFlags::none(),
            attributes: [],
            events: $list,
            rejectedEventCount: $rejected,
        );
    }

    private static function rateLimit(?int $limit = null, ?int $remaining = null): RateLimitObservation
    {
        return new RateLimitObservation(
            EndpointClass::List,
            new \DateTimeImmutable('2026-01-01T00:00:00Z'),
            $limit,
            $remaining,
        );
    }
}
