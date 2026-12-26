<?php

declare(strict_types=1);

namespace App\Provider;

/**
 * Endpoint classes have separate rate-limit state (spec 6.8).
 */
enum EndpointClass: string
{
    case List = 'list';
    case Detail = 'detail';
}
