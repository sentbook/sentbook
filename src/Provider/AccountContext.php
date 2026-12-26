<?php

declare(strict_types=1);

namespace App\Provider;

/**
 * A provider account within a connection: the parent account, or one of its subaccounts.
 */
final readonly class AccountContext
{
    public function __construct(
        public ConnectionContext $connection,
        public ?string $subaccountId = null,
    ) {
        if ('' === $subaccountId) {
            throw new \InvalidArgumentException('The subaccount ID must not be empty.');
        }
    }
}
