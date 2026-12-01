<?php

declare(strict_types=1);

namespace Wolfcharaa\ClassDiscovery;

/**
 * Describes stable discovery inputs without cataloguing or loading symbols.
 *
 * Hosts may use the description as input to their own freshness policy. The
 * source remains responsible only for identifying its configuration and
 * resources; it does not own cache validation, artifact storage, locking, or
 * publication.
 */
interface DescribedDiscoverySource extends DiscoverySource
{
    public function describe(): DiscoverySourceDescription;
}
