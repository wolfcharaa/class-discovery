<?php

declare(strict_types=1);

namespace Wolfcharaa\ClassDiscovery;

final readonly class TypeMatch implements DiscoveryMatch
{
    public function __construct(public TypeTarget $target) {}
}
