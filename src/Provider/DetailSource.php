<?php

declare(strict_types=1);

namespace App\Provider;

interface DetailSource
{
    /**
     * Failures are reported through the outcome of the result, not as exceptions.
     */
    public function fetchDetail(AccountContext $account, string $providerMessageId): DetailResult;
}
