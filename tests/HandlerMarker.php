<?php

declare(strict_types=1);

namespace Wolfcharaa\ClassDiscovery\Tests;

#[\Attribute(\Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final readonly class HandlerMarker
{
    public function __construct(public string $name) {}
}
