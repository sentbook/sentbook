<?php

declare(strict_types=1);

namespace App\Provider;

/**
 * What a provider API can do (spec 4.1). The sync engine plans its work from these values.
 */
final readonly class ProviderCapabilities
{
    /**
     * @param int                        $documentedRetention  seconds
     * @param int                        $effectiveRetention   seconds; the conservative limit used for queries
     * @param int                        $timestampGranularity seconds
     * @param int|null                   $maxEventsPerDetail   null if the provider documents no limit
     * @param non-empty-list<ProviderRegion> $regions
     * @param non-empty-list<EndpointClass>  $endpointClasses
     * @param list<Partition>            $saturationPartitions
     */
    public function __construct(
        public ListStrategy $listStrategy,
        public int $maxListLimit,
        public int $documentedRetention,
        public int $effectiveRetention,
        public int $timestampGranularity,
        public bool $supportsHalfOpenWindows,
        public bool $supportsDetail,
        public ?int $maxEventsPerDetail,
        public bool $supportsEventIdentifiers,
        public array $regions,
        public array $endpointClasses,
        public array $saturationPartitions = [],
    ) {
        if ($maxListLimit < 1 || $timestampGranularity < 1 || (null !== $maxEventsPerDetail && $maxEventsPerDetail < 1)) {
            throw new \InvalidArgumentException('Limits and granularity must be positive.');
        }

        if ($effectiveRetention < 1 || $effectiveRetention > $documentedRetention) {
            throw new \InvalidArgumentException('The effective retention must be positive and not exceed the documented retention.');
        }
    }

    public function region(string $code): ProviderRegion
    {
        foreach ($this->regions as $region) {
            if ($region->code === $code) {
                return $region;
            }
        }

        throw new \InvalidArgumentException('The region is not supported by this provider.');
    }
}
