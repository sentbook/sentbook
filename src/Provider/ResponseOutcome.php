<?php

declare(strict_types=1);

namespace App\Provider;

/**
 * Classification of every provider response, made before any data or coverage is written (spec 5.6).
 */
enum ResponseOutcome: string
{
    case Ok = 'ok';
    case OkEmpty = 'ok_empty';
    case InvalidItems = 'invalid_items';
    case InvalidStructure = 'invalid_structure';
    case InvalidJson = 'invalid_json';
    case HttpError = 'http_error';
    case RateLimited = 'rate_limited';
    case TransportError = 'transport_error';

    /**
     * Whether coverage or completeness may be derived from the response (evidence rule, spec 7.6).
     */
    public function isEvidence(): bool
    {
        return self::Ok === $this || self::OkEmpty === $this;
    }

    /**
     * Whether valid items of the response may be imported.
     */
    public function allowsImport(): bool
    {
        return self::Ok === $this || self::InvalidItems === $this;
    }
}
