<?php

declare(strict_types=1);

namespace Wolfcharaa\ClassDiscovery\Tests;

use Testo\Assert;
use Testo\Test;
use Wolfcharaa\ClassDiscovery\CompiledListener;
use Wolfcharaa\ClassDiscovery\CompiledListenerState;
use Wolfcharaa\ClassDiscovery\DiscoveredClass;
use Wolfcharaa\ClassDiscovery\DiscoveryEngine;
use Wolfcharaa\ClassDiscovery\DiscoveryFailed;
use Wolfcharaa\ClassDiscovery\DiscoveryListener;
use Wolfcharaa\ClassDiscovery\DiscoveryPhase;
use Wolfcharaa\ClassDiscovery\DiscoverySource;
use Wolfcharaa\ClassDiscovery\MatchCollection;
use Wolfcharaa\ClassDiscovery\SourceCollector;
use Wolfcharaa\ClassDiscovery\TypeTarget;

final class CompiledSourceProbe implements DiscoverySource
{
    public int $collectCalls = 0;

    public function collect(SourceCollector $collector): void
    {
        ++$this->collectCalls;
        $collector->autoload(DiscoveryEngine::class);
    }
}

/** @implements \IteratorAggregate<int, DiscoverySource> */
final class CompiledSourceIterableProbe implements \IteratorAggregate
{
    public int $iterations = 0;

    public function __construct(private readonly DiscoverySource $source) {}

    /** @return \Traversable<int, DiscoverySource> */
    public function getIterator(): \Traversable
    {
        ++$this->iterations;

        return new \ArrayIterator([$this->source]);
    }
}

#[TypeTarget(DiscoveryEngine::class)]
final class StatefulCompiledListener implements CompiledListener
{
    public int $prepareCalls = 0;

    public int $listenCalls = 0;

    public int $finalizeCalls = 0;

    public ?string $result = null;

    public function __construct(public CompiledListenerState $state) {}

    public function prepare(): CompiledListenerState
    {
        ++$this->prepareCalls;
        if ($this->state === CompiledListenerState::Ready && $this->result === null) {
            $this->result = 'restored';
        }

        return $this->state;
    }

    public function listen(DiscoveredClass $class, MatchCollection $matches): void
    {
        ++$this->listenCalls;
        $this->result = $class->name();
    }

    public function finalize(): void
    {
        ++$this->finalizeCalls;
        $this->state = CompiledListenerState::Ready;
    }
}

#[TypeTarget(DiscoveryEngine::class)]
final class OrdinaryPreparedPathListener implements DiscoveryListener
{
    public int $listenCalls = 0;

    public int $finalizeCalls = 0;

    public function listen(DiscoveredClass $class, MatchCollection $matches): void
    {
        ++$this->listenCalls;
    }

    public function finalize(): void
    {
        ++$this->finalizeCalls;
    }
}

#[TypeTarget(DiscoveryEngine::class)]
final readonly class ThrowingCompiledListener implements CompiledListener
{
    public function __construct(private \Throwable $cause) {}

    public function prepare(): CompiledListenerState
    {
        throw $this->cause;
    }

    public function listen(DiscoveredClass $class, MatchCollection $matches): void
    {
        throw new \LogicException('A failed preparation must prevent listener dispatch.');
    }

    public function finalize(): void
    {
        throw new \LogicException('A failed preparation must prevent listener finalization.');
    }
}

#[TypeTarget(DiscoveryEngine::class)]
final readonly class DispatchFailingCompiledListener implements CompiledListener
{
    public function __construct(private \Throwable $cause) {}

    public function prepare(): CompiledListenerState
    {
        return CompiledListenerState::DiscoveryRequired;
    }

    public function listen(DiscoveredClass $class, MatchCollection $matches): void
    {
        throw $this->cause;
    }

    public function finalize(): void
    {
        throw new \LogicException('A failed delivery must prevent listener finalization.');
    }
}

final class TargetlessCompiledListener implements CompiledListener
{
    public int $prepareCalls = 0;

    public function prepare(): CompiledListenerState
    {
        ++$this->prepareCalls;

        return CompiledListenerState::Ready;
    }

    public function listen(DiscoveredClass $class, MatchCollection $matches): void {}

    public function finalize(): void {}
}

#[Test]
final class CompiledListenerTest
{
    public function skipsSourceMaterializationWhenEveryCompiledListenerIsReady(): void
    {
        $source = new CompiledSourceProbe();
        $sources = new CompiledSourceIterableProbe($source);
        $listener = new StatefulCompiledListener(CompiledListenerState::Ready);

        $report = (new DiscoveryEngine())->run($sources, [$listener]);

        Assert::same($listener->result, 'restored');
        Assert::same($listener->prepareCalls, 1);
        Assert::same($listener->listenCalls, 0);
        Assert::same($listener->finalizeCalls, 0);
        Assert::same($sources->iterations, 0);
        Assert::same($source->collectCalls, 0);
        Assert::same($report->sourceCount, 0);
        Assert::same($report->listenerCount, 1);
        Assert::same($report->readyListenerCount, 1);
        Assert::same($report->discoveryListenerCount, 0);
        Assert::same($report->cataloguedSymbolCount, 0);
        Assert::same($report->resources, []);
    }

