<?php

declare(strict_types=1);

namespace App\Provider\Http;

/**
 * No usable HTTP response was received.
 *
 * Deliberately has no previous exception: the library's exceptions can contain the URL,
 * request options and headers, and therefore the API key (spec 11).
 */
final class HttpFailure extends \RuntimeException
{
    public function __construct(public readonly HttpFailureReason $reason)
    {
        parent::__construct(\sprintf('The outbound HTTP request failed (%s).', $reason->value));
    }
}
