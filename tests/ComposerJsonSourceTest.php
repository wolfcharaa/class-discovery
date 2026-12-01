<?php

declare(strict_types=1);

namespace Wolfcharaa\ClassDiscovery\Tests;

use Testo\Assert;
use Testo\Data\DataProvider;
use Testo\Test;
use Wolfcharaa\ClassDiscovery\ComposerJsonSource;
use Wolfcharaa\ClassDiscovery\DiscoveryEngine;
use Wolfcharaa\ClassDiscovery\DiscoveryFailed;
use Wolfcharaa\ClassDiscovery\DiscoveryPhase;

#[Test]
final class ComposerJsonSourceTest
{
    public function rejectsAMissingComposerManifestBeforeDispatch(): void
    {
        $listener = new RecordingListener();
        $failure = null;

        try {
            (new DiscoveryEngine())->run(
                [new ComposerJsonSource(__DIR__ . '/Fixtures/missing-composer.json')],
                [$listener],
            );
        } catch (DiscoveryFailed $caught) {
            $failure = $caught;
        }

        if (!$failure instanceof DiscoveryFailed) {
            throw new \LogicException('Expected a missing Composer manifest to fail discovery.');
        }
        Assert::same($failure->diagnostics()[0]->code, 'CD010');
        Assert::same($failure->diagnostics()[0]->phase, DiscoveryPhase::SourceCollection);
        Assert::same($failure->getPrevious() instanceof \InvalidArgumentException, true);
        Assert::string($failure->getPrevious()->getMessage())->contains('Composer manifest is not readable');
        Assert::same($listener->classes, []);
        Assert::same($listener->finalized, false);
    }

    /**
     * @param class-string<\Throwable> $causeClass
     * @param non-empty-string|null $causeMessage
     */
    #[DataProvider('invalidManifestDocuments')]
    public function rejectsInvalidProductionManifestShapesBeforeDispatch(
        string $contents,
        string $causeClass,
        ?string $causeMessage,
    ): void {
        $directory = sys_get_temp_dir() . '/class-discovery-composer-invalid-' . bin2hex(random_bytes(8));
        if (!mkdir($directory, 0o700)
            || !mkdir($directory . '/src', 0o700)
            || !mkdir($directory . '/vendor', 0o700)) {
            throw new \RuntimeException('Could not create invalid Composer fixture directories.');
        }
        $manifest = $directory . '/composer.json';
        if (file_put_contents($manifest, $contents) === false) {
            throw new \RuntimeException('Could not write an invalid Composer fixture.');
        }
        $listener = new RecordingListener();
        $failure = null;

        try {
            (new DiscoveryEngine())->run([new ComposerJsonSource($manifest)], [$listener]);
        } catch (DiscoveryFailed $caught) {
            $failure = $caught;
        } finally {
            unlink($manifest);
            rmdir($directory . '/vendor');
            rmdir($directory . '/src');
            rmdir($directory);
        }

        if (!$failure instanceof DiscoveryFailed) {
            throw new \LogicException('Expected an invalid Composer manifest to fail discovery.');
        }
        $diagnostic = $failure->diagnostics()[0];
        $cause = $failure->getPrevious();
        Assert::same($diagnostic->code, 'CD010');
        Assert::same($diagnostic->phase, DiscoveryPhase::SourceCollection);
        Assert::same($diagnostic->causeClass, $causeClass);
        Assert::same($cause instanceof $causeClass, true);
        if ($causeMessage !== null) {
            Assert::string($cause->getMessage())->contains($causeMessage);
        }
        Assert::same($listener->classes, []);
        Assert::same($listener->finalized, false);
    }

    /** @return iterable<string, array{string, class-string<\Throwable>, non-empty-string|null}> */
    public static function invalidManifestDocuments(): iterable
    {
        yield 'invalid JSON' => ['{broken', \JsonException::class, null];
        yield 'manifest root is a list' => [
            json_encode([], JSON_THROW_ON_ERROR),
            \InvalidArgumentException::class,
            'manifest root must be an object',
        ];
        yield 'autoload is a list' => [
            json_encode(['autoload' => []], JSON_THROW_ON_ERROR),
            \InvalidArgumentException::class,
            'production autoload must be an object',
        ];
        yield 'production roots are absent' => [
            json_encode(['autoload' => new \stdClass()], JSON_THROW_ON_ERROR),
            \InvalidArgumentException::class,
            'must contain psr-4 or classmap roots',
        ];
        yield 'psr-4 is a list' => [
            json_encode(['autoload' => ['psr-4' => []]], JSON_THROW_ON_ERROR),
            \InvalidArgumentException::class,
            'autoload.psr-4 must be an object',
        ];
        yield 'psr-4 prefix has no separator' => [
            json_encode(['autoload' => ['psr-4' => ['Broken' => 'src']]], JSON_THROW_ON_ERROR),
            \InvalidArgumentException::class,
            'prefix must be empty or end with a namespace separator',
        ];
        yield 'psr-4 paths are empty' => [
            json_encode(['autoload' => ['psr-4' => ['App\\' => []]]], JSON_THROW_ON_ERROR),
            \InvalidArgumentException::class,
            'must map to at least one path',
        ];
        yield 'psr-4 path has wrong type' => [
            json_encode(['autoload' => ['psr-4' => ['App\\' => false]]], JSON_THROW_ON_ERROR),
            \InvalidArgumentException::class,
            'must map to at least one path',
        ];
        yield 'classmap has wrong type' => [
            json_encode(['autoload' => ['classmap' => false]], JSON_THROW_ON_ERROR),
            \InvalidArgumentException::class,
            'autoload.classmap must be a string or list',
        ];
        yield 'classmap entry has wrong type' => [
            json_encode(['autoload' => ['classmap' => [false]]], JSON_THROW_ON_ERROR),
            \InvalidArgumentException::class,
            'Every classmap path must be a string',
        ];
        yield 'classmap wildcard has no matches' => [
            json_encode(['autoload' => ['classmap' => ['packages/*/src']]], JSON_THROW_ON_ERROR),
            \InvalidArgumentException::class,
            'does not match an existing file or directory',
        ];
        yield 'exclusions have wrong type' => [
            json_encode(['autoload' => ['classmap' => ['src'], 'exclude-from-classmap' => false]], JSON_THROW_ON_ERROR),
            \InvalidArgumentException::class,
            'exclude-from-classmap must be a string or list',
        ];
        yield 'exclusion is empty' => [
            json_encode(['autoload' => ['classmap' => ['src'], 'exclude-from-classmap' => ['']]], JSON_THROW_ON_ERROR),
            \InvalidArgumentException::class,
            'Every exclusion must be a non-empty string',
        ];
        yield 'config is not an object' => [
            json_encode(['autoload' => ['classmap' => ['src']], 'config' => []], JSON_THROW_ON_ERROR),
            \InvalidArgumentException::class,
            'Composer config must be an object',
        ];
        yield 'vendor directory is empty' => [
            json_encode([
                'autoload' => ['classmap' => ['src']],
                'config' => ['vendor-dir' => ''],
            ], JSON_THROW_ON_ERROR),
            \InvalidArgumentException::class,
            'config.vendor-dir must be a non-empty string',
        ];
        yield 'all roots are inside vendor' => [
            json_encode(['autoload' => ['classmap' => ['vendor']]], JSON_THROW_ON_ERROR),
            \InvalidArgumentException::class,
            'roots resolve only inside the vendor directory',
        ];
    }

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
