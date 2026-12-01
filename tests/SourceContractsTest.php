<?php

declare(strict_types=1);

namespace Wolfcharaa\ClassDiscovery\Tests;

use Testo\Assert;
use Testo\Data\DataProvider;
use Testo\Test;
use Wolfcharaa\ClassDiscovery\ClassAttributeTarget;
use Wolfcharaa\ClassDiscovery\DiscoveredClass;
use Wolfcharaa\ClassDiscovery\DiscoveryEngine;
use Wolfcharaa\ClassDiscovery\DiscoveryFailed;
use Wolfcharaa\ClassDiscovery\DiscoveryListener;
use Wolfcharaa\ClassDiscovery\DiscoveryPhase;
use Wolfcharaa\ClassDiscovery\DiscoverySource;
use Wolfcharaa\ClassDiscovery\ExplicitRootSource;
use Wolfcharaa\ClassDiscovery\ExplicitSymbolSource;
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

final readonly class MissingPathContractSource implements DiscoverySource
{
    public function collect(SourceCollector $collector): void
    {
        $collector->path(SourceContractsTest::class, __DIR__ . '/Fixtures/CustomSource/Missing.php');
    }
}

#[Test]
final class SourceContractsTest
{
    /** @param non-empty-string $causeMessage */
    #[DataProvider('invalidCollectionSources')]
    public function rejectsInvalidSourceConfigurationBeforeDispatch(
        DiscoverySource $source,
        string $causeMessage,
    ): void {
        $listener = new SourceContractListener();
        $failure = null;

        try {
            (new DiscoveryEngine())->run([$source], [$listener]);
        } catch (DiscoveryFailed $caught) {
            $failure = $caught;
        }

        if (!$failure instanceof DiscoveryFailed) {
            throw new \LogicException('Expected invalid source configuration to fail collection.');
        }
        $diagnostic = $failure->diagnostics()[0];
        Assert::same($diagnostic->code, 'CD010');
        Assert::same($diagnostic->phase, DiscoveryPhase::SourceCollection);
        Assert::same($failure->getPrevious() instanceof \InvalidArgumentException, true);
        Assert::string($failure->getPrevious()->getMessage())->contains($causeMessage);
        Assert::same($listener->classes, []);
    }

    /** @return iterable<string, array{DiscoverySource, non-empty-string}> */
    public static function invalidCollectionSources(): iterable
    {
        yield 'empty explicit roots' => [
            new ExplicitRootSource([]),
            'requires at least one root',
        ];
        yield 'missing explicit root' => [
            new ExplicitRootSource([__DIR__ . '/Fixtures/MissingRoot']),
            'Discovery root does not exist',
        ];
        yield 'empty explicit symbols' => [
            new ExplicitSymbolSource([]),
            'requires at least one symbol',
        ];
        yield 'empty catalogued path' => [
            new class implements DiscoverySource {
                public function collect(SourceCollector $collector): void
                {
                    $collector->path(SourceContractsTest::class, '');
                }
            },
            'requires a non-empty source path',
        ];
        yield 'empty resource path' => [
            new class implements DiscoverySource {
                public function collect(SourceCollector $collector): void
                {
                    $collector->resource('');
                }
            },
            'resource path must not be empty',
        ];
    }

    #[DataProvider('invalidLoadSources')]
    public function rejectsSymbolsThatCannotBeLoadedFromTheCatalog(DiscoverySource $source): void
    {
        $listener = new SourceContractListener();
        $failure = null;

        try {
            (new DiscoveryEngine())->run([$source], [$listener]);
        } catch (DiscoveryFailed $caught) {
            $failure = $caught;
        }

        if (!$failure instanceof DiscoveryFailed) {
            throw new \LogicException('Expected an invalid catalog symbol to fail loading.');
        }
        $diagnostic = $failure->diagnostics()[0];
        Assert::same($diagnostic->code, 'CD021');
        Assert::same($diagnostic->phase, DiscoveryPhase::Loading);
        Assert::same($diagnostic->causeClass, \RuntimeException::class);
        Assert::same($failure->getPrevious() instanceof \RuntimeException, true);
        Assert::same($listener->classes, []);
    }

    /** @return iterable<string, array{DiscoverySource}> */
    public static function invalidLoadSources(): iterable
    {
        yield 'catalogued file is missing' => [new MissingPathContractSource()];
        yield 'autoloaded symbol has no source file' => [new ExplicitSymbolSource([\stdClass::class])];
    }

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

    public function supportsASourceThatOnlyContributesFreshnessResources(): void
    {
        $source = new class implements DiscoverySource {
            public function collect(SourceCollector $collector): void
            {
                $collector->resource(__FILE__);
            }
        };
        $listener = new SourceContractListener();

        $report = (new DiscoveryEngine())->run([$source], [$listener]);

        Assert::same($report->cataloguedSymbolCount, 0);
        Assert::same($report->callbackCount, 0);
        Assert::same($report->finalizedListenerCount, 1);
        Assert::same($listener->classes, []);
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

    public function rejectsAmbiguousSymbolsDeclaredByMultipleFiles(): void
    {
        $directory = sys_get_temp_dir() . '/class-discovery-ambiguous-' . bin2hex(random_bytes(8));
        if (!mkdir($directory, 0o700)) {
            throw new \RuntimeException('Could not create the ambiguous class-map fixture directory.');
        }
        $symbol = 'RuntimeAmbiguous\Candidate' . bin2hex(random_bytes(4));
        $separator = strpos($symbol, '\\');
        if ($separator === false) {
            throw new \LogicException('The ambiguous fixture symbol must contain a namespace separator.');
        }
        $namespace = substr($symbol, 0, $separator);
        $class = substr($symbol, $separator + 1);
        $contents = '<?php namespace ' . $namespace . '; final class ' . $class . ' {}';
        $first = $directory . '/First.php';
        $second = $directory . '/Second.php';
        if (file_put_contents($first, $contents) === false
            || file_put_contents($second, $contents) === false) {
            throw new \RuntimeException('Could not write ambiguous class-map fixtures.');
        }
        $listener = new SourceContractListener();
        $failure = null;

        try {
            (new DiscoveryEngine())->run([new ExplicitRootSource([$directory])], [$listener]);
        } catch (DiscoveryFailed $caught) {
            $failure = $caught;
        } finally {
            unlink($first);
            unlink($second);
            rmdir($directory);
        }

        if (!$failure instanceof DiscoveryFailed) {
            throw new \LogicException('Expected duplicate symbol declarations to fail collection.');
        }
        Assert::same($failure->diagnostics()[0]->code, 'CD010');
        Assert::same($failure->diagnostics()[0]->phase, DiscoveryPhase::SourceCollection);
        Assert::same($failure->getPrevious() instanceof \InvalidArgumentException, true);
        Assert::string($failure->getPrevious()->getMessage())->contains('declared by multiple files');
        Assert::same($listener->classes, []);
    }

    public function normalizesPortableCandidatePathsLexically(): void
    {
        Assert::same(SourceCollector::canonicalPath('C:\project\src\..\lib'), 'C:/project/lib');
        Assert::same(SourceCollector::canonicalPath('/project/src/../lib'), '/project/lib');
    }
}
