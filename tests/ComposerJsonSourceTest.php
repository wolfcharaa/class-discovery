<?php

declare(strict_types=1);

namespace Wolfcharaa\ClassDiscovery\Tests;

use Testo\Assert;
use Testo\Test;
use Wolfcharaa\ClassDiscovery\ComposerJsonSource;
use Wolfcharaa\ClassDiscovery\DiscoveryEngine;

#[Test]
final class ComposerJsonSourceTest
{
    public function expandsClassmapWildcardsAndExcludesTheConfiguredVendorDirectory(): void
    {
        $listener = new RecordingListener();

        $report = (new DiscoveryEngine())->run(
            [new ComposerJsonSource(__DIR__ . '/Fixtures/ComposerWildcardProject/composer.json')],
            [$listener],
        );

        Assert::same($listener->classes, [
            Fixtures\ComposerWildcardProject\First\FirstWildcardCandidate::class,
            Fixtures\ComposerWildcardProject\Second\SecondWildcardCandidate::class,
        ]);
        Assert::same($report->cataloguedSymbolCount, 2);
    }

    public function normalizesUpLevelClassmapRootsAndExclusions(): void
    {
        $listener = new RecordingListener();

        $report = (new DiscoveryEngine())->run(
            [new ComposerJsonSource(__DIR__ . '/Fixtures/ComposerProject/config/composer.json')],
            [$listener],
        );

        Assert::same($listener->classes, [Fixtures\ComposerProject\IncludedCandidate::class]);
        Assert::same($report->cataloguedSymbolCount, 1);
    }

    public function supportsMultiplePsr4RootsInDeclaredOrder(): void
    {
        $listener = new RecordingListener();

        $report = (new DiscoveryEngine())->run(
            [new ComposerJsonSource(__DIR__ . '/Fixtures/ComposerMultipleRoots/composer.json')],
            [$listener],
        );

        Assert::same($listener->classes, [
            Fixtures\ComposerMultipleRoots\FirstCandidate::class,
            Fixtures\ComposerMultipleRoots\SecondCandidate::class,
        ]);
        Assert::same($report->cataloguedSymbolCount, 2);
    }

    public function resolvesSelectedSymlinkRootsWithoutFollowingNestedDirectorySymlinks(): void
    {
        $base = sys_get_temp_dir() . '/class-discovery-symlink-' . bin2hex(random_bytes(6));
        $selectedTarget = $base . '/selected-target';
        $nestedTarget = $base . '/nested-target';
        $root = $base . '/root';
        $selectedLink = $base . '/selected';
        $nestedLink = $root . '/nested';
        $selectedFile = $selectedTarget . '/SelectedCandidate.php';
        $nestedFile = $nestedTarget . '/NestedCandidate.php';
        $manifest = $base . '/composer.json';

        foreach ([$base, $selectedTarget, $nestedTarget, $root] as $directory) {
            if (!mkdir($directory)) {
                throw new \RuntimeException('Could not create a symlink contract fixture directory.');
            }
        }

        try {
            $selectedCode = <<<'PHP'
                <?php

                namespace Wolfcharaa\ClassDiscovery\Tests\RuntimeSymlink;

                #[\Wolfcharaa\ClassDiscovery\Tests\MessageMarker('selected')]
                final class SelectedCandidate {}
                PHP;
            $nestedCode = <<<'PHP'
                <?php

                namespace Wolfcharaa\ClassDiscovery\Tests\RuntimeSymlink;

                #[\Wolfcharaa\ClassDiscovery\Tests\MessageMarker('nested')]
                final class NestedCandidate {}
                PHP;
            $document = json_encode([
                'autoload' => ['classmap' => ['selected', 'root']],
            ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);
            if (file_put_contents($selectedFile, $selectedCode) === false
                || file_put_contents($nestedFile, $nestedCode) === false
                || file_put_contents($manifest, $document) === false
                || !symlink($selectedTarget, $selectedLink)
                || !symlink($nestedTarget, $nestedLink)) {
                throw new \RuntimeException('Could not create the symlink contract fixture.');
            }

            $listener = new RecordingListener();
            $report = (new DiscoveryEngine())->run(
                [new ComposerJsonSource($manifest)],
                [$listener],
            );

            Assert::same($listener->classes, [
                'Wolfcharaa\ClassDiscovery\Tests\RuntimeSymlink\SelectedCandidate',
            ]);
            Assert::same($report->cataloguedSymbolCount, 1);
        } finally {
            foreach ([$nestedLink, $selectedLink, $manifest, $nestedFile, $selectedFile] as $path) {
                if (is_link($path) || is_file($path)) {
                    unlink($path);
                }
            }
            foreach ([$root, $nestedTarget, $selectedTarget, $base] as $directory) {
                if (is_dir($directory)) {
                    rmdir($directory);
                }
            }
        }
    }
}
