<?php

declare(strict_types=1);

namespace Wolfcharaa\ClassDiscovery;

final readonly class ClassAttributeMatch implements DiscoveryMatch
{
    /** @param \ReflectionAttribute<object> $attribute */
    public function __construct(
        public ClassAttributeTarget $target,
        public \ReflectionAttribute $attribute,
    ) {}
}
