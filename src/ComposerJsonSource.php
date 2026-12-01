<?php

declare(strict_types=1);

namespace Wolfcharaa\ClassDiscovery;

use Wolfcharaa\ClassDiscovery\Internal\ClassMapScanner;

/**
 * Discovers declarations from one explicit Composer manifest.
 *
 * Only production `autoload.psr-4`, `autoload.classmap`, and
 * `autoload.exclude-from-classmap` entries are read. Dependencies and
 * `autoload-dev` are never selected implicitly. Every discovered symbol is
 * later loaded from the exact canonical file found during this scan. Composer
 * classmap `*` paths, exclusion wildcards, multiple PSR-4 roots, up-level
 * relative paths, and the manifest/default vendor directory are respected.
 * Nested symlink directories are deliberately not followed; an explicitly
 * selected symlink root resolves to its canonical target.
 */
final readonly class ComposerJsonSource implements DescribedDiscoverySource
{
    public function __construct(private string $composerJsonPath) {}

    public function collect(SourceCollector $collector): void
    {
        $plan = $this->plan();
        $result = ClassMapScanner::scan($plan['roots'], $plan['excludes']);

        $collector->resource($plan['manifest']);
        foreach ($plan['roots'] as $root) {
            $collector->resource($root, is_dir($root));
        }
        foreach ($result['files'] as $file) {
            $collector->resource($file);
        }
        foreach ($result['map'] as $symbol => $path) {
            $path = SourceCollector::canonicalPath($path);
            if (!$this->validPath($symbol, $path, $plan['psr4'], $plan['classmap'])) {
                throw new \InvalidArgumentException('Declaration does not satisfy its production autoload mapping: ' . $symbol);
            }
            $collector->path($symbol, $path);
        }
    }

    public function describe(): DiscoverySourceDescription
    {
        $plan = $this->plan();

        return new DiscoverySourceDescription(
            configurationFingerprint: hash('sha256', json_encode([
                'schema' => 1,
                'source' => self::class,
                'manifest' => $plan['manifest'],
                'psr4' => $plan['psr4'],
                'classmap' => $plan['classmap'],
                'roots' => $plan['roots'],
                'excludes' => $plan['excludes'],
            ], JSON_THROW_ON_ERROR)),
            resources: [
                new DiscoveryResource($plan['manifest'], false),
                ...array_map(
                    static fn(string $root): DiscoveryResource => new DiscoveryResource($root, is_dir($root)),
                    $plan['roots'],
                ),
            ],
        );
    }

    /**
     * @return array{
     *     manifest: string,
     *     roots: non-empty-list<string>,
     *     psr4: list<array{prefix: string, root: string}>,
     *     classmap: list<string>,
     *     excludes: non-empty-list<string>
     * }
     */
    private function plan(): array
    {
        $manifest = SourceCollector::canonicalPath($this->composerJsonPath);
        if (!is_file($manifest) || !is_readable($manifest)) {
            throw new \InvalidArgumentException('Composer manifest is not readable: ' . $manifest);
        }
        $json = file_get_contents($manifest);
        if ($json === false) {
            throw new \InvalidArgumentException('Composer manifest is not readable: ' . $manifest);
        }
        $document = json_decode($json, false, 512, JSON_THROW_ON_ERROR);
        if (!$document instanceof \stdClass) {
            throw new \InvalidArgumentException('Composer manifest root must be an object: ' . $manifest);
        }
        $autoload = $document->autoload ?? null;
        if (!$autoload instanceof \stdClass) {
            throw new \InvalidArgumentException('Composer production autoload must be an object.');
        }
        $autoload = get_object_vars($autoload);

        $base = \dirname($manifest);
        $psr4 = $this->psr4($autoload['psr-4'] ?? new \stdClass(), $base);
        $classmap = $this->classmap($autoload['classmap'] ?? [], $base);
        if ($psr4 === [] && $classmap === []) {
            throw new \InvalidArgumentException('Composer production autoload must contain psr-4 or classmap roots.');
        }
        $roots = $classmap;
        foreach ($psr4 as $mapping) {
            $roots[] = $mapping['root'];
        }
        $roots = array_values(array_unique($roots));
        $vendorDirectory = $this->vendorDirectory($document, $base);
        $roots = array_values(array_filter(
            $roots,
            fn(string $root): bool => !$this->inside($root, $vendorDirectory),
        ));
        if ($roots === []) {
            throw new \InvalidArgumentException('Composer production autoload roots resolve only inside the vendor directory.');
        }
        $excludes = $this->excludes($autoload['exclude-from-classmap'] ?? [], $base);
        $excludes[] = $vendorDirectory;

        return [
            'manifest' => $manifest,
            'roots' => $roots,
            'psr4' => $psr4,
            'classmap' => $classmap,
            'excludes' => $excludes,
        ];
    }

    /**
     * @return list<array{prefix: string, root: string}>
     */
    private function psr4(mixed $value, string $base): array
    {
        if (!$value instanceof \stdClass) {
            throw new \InvalidArgumentException('autoload.psr-4 must be an object.');
        }
        $mappings = [];
        foreach (get_object_vars($value) as $prefix => $paths) {
            if (!\is_string($prefix) || ($prefix !== '' && !str_ends_with($prefix, '\\'))) {
                throw new \InvalidArgumentException('Every PSR-4 prefix must be empty or end with a namespace separator.');
            }
            $paths = \is_string($paths) ? [$paths] : $paths;
            if (!\is_array($paths) || $paths === []) {
                throw new \InvalidArgumentException('Every PSR-4 prefix must map to at least one path.');
            }
            foreach ($paths as $path) {
                if (!\is_string($path)) {
                    throw new \InvalidArgumentException('Every PSR-4 path must be a string.');
                }
                $root = $this->absolute($path, $base);
                if (!is_dir($root)) {
                    throw new \InvalidArgumentException('PSR-4 directory does not exist: ' . $root);
                }
                $mappings[] = ['prefix' => $prefix, 'root' => $root];
            }
        }

        return $mappings;
    }

    /**
     * @return list<string>
     */
    private function classmap(mixed $value, string $base): array
    {
        $paths = \is_string($value) ? [$value] : $value;
        if (!\is_array($paths)) {
            throw new \InvalidArgumentException('autoload.classmap must be a string or list.');
        }
        $roots = [];
        foreach ($paths as $path) {
            if (!\is_string($path)) {
                throw new \InvalidArgumentException('Every classmap path must be a string.');
            }
            $pattern = $this->absolute($path, $base);
            $matches = str_contains($pattern, '*') ? glob($pattern, GLOB_NOSORT) : [$pattern];
            if ($matches === false || $matches === []) {
                throw new \InvalidArgumentException('Classmap path does not match an existing file or directory: ' . $pattern);
            }
            sort($matches, SORT_STRING);
            foreach ($matches as $root) {
                $root = SourceCollector::canonicalPath($root);
                if (!file_exists($root)) {
                    throw new \InvalidArgumentException('Classmap path does not exist: ' . $root);
                }
                $roots[] = $root;
            }
        }

        return array_values(array_unique($roots));
    }

    /**
     * @return list<string>
     */
    private function excludes(mixed $value, string $base): array
    {
        $patterns = \is_string($value) ? [$value] : $value;
        if (!\is_array($patterns)) {
            throw new \InvalidArgumentException('autoload.exclude-from-classmap must be a string or list.');
        }

        return array_values(array_map(function (mixed $pattern) use ($base): string {
            if (!\is_string($pattern) || $pattern === '') {
                throw new \InvalidArgumentException('Every exclusion must be a non-empty string.');
            }

            return $this->absolute(ltrim($pattern, '/\\'), $base);
        }, $patterns));
    }

    private function vendorDirectory(\stdClass $document, string $base): string
    {
        $config = $document->config ?? new \stdClass();
        if (!$config instanceof \stdClass) {
            throw new \InvalidArgumentException('Composer config must be an object when present.');
        }
        $vendorDirectory = $config->{'vendor-dir'} ?? 'vendor';
        if (!\is_string($vendorDirectory) || $vendorDirectory === '') {
            throw new \InvalidArgumentException('Composer config.vendor-dir must be a non-empty string when present.');
        }

        return $this->absolute($vendorDirectory, $base);
    }

    /**
     * @param class-string $symbol
     * @param list<array{prefix: string, root: string}> $psr4
     * @param list<string> $classmap
     */
    private function validPath(string $symbol, string $path, array $psr4, array $classmap): bool
    {
        foreach ($classmap as $root) {
            if ($path === $root || str_starts_with($path, rtrim($root, '/') . '/')) {
                return true;
            }
        }
        foreach ($psr4 as $mapping) {
            if (!str_starts_with($symbol, $mapping['prefix'])) {
                continue;
            }
            $relative = str_replace('\\', '/', substr($symbol, \strlen($mapping['prefix']))) . '.php';
            if ($path === rtrim($mapping['root'], '/') . '/' . $relative) {
                return true;
            }
        }

        return false;
    }

    private function absolute(string $path, string $base): string
    {
        return SourceCollector::canonicalPath($this->isAbsolute($path) ? $path : $base . '/' . $path);
    }

    private function isAbsolute(string $path): bool
    {
        return str_starts_with($path, '/')
            || str_starts_with($path, '\\')
            || preg_match('{^[A-Za-z]:[\\\/]}', $path) === 1;
    }

    private function inside(string $path, string $directory): bool
    {
        return $path === $directory || str_starts_with($path, rtrim($directory, '/') . '/');
    }
}
