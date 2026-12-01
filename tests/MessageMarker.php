<?php

declare(strict_types=1);

namespace Wolfcharaa\ClassDiscovery\Tests;

#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::IS_REPEATABLE)]
final class MessageMarker
{
    public static int $instances = 0;

    public function __construct(public readonly string $name)
    {
        ++self::$instances;
    }
}