    public function scansOnceForOnlyListenersThatRequireDiscovery(): void
    {
        $source = new CompiledSourceProbe();
        $sources = new CompiledSourceIterableProbe($source);
        $ready = new StatefulCompiledListener(CompiledListenerState::Ready);
        $required = new StatefulCompiledListener(CompiledListenerState::DiscoveryRequired);

        $report = (new DiscoveryEngine())->run($sources, [$ready, $required]);

        Assert::same($sources->iterations, 1);
        Assert::same($source->collectCalls, 1);
        Assert::same($ready->listenCalls, 0);
        Assert::same($ready->finalizeCalls, 0);
        Assert::same($required->listenCalls, 1);
        Assert::same($required->finalizeCalls, 1);
        Assert::same($required->result, DiscoveryEngine::class);
        Assert::same($report->readyListenerCount, 1);
        Assert::same($report->discoveryListenerCount, 1);
        Assert::same($report->callbackCount, 1);
        Assert::same($report->finalizedListenerCount, 1);
    }

    public function ordinaryListenersAlwaysRequireDiscovery(): void
    {
        $source = new CompiledSourceProbe();
        $ready = new StatefulCompiledListener(CompiledListenerState::Ready);
        $ordinary = new OrdinaryPreparedPathListener();

        $report = (new DiscoveryEngine())->run([$source], [$ready, $ordinary]);

        Assert::same($source->collectCalls, 1);
        Assert::same($ready->listenCalls, 0);
        Assert::same($ordinary->listenCalls, 1);
        Assert::same($ordinary->finalizeCalls, 1);
        Assert::same($report->readyListenerCount, 1);
        Assert::same($report->discoveryListenerCount, 1);
    }

    public function preservesOriginalListenerIndexesInMixedRunDiagnostics(): void
    {
        $source = new CompiledSourceProbe();
        $sources = new CompiledSourceIterableProbe($source);
        $ready = new StatefulCompiledListener(CompiledListenerState::Ready);
        $cause = new \RuntimeException('mixed-dispatch-failure');
        $caught = null;

        try {
            (new DiscoveryEngine())->run(
                $sources,
                [$ready, new DispatchFailingCompiledListener($cause)],
            );
        } catch (DiscoveryFailed $failure) {
            $caught = $failure;
        }

        Assert::same($caught instanceof DiscoveryFailed, true);
        Assert::same($caught->diagnostics()[0]->code, 'CD040');
        Assert::same($caught->diagnostics()[0]->listenerIndex, 1);
        Assert::same($caught->getPrevious(), $cause);
        Assert::same($sources->iterations, 1);
        Assert::same($source->collectCalls, 1);
    }

    public function requiresSourcesWhenACompiledListenerNeedsDiscovery(): void
    {
        $listener = new StatefulCompiledListener(CompiledListenerState::DiscoveryRequired);
        $caught = null;

        try {
            (new DiscoveryEngine())->run([], [$listener]);
        } catch (DiscoveryFailed $failure) {
            $caught = $failure;
        }

        Assert::same($caught instanceof DiscoveryFailed, true);
        Assert::same($caught->diagnostics()[0]->code, 'CD004');
        Assert::same($listener->prepareCalls, 1);
        Assert::same($listener->listenCalls, 0);
        Assert::same($listener->finalizeCalls, 0);
    }

    public function reportsPreparationFailureBeforeSourceMaterialization(): void
    {
        $cause = new \RuntimeException('compiled-listener-secret-token');
        $source = new CompiledSourceProbe();
        $sources = new CompiledSourceIterableProbe($source);
        $caught = null;

        try {
            (new DiscoveryEngine())->run($sources, [new ThrowingCompiledListener($cause)]);
        } catch (DiscoveryFailed $failure) {
            $caught = $failure;
        }

        Assert::same($caught instanceof DiscoveryFailed, true);
        Assert::same($caught->diagnostics()[0]->code, 'CD013');
        Assert::same($caught->diagnostics()[0]->phase, DiscoveryPhase::ListenerPreparation);
        Assert::same($caught->getPrevious(), $cause);
        Assert::same(str_contains($caught->getMessage(), 'secret-token'), false);
        Assert::same($sources->iterations, 0);
        Assert::same($source->collectCalls, 0);
    }

    public function validatesCompiledListenerTargetsBeforePreparation(): void
    {
        $listener = new TargetlessCompiledListener();
        $caught = null;

        try {
            (new DiscoveryEngine())->run([], [$listener]);
        } catch (DiscoveryFailed $failure) {
            $caught = $failure;
        }

        Assert::same($caught instanceof DiscoveryFailed, true);
        Assert::same($caught->diagnostics()[0]->code, 'CD009');
        Assert::same($listener->prepareCalls, 0);
    }

    public function usesTheNewlyPreparedResultOnTheNextRun(): void
    {
        $source = new CompiledSourceProbe();
        $listener = new StatefulCompiledListener(CompiledListenerState::DiscoveryRequired);
        $engine = new DiscoveryEngine();

        $first = $engine->run([$source], [$listener]);
        $secondSources = new CompiledSourceIterableProbe(new CompiledSourceProbe());
        $second = $engine->run($secondSources, [$listener]);

        Assert::same($first->discoveryListenerCount, 1);
        Assert::same($second->readyListenerCount, 1);
        Assert::same($listener->prepareCalls, 2);
        Assert::same($listener->listenCalls, 1);
        Assert::same($listener->finalizeCalls, 1);
        Assert::same($secondSources->iterations, 0);
    }
}
