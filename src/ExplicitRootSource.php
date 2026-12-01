<?php

declare(strict_types=1);

namespace Wolfcharaa\ClassDiscovery;

use Wolfcharaa\ClassDiscovery\Internal\ClassMapScanner;

/** Discovers declarations from an explicit ordered set of files or directories. */
final readonly class ExplicitRootSource implements DiscoverySource
{
    /** @param list<string> $roots */
    public function __construct(private array $roots) {}

    public function collect(SourceCollector $collector): void
    {
        if ($this->roots === []) {
            throw new \InvalidArgumentException('ExplicitRootSource requires at least one root.');
        }
        $result = ClassMapScanner::scan($this->roots);
        foreach ($this->roots as $root) {
            $collector->resource($root, is_dir($root));
        }
        foreach ($result['files'] as $file) {
            $collector->resource($file);
        }
        foreach ($result['map'] as $symbol => $path) {
            $collector->path($symbol, SourceCollector::canonicalPath($path));
        }
    }
}
