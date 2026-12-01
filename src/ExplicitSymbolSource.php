<?php

declare(strict_types=1);

namespace Wolfcharaa\ClassDiscovery;

/** Resolves an explicit ordered symbol list through the active autoloader. */
final readonly class ExplicitSymbolSource implements DiscoverySource
{
    /** @param list<class-string> $symbols */
    public function __construct(private array $symbols) {}

    public function collect(SourceCollector $collector): void
    {
        if ($this->symbols === []) {
            throw new \InvalidArgumentException('ExplicitSymbolSource requires at least one symbol.');
        }
        foreach ($this->symbols as $symbol) {
            $collector->autoload($symbol);
        }
    }
}
