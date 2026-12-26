<?php

declare(strict_types=1);

namespace App\Provider;

/**
 * Provider integration (spec 4.1). Used by the worker only; the web process never calls it.
 */
interface ProviderAdapter
{
    /**
     * Stable identifier of the provider, for example "sendgrid".
     */
    public function type(): string;

    public function capabilities(): ProviderCapabilities;

    /**
     * @return list<ProviderLimitation>
     */
    public function limitations(): array;

    public function testConnection(ConnectionContext $connection): ConnectionTestResult;

    /**
     * Unknown statuses are mapped to NormalizedStatus::Unknown and never cause an error.
     */
    public function normalizeStatus(string $providerStatus): NormalizedStatus;
}
