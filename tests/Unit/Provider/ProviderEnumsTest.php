<?php

declare(strict_types=1);

namespace App\Tests\Unit\Provider;

use App\Provider\DocumentedField;
use App\Provider\NormalizedStatus;
use App\Provider\ResponseOutcome;
use App\Provider\SchemaFlags;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ProviderEnumsTest extends TestCase
{
    public function testOnlyValidResponsesAreEvidence(): void
    {
        $evidence = array_filter(ResponseOutcome::cases(), static fn(ResponseOutcome $o): bool => $o->isEvidence());

        self::assertSame([ResponseOutcome::Ok, ResponseOutcome::OkEmpty], array_values($evidence));
    }

    public function testValidItemsOfPartlyInvalidResponsesMayBeImported(): void
    {
        $importable = array_filter(ResponseOutcome::cases(), static fn(ResponseOutcome $o): bool => $o->allowsImport());

        self::assertSame([ResponseOutcome::Ok, ResponseOutcome::InvalidItems], array_values($importable));
    }

    public function testUnknownStatusIsTreatedAsTransient(): void
    {
        $transient = array_filter(NormalizedStatus::cases(), static fn(NormalizedStatus $s): bool => $s->isTransient());

        self::assertSame(
            [NormalizedStatus::Processing, NormalizedStatus::Deferred, NormalizedStatus::Unknown],
            array_values($transient),
        );
    }

    public function testSchemaFlagsRecordMissingFields(): void
    {
        $flags = SchemaFlags::missing(DocumentedField::Recipient, DocumentedField::Status);

        self::assertSame(10, $flags->bits);
        self::assertTrue($flags->isMissing(DocumentedField::Recipient));
        self::assertFalse($flags->isMissing(DocumentedField::Sender));
        self::assertFalse($flags->isEmpty());
        self::assertTrue(SchemaFlags::none()->isEmpty());
    }

    /**
     * @return iterable<string, array{DocumentedField, int}>
     */
    public static function storedFieldBits(): iterable
    {
        yield 'sender' => [DocumentedField::Sender, 1];
        yield 'recipient' => [DocumentedField::Recipient, 2];
        yield 'subject' => [DocumentedField::Subject, 4];
        yield 'status' => [DocumentedField::Status, 8];
        yield 'API key ID' => [DocumentedField::ApiKeyId, 16];
        yield 'client IP' => [DocumentedField::ClientIp, 32];
    }

    #[DataProvider('storedFieldBits')]
    public function testStoredFieldBitsNeverChange(DocumentedField $field, int $bit): void
    {
        self::assertSame($bit, SchemaFlags::missing($field)->bits);
    }
}
