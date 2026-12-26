<?php

declare(strict_types=1);

namespace App\Provider;

enum EventIdentityKind: string
{
    case Provider = 'provider';
    /** SHA-256 of the canonical event tuple, used when the provider sent no identifier (spec 7.4). */
    case Fingerprint = 'fingerprint';
}
