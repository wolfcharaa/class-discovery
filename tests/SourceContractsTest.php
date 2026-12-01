<?php

declare(strict_types=1);

namespace Wolfcharaa\ClassDiscovery\Tests;

use Testo\Assert;
use Testo\Test;
use Wolfcharaa\ClassDiscovery\ClassAttributeTarget;
use Wolfcharaa\ClassDiscovery\DiscoveredClass;
use Wolfcharaa\ClassDiscovery\DiscoveryEngine;
use Wolfcharaa\ClassDiscovery\DiscoveryFailed;
use Wolfcharaa\ClassDiscovery\DiscoveryListener;
use Wolfcharaa\ClassDiscovery\DiscoverySource;
use Wolfcharaa\ClassDiscovery\MatchCollection;
use Wolfcharaa\ClassDiscovery\SourceCollector;

#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class SourceContractMarker
{
    public function __construct(public string $name) {}
}

#[ClassAttributeTarget(SourceContractMarker::class)]
final class SourceContractListener implements DiscoveryListener
{
    /** @var list<string> */
    public array $classes = [];

    public function listen(DiscoveredClass $class, MatchCollection $matches): void
    {
        $this->classes[] = $class->name();
    }

    public function finalize(): void {}
}

final class ContractSource implements DiscoverySource
{
    public ?SourceCollector $collector = null;

    public function collect(SourceCollector $collector): void
    {
        $this->collector = $collector;
        $collector->path(
            Fixtures\CustomSource\PathCandidate::class,
            __DIR__ . '/Fixtures/CustomSource/PathCandidate.php',
        );
        $collector->autoload(Fixtures\CustomSource\AutoloadCandidate::class);
        $collector->resource(__DIR__ . '/Fixtures/CustomSource/resource.txt');
    }
}

final readonly class DuplicateContractSource implements DiscoverySource
{
    public function collect(SourceCollector $collector): void
    {
        $path = __DIR__ . '/Fixtures/CustomSource/PathCandidate.php';
        $collector->path(Fixtures\CustomSource\PathCandidate::class, $path);
        $collector->path(Fixtures\CustomSource\PathCandidate::class, $path);
    }
}

final readonly class ConflictingContractSource implements DiscoverySource
{
    public function collect(SourceCollector $collector): void
    {
        $collector->path(
            Fixtures\CustomSource\PathCandidate::class,
            __DIR__ . '/Fixtures/CustomSource/PathCandidate.php',
        );
        $collector->autoload(Fixtures\CustomSource\PathCandidate::class);
    }
}

#[Test]
final class SourceContractsTest
{
    public function supportsASealedCustomSourceContract(): void
    {
        $source = new ContractSource();
        $listener = new SourceContractListener();

        $report = (new DiscoveryEngine())->run([$source], [$listener]);

        Assert::same($listener->classes, [
            Fixtures\CustomSource\AutoloadCandidate::class,
            Fixtures\CustomSource\PathCandidate::class,
        ]);
        Assert::same($report->cataloguedSymbolCount, 2);
        Assert::same(array_map(
            static fn($resource): string => $resource->path,
            $report->resources,
        ), [
            SourceCollector::canonicalPath(__DIR__ . '/Fixtures/CustomSource/AutoloadCandidate.php'),
            SourceCollector::canonicalPath(__DIR__ . '/Fixtures/CustomSource/PathCandidate.php'),
            SourceCollector::canonicalPath(__DIR__ . '/Fixtures/CustomSource/resource.txt'),
        ]);

        $failure = null;

        try {
            $source->collector?->autoload(DiscoveryEngine::class);
        } catch (\LogicException $cause) {
            $failure = $cause;
        }
        Assert::same($failure instanceof \LogicException, true);
    }

    public function collapsesAnExactDuplicateCandidate(): void
    {
        $report = (new DiscoveryEngine())->run(
            [new DuplicateContractSource()],
            [new SourceContractListener()],
        );

        Assert::same($report->cataloguedSymbolCount, 1);
        Assert::same($report->callbackCount, 1);
    }

    public function rejectsConflictingCandidateModesBeforeDispatch(): void
    {
        $listener = new SourceContractListener();
        $failure = null;

        try {
            (new DiscoveryEngine())->run([new ConflictingContractSource()], [$listener]);
        } catch (DiscoveryFailed $cause) {
            $failure = $cause;
        }

        Assert::same($failure?->diagnostics()[0]->code, 'CD020');
        Assert::same($listener->classes, []);
    }

    public function normalizesPortableCandidatePathsLexically(): void
    {
        Assert::same(SourceCollector::canonicalPath('C:\project\src\..\lib'), 'C:/project/lib');
        Assert::same(SourceCollector::canonicalPath('/project/src/../lib'), '/project/lib');
    }
}
