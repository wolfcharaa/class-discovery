<?php

declare(strict_types=1);

namespace Wolfcharaa\ClassDiscovery;

final readonly class DiscoveredClass
{
    /** @param \ReflectionClass<object> $reflection */
    public function __construct(
        public \ReflectionClass $reflection,
        public string $sourcePath,
    ) {}

    /** @return class-string */
    public function name(): string
    {
        return $this->reflection->getName();
    }
}
