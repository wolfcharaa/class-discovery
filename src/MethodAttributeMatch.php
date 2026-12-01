<?php

declare(strict_types=1);

namespace Wolfcharaa\ClassDiscovery;

final readonly class MethodAttributeMatch implements DiscoveryMatch
{
    /** @param \ReflectionAttribute<object> $attribute */
    public function __construct(
        public MethodAttributeTarget $target,
        public \ReflectionMethod $method,
        public \ReflectionAttribute $attribute,
    ) {}
}
