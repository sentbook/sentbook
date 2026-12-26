<?php

declare(strict_types=1);

namespace App\Provider;

/**
 * Storage classes of provider events (spec 7.3). Unknown event types keep their raw type (spec 4.1).
 */
enum EventClass: string
{
    case Delivery = 'delivery';
    case RecipientAction = 'recipient_action';
    case Engagement = 'engagement';
    case Unknown = 'unknown';
}
