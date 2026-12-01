<?php

declare(strict_types=1);

namespace Wolfcharaa\ClassDiscovery;

/** @internal */
final readonly class SourceCandidate
{
    /** @param class-string $symbol */
    public function __construct(
        public string $symbol,
        public ?string $sourcePath,
    ) {}
}
