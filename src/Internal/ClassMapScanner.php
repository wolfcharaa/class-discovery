<?php

declare(strict_types=1);

namespace Wolfcharaa\ClassDiscovery\Internal;

use Composer\ClassMapGenerator\ClassMapGenerator;
use Wolfcharaa\ClassDiscovery\SourceCollector;

/** @internal */
final class ClassMapScanner
{
    /**
     * @param non-empty-list<string> $roots
     * @param list<string> $excludePatterns
     * @return array{map: array<class-string, string>, files: list<string>}
     */
    public static function scan(array $roots, array $excludePatterns = []): array
    {
        $files = [];
        foreach ($roots as $root) {
            $root = SourceCollector::canonicalPath($root);
            if (self::excluded($root, $excludePatterns)) {
                continue;
            }
            if (is_file($root)) {
                if (self::isPhp($root) && !self::excluded($root, $excludePatterns)) {
                    $files[] = $root;
                }

                continue;
            }
            if (!is_dir($root)) {
                throw new \InvalidArgumentException('Discovery root does not exist: ' . $root);
            }
            $directory = new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS);
            $filter = new \RecursiveCallbackFilterIterator(
                $directory,
                static function (\SplFileInfo $file) use ($excludePatterns): bool {
                    if ($file->isLink()) {
                        return false;
                    }

                    return !self::excluded(SourceCollector::canonicalPath($file->getPathname()), $excludePatterns);
                },
            );
            $iterator = new \RecursiveIteratorIterator($filter);
            foreach ($iterator as $file) {
                if (!$file instanceof \SplFileInfo || !$file->isFile()) {
                    continue;
                }
                $path = SourceCollector::canonicalPath($file->getPathname());
                if (self::isPhp($path) && !self::excluded($path, $excludePatterns)) {
                    $files[] = $path;
                }
            }
        }
        $files = array_values(array_unique($files));
        sort($files, SORT_STRING);

        $generator = new ClassMapGenerator(['php', 'inc']);
        $generator->scanPaths(array_map(static fn(string $file): \SplFileInfo => new \SplFileInfo($file), $files));
        $classMap = $generator->getClassMap();
        $ambiguous = $classMap->getAmbiguousClasses(false);
        if ($ambiguous !== []) {
            $symbol = array_key_first($ambiguous);

            throw new \InvalidArgumentException('The same symbol is declared by multiple files: ' . $symbol);
        }
        $map = $classMap->getMap();
        ksort($map, SORT_STRING);

        return ['map' => $map, 'files' => $files];
    }

    private static function isPhp(string $path): bool
    {
        return \in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['php', 'inc'], true);
    }

    /** @param list<string> $patterns */
    private static function excluded(string $path, array $patterns): bool
    {
        foreach ($patterns as $pattern) {
            $quoted = preg_quote(rtrim($pattern, '/'), '{');
            $quoted = str_replace(['\*\*', '\*'], ['.+?', '[^/]+?'], $quoted);
            if (preg_match('{^' . $quoted . '($|/)}', $path) === 1) {
                return true;
            }
        }

        return false;
    }
}
