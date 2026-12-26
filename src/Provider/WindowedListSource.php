<?php

declare(strict_types=1);

namespace App\Provider;

/**
 * List source for APIs with a time filter and no pagination (spec 4.1).
 */
interface WindowedListSource
{
    /**
     * Failures are reported through the outcome of the result, not as exceptions.
     *
     * @param positive-int $limit
     */
    public function queryWindow(
        AccountContext $account,
        TimeWindow $window,
        int $limit,
        ?Partition $partition = null,
    ): WindowResult;
}
