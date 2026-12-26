<?php

declare(strict_types=1);

namespace App\Provider;

/**
 * Result of a connection test. Carries no provider message, because it could contain account data.
 */
final readonly class ConnectionTestResult
{
    public function __construct(
        public ResponseOutcome $outcome,
        public ?int $httpStatus = null,
    ) {}

    public function isSuccessful(): bool
    {
        return $this->outcome->isEvidence();
    }
}
