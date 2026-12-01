<?php

declare(strict_types=1);

namespace Wolfcharaa\ClassDiscovery;

use Wolfcharaa\ClassDiscovery\Internal\ClassMapScanner;

/** Discovers declarations from an explicit ordered set of files or directories. */
final readonly class ExplicitRootSource implements DescribedDiscoverySource
{
    /** @param list<string> $roots */
    public function __construct(private array $roots) {}

    public function collect(SourceCollector $collector): void
    {
        $roots = $this->normalizedRoots();
        $result = ClassMapScanner::scan($roots);
        foreach ($roots as $root) {
            $collector->resource($root, is_dir($root));
        }
        foreach ($result['files'] as $file) {
            $collector->resource($file);
        }
        foreach ($result['map'] as $symbol => $path) {
            $collector->path($symbol, SourceCollector::canonicalPath($path));
        }
    }

    public function describe(): DiscoverySourceDescription
    {
        $roots = $this->normalizedRoots();

        return new DiscoverySourceDescription(
            configurationFingerprint: hash('sha256', json_encode([
                'schema' => 1,
                'source' => self::class,
                'roots' => $roots,
            ], JSON_THROW_ON_ERROR)),
            resources: array_map(
                static fn(string $root): DiscoveryResource => new DiscoveryResource($root, is_dir($root)),
                $roots,
            ),
        );
    }

    /** @return non-empty-list<string> */
    private function normalizedRoots(): array
    {
        if ($this->roots === []) {
            throw new \InvalidArgumentException('ExplicitRootSource requires at least one root.');
        }

        $roots = [];
        foreach ($this->roots as $root) {
            $root = SourceCollector::canonicalPath($root);
            if (!file_exists($root)) {
                throw new \InvalidArgumentException('Discovery root does not exist: ' . $root);
            }
            $roots[] = $root;
        }

        return $roots;
    }
}
