<?php

declare(strict_types=1);

namespace Wolfcharaa\ClassDiscovery;

/** One canonical file or directory observed while building a successful plan. */
final readonly class DiscoveryResource
{
    public function __construct(
        public string $path,
        public bool $directory,
    ) {}
}
