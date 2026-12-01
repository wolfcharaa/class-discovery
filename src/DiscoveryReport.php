<?php

declare(strict_types=1);

namespace Wolfcharaa\ClassDiscovery;

/**
 * Immutable deterministic evidence from one completely successful run.
 *
 * The report contains no listener-owned result or reflection plan. Ready
 * compiled listeners and listeners which required discovery are counted
 * separately. Hosts may use canonical resources and semantic counters as
 * inputs to their own build evidence, but this package does not define an
 * artifact/cache format.
 */
final readonly class DiscoveryReport
{
    /**
     * `sourceCount` is zero when every listener prepared a ready result and the
     * source iterable was not materialized. `readyListenerCount` and
     * `discoveryListenerCount` always partition `listenerCount`.
     * `callbackCount` counts listener/class deliveries, while `matchCount`
     * counts the individual target matches contained by those deliveries.
     *
     * @param list<DiscoveryResource> $resources
     */
    public function __construct(
        public array $resources,
        public int $sourceCount,
        public int $listenerCount,
        public int $readyListenerCount,
        public int $discoveryListenerCount,
        public int $cataloguedSymbolCount,
        public int $dispatchableClassCount,
        public int $matchingClassCount,
        public int $callbackCount,
        public int $matchCount,
        public int $finalizedListenerCount,
    ) {}
}
