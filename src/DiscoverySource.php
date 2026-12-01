<?php

declare(strict_types=1);

namespace Wolfcharaa\ClassDiscovery;

/**
 * Contributes explicit symbol candidates and resources to one discovery run.
 *
 * Custom sources must not load symbols themselves. Register an authoritative
 * file with `SourceCollector::path()` or an intentionally autoloaded symbol
 * with `SourceCollector::autoload()`. The collector is valid only during this
 * call and is sealed before loading or matching begins.
 */
interface DiscoverySource
{
    public function collect(SourceCollector $collector): void;
}
