<?php

declare(strict_types=1);

namespace Wolfcharaa\ClassDiscovery\Tests;

use Testo\Assert;
use Testo\Expect;
use Testo\Test;
use Wolfcharaa\ClassDiscovery\ClassAttributeTarget;
use Wolfcharaa\ClassDiscovery\ComposerJsonSource;
use Wolfcharaa\ClassDiscovery\DiscoveredClass;
use Wolfcharaa\ClassDiscovery\DiscoveryEngine;
use Wolfcharaa\ClassDiscovery\DiscoveryListener;
use Wolfcharaa\ClassDiscovery\DiscoveryResource;
use Wolfcharaa\ClassDiscovery\DiscoverySourceDescription;
use Wolfcharaa\ClassDiscovery\ExplicitRootSource;
use Wolfcharaa\ClassDiscovery\MatchCollection;

#[ClassAttributeTarget(MessageMarker::class)]
final class DescriptionRecordingListener implements DiscoveryListener
{
    public function listen(DiscoveredClass $class, MatchCollection $matches): void {}

    public function finalize(): void {}
}

#[Test]
final class DiscoverySourceDescriptionTest
{
    public function normalizesSortsAndDeduplicatesResources(): void
    {
        $description = new DiscoverySourceDescription('fixture-v1', [
            new DiscoveryResource(__DIR__ . '/Fixtures/CustomSource/../CustomSource/resource.txt', false),
            new DiscoveryResource(__DIR__ . '/Fixtures/CustomSource', true),
            new DiscoveryResource(__DIR__ . '/Fixtures/CustomSource/resource.txt', false),
        ]);

        Assert::same($description->configurationFingerprint, 'fixture-v1');
        Assert::same(
            array_map(
                static fn(DiscoveryResource $resource): array => [$resource->path, $resource->directory],
                $description->resources,
            ),
            [
                [realpath(__DIR__ . '/Fixtures/CustomSource'), true],
                [realpath(__DIR__ . '/Fixtures/CustomSource/resource.txt'), false],
            ],
        );
    }

    public function rejectsAnEmptyConfigurationFingerprint(): never
    {
        Expect::exception(\InvalidArgumentException::class)
            ->withMessageContaining('configuration fingerprint must not be empty');

        new DiscoverySourceDescription(' ', []);

        throw new \LogicException('Expected an empty configuration fingerprint to be rejected.');
    }

    public function describesExplicitRootsWithoutCataloguingTheirDeclarations(): void
    {
        $directory = $this->temporaryDirectory('explicit-description');
        $firstPhp = $directory . '/First.php';
        $secondPhp = $directory . '/Second.php';
        $duplicateDeclaration = '<?php namespace RuntimeDescription; final class Duplicate {}';
        if (file_put_contents($firstPhp, $duplicateDeclaration) === false
            || file_put_contents($secondPhp, $duplicateDeclaration) === false) {
            throw new \RuntimeException('Could not write duplicate PHP source fixtures.');
        }

        try {
            $description = (new ExplicitRootSource([$directory]))->describe();

            Assert::string($description->configurationFingerprint)->matchesRegex('/^[a-f0-9]{64}$/');
            Assert::same(
                array_map(
                    static fn(DiscoveryResource $resource): array => [$resource->path, $resource->directory],
                    $description->resources,
                ),
                [[realpath($directory), true]],
            );
        } finally {
            unlink($firstPhp);
            unlink($secondPhp);
            rmdir($directory);
        }
    }

    public function preservesExplicitRootOrderInTheConfigurationFingerprint(): void
    {
        $first = realpath(__DIR__ . '/Fixtures/ComposerMultipleRoots/src-one');
        $second = realpath(__DIR__ . '/Fixtures/ComposerMultipleRoots/src-two');
        if (!\is_string($first) || !\is_string($second)) {
            throw new \LogicException('Expected source description fixture roots to exist.');
        }

        $forward = (new ExplicitRootSource([$first, $second]))->describe();
        $reverse = (new ExplicitRootSource([$second, $first]))->describe();

        Assert::notSame($forward->configurationFingerprint, $reverse->configurationFingerprint);
        Assert::same(
            array_map(
                static fn(DiscoveryResource $resource): array => [$resource->path, $resource->directory],
                $forward->resources,
            ),
            array_map(
                static fn(DiscoveryResource $resource): array => [$resource->path, $resource->directory],
                $reverse->resources,
            ),
        );
    }

    public function detectsNewComposerWildcardRootsWithoutParsingPhpFiles(): void
    {
        $directory = $this->temporaryDirectory('composer-description');
        $packages = $directory . '/packages';
        $first = $packages . '/first/src';
        $second = $packages . '/second/src';
        foreach ([$packages, \dirname($first), $first] as $path) {
            if (!mkdir($path)) {
                throw new \RuntimeException('Could not create a Composer description fixture directory.');
            }
        }
        $manifest = $directory . '/composer.json';
        $firstPhp = $first . '/Duplicate.php';
        $duplicateDeclaration = '<?php namespace RuntimeComposerDescription; final class Duplicate {}';
        $document = json_encode([
            'autoload' => ['classmap' => ['packages/*/src']],
        ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);
        if (file_put_contents($manifest, $document) === false
            || file_put_contents($firstPhp, $duplicateDeclaration) === false) {
            throw new \RuntimeException('Could not write Composer description fixtures.');
        }

        $source = new ComposerJsonSource($manifest);

        try {
            $before = $source->describe();
            if (!mkdir(\dirname($second)) || !mkdir($second)) {
                throw new \RuntimeException('Could not add the second wildcard root.');
            }
            $secondPhp = $second . '/Duplicate.php';
            if (file_put_contents($secondPhp, $duplicateDeclaration) === false) {
                throw new \RuntimeException('Could not write the second duplicate PHP fixture.');
            }
            $after = $source->describe();

            Assert::notSame($before->configurationFingerprint, $after->configurationFingerprint);
            Assert::count($before->resources, 2);
            Assert::count($after->resources, 3);
            Assert::same(
                array_map(
                    static fn(DiscoveryResource $resource): string => $resource->path,
                    $after->resources,
                ),
                [realpath($manifest), realpath($first), realpath($second)],
            );
        } finally {
            if (isset($secondPhp) && is_file($secondPhp)) {
                unlink($secondPhp);
            }
            foreach ([$firstPhp, $manifest] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
            foreach ([$second, \dirname($second), $first, \dirname($first), $packages, $directory] as $path) {
                if (is_dir($path)) {
                    rmdir($path);
                }
            }
        }
    }

    public function describedComposerResourcesRemainPartOfASuccessfulDiscoveryReport(): void
    {
        $source = new ComposerJsonSource(__DIR__ . '/Fixtures/ComposerMultipleRoots/composer.json');
        $description = $source->describe();

        $report = (new DiscoveryEngine())->run([$source], [new DescriptionRecordingListener()]);
        $reported = array_map(
            static fn(DiscoveryResource $resource): array => [$resource->path, $resource->directory],
            $report->resources,
        );

        foreach ($description->resources as $resource) {
            Assert::contains($reported, [$resource->path, $resource->directory]);
        }
    }

    private function temporaryDirectory(string $scope): string
    {
        $directory = sys_get_temp_dir() . '/class-discovery-' . $scope . '-' . bin2hex(random_bytes(8));
        if (!mkdir($directory, 0o700)) {
            throw new \RuntimeException('Could not create a source description fixture directory.');
        }

        return $directory;
    }
}
