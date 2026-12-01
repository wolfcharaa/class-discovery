<?php

declare(strict_types=1);

namespace Wolfcharaa\ClassDiscovery;

/** Declares a class or interface relationship; matching abstract classes remain dispatchable. */
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::IS_REPEATABLE)]
final readonly class TypeTarget
{
    /** @param class-string $type */
    public function __construct(public string $type) {}
}
