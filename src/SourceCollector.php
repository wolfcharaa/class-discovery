<?php

declare(strict_types=1);

namespace Wolfcharaa\ClassDiscovery;

/**
 * Collects static candidates and freshness resources from a `DiscoverySource`.
 *
 * Paths are canonicalized at ingress. A source may call these methods only
 * during `DiscoverySource::collect()`; retained collectors reject later
 * mutation so the catalog and successful report remain deterministic.
 */
final class SourceCollector
{
    /** @var list<SourceCandidate> */
    private array $candidates = [];

    /** @var array<string, DiscoveryResource> */
    private array $resources = [];

    private bool $sealed = false;

    /** @param class-string $symbol */
    public function path(string $symbol, string $sourcePath): void
    {
        $this->assertOpen();
        if ($sourcePath === '') {
            throw new \InvalidArgumentException('A path-backed candidate requires a non-empty source path.');
        }

        $this->candidates[] = new SourceCandidate($symbol, self::canonicalPath($sourcePath));
    }

    /** @param class-string $symbol */
    public function autoload(string $symbol): void
    {
        $this->assertOpen();
        $this->candidates[] = new SourceCandidate($symbol, null);
    }

    public function resource(string $path, bool $directory = false): void
    {
        $this->assertOpen();
        $this->addResource($path, $directory);
    }

    /** @internal */
    public function seal(): void
    {
        $this->sealed = true;
    }

    /** @internal */
    public function observeResource(string $path, bool $directory = false): void
    {
        $this->addResource($path, $directory);
    }

    /**
     * @internal
     * @return list<SourceCandidate>
     */
    public function candidates(): array
    {
        return $this->candidates;
    }

    /**
     * @internal
     * @return list<DiscoveryResource>
     */
    public function resources(): array
    {
        $resources = array_values($this->resources);
        usort($resources, static fn(DiscoveryResource $a, DiscoveryResource $b): int => [$a->path, $a->directory] <=> [$b->path, $b->directory]);

        return $resources;
    }

    /** @internal */
    public static function canonicalPath(string $path): string
    {
        $real = realpath($path);

        return self::normalizePath(str_replace('\\', '/', $real === false ? $path : $real));
    }

    private function assertOpen(): void
    {
        if ($this->sealed) {
            throw new \LogicException('A source collector cannot be changed after source collection finishes.');
        }
    }

    private function addResource(string $path, bool $directory): void
    {
        if ($path === '') {
            throw new \InvalidArgumentException('A discovery resource path must not be empty.');
        }
        $canonical = self::canonicalPath($path);
        $this->resources[($directory ? 'd:' : 'f:') . $canonical] = new DiscoveryResource($canonical, $directory);
    }

    private static function normalizePath(string $path): string
    {
        $prefix = '';
        $minimumParts = 0;
        if (preg_match('{^[A-Za-z]:/}', $path) === 1) {
            $prefix = substr($path, 0, 3);
            $path = substr($path, 3);
        } elseif (str_starts_with($path, '//')) {
            $prefix = '//';
            $path = substr($path, 2);
            $minimumParts = 2;
        } elseif (str_starts_with($path, '/')) {
            $prefix = '/';
            $path = substr($path, 1);
        }

        $parts = [];
        foreach (explode('/', $path) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part === '..') {
                if (\count($parts) > $minimumParts && end($parts) !== '..') {
                    array_pop($parts);
                } elseif ($prefix === '') {
                    $parts[] = $part;
                }

                continue;
            }
            $parts[] = $part;
        }

        return $prefix . implode('/', $parts);
    }
}
