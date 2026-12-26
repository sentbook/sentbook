<?php

declare(strict_types=1);

namespace App\Provider;

/**
 * Fields that the provider documents as required but Sentbook survives without (spec 5.7).
 *
 * The values are bits of the stored `schema_flags`. Never change or reuse a value.
 */
enum DocumentedField: int
{
    case Sender = 1;
    case Recipient = 2;
    case Subject = 4;
    case Status = 8;
    case ApiKeyId = 16;
    case ClientIp = 32;
}
