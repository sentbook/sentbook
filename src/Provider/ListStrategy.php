<?php

declare(strict_types=1);

namespace App\Provider;

enum ListStrategy: string
{
    /** Time-filtered list without pagination; a full response means the window must be split. */
    case WindowedSaturating = 'windowed_saturating';
    case Cursor = 'cursor';
}
