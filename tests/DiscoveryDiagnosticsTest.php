<?php

declare(strict_types=1);

namespace Wolfcharaa\ClassDiscovery\Tests;

use Testo\Assert;
use Testo\Data\DataProvider;
use Testo\Test;
use Wolfcharaa\ClassDiscovery\AttributeMatchMode;
use Wolfcharaa\ClassDiscovery\Bridge\Psr11\PsrContainerListenerProvider;
use Wolfcharaa\ClassDiscovery\ClassAttributeTarget;
use Wolfcharaa\ClassDiscovery\CompiledListener;
use Wolfcharaa\ClassDiscovery\CompiledListenerState;
use Wolfcharaa\ClassDiscovery\DiscoveredClass;
use Wolfcharaa\ClassDiscovery\DiscoveryDiagnostic;
use Wolfcharaa\ClassDiscovery\DiscoveryEngine;
use Wolfcharaa\ClassDiscovery\DiscoveryFailed;
use Wolfcharaa\ClassDiscovery\DiscoveryListener;
use Wolfcharaa\ClassDiscovery\DiscoveryPhase;
use Wolfcharaa\ClassDiscovery\DiscoverySource;
use Wolfcharaa\ClassDiscovery\ExplicitRootSource;
use Wolfcharaa\ClassDiscovery\ExplicitSymbolSource;
use Wolfcharaa\ClassDiscovery\MatchCollection;
use Wolfcharaa\ClassDiscovery\SourceCollector;
use Wolfcharaa\ClassDiscovery\TypeTarget;

#[\Attribute(\Attribute::TARGET_METHOD)]
final class MethodOnlyDiagnosticAttribute {}

#[ClassAttributeTarget(MethodOnlyDiagnosticAttribute::class)]
final class WrongLocationDiagnosticListener implements DiscoveryListener
{
    public function listen(DiscoveredClass $class, MatchCollection $matches): void {}

    public function finalize(): void {}
}

final class MissingTargetDiagnosticListener implements DiscoveryListener
{
    public function listen(DiscoveredClass $class, MatchCollection $matches): void {}

    public function finalize(): void {}
}

#[TypeTarget(DiscoveryEngine::class)]
final class PassiveDiagnosticListener implements DiscoveryListener
{
    public int $calls = 0;

    public bool $finalized = false;

    public function listen(DiscoveredClass $class, MatchCollection $matches): void
    {
        ++$this->calls;
    }

    public function finalize(): void
    {
        $this->finalized = true;
    }
}

#[TypeTarget(DiscoveryEngine::class)]
final class FinalizationFailureListener implements DiscoveryListener
{
    public function listen(DiscoveredClass $class, MatchCollection $matches): void {}

    public function finalize(): void
    {
        throw new \RuntimeException('finalization-secret-token');
    }
}

#[TypeTarget(DiscoveryEngine::class)]
final readonly class PreparationFailureListener implements CompiledListener
{
    public function __construct(private \Throwable $cause) {}

    public function prepare(): CompiledListenerState
    {
        throw $this->cause;
    }

    public function listen(DiscoveredClass $class, MatchCollection $matches): void {}

    public function finalize(): void {}
}

interface MatchingFailureAttributeContract {}

final class NonAttributeTarget {}

trait InvalidTraitTarget {}

final class InvalidTraitTargetConsumer
{
    use InvalidTraitTarget;
}

enum InvalidEnumTarget
{
    case Value;
}

abstract class InvalidTargetListener implements DiscoveryListener
{
    final public function listen(DiscoveredClass $class, MatchCollection $matches): void {}

    final public function finalize(): void {}
}

#[ClassAttributeTarget(NonAttributeTarget::class)]
final class NonAttributeExactTargetListener extends InvalidTargetListener {}

#[ClassAttributeTarget(InvalidTraitTarget::class, AttributeMatchMode::InstanceOf)]
final class TraitAttributeTargetListener extends InvalidTargetListener {}

#[ClassAttributeTarget(InvalidEnumTarget::class, AttributeMatchMode::InstanceOf)]
final class EnumAttributeTargetListener extends InvalidTargetListener {}

#[TypeTarget(InvalidTraitTarget::class)]
final class TraitTypeTargetListener extends InvalidTargetListener {}

#[TypeTarget(InvalidEnumTarget::class)]
final class EnumTypeTargetListener extends InvalidTargetListener {}

#[ClassAttributeTarget(MatchingFailureAttributeContract::class, AttributeMatchMode::InstanceOf)]
final class MatchingFailureListener implements DiscoveryListener
{
    public function listen(DiscoveredClass $class, MatchCollection $matches): void {}

    public function finalize(): void {}
}

final readonly class ThrowingDiagnosticSource implements DiscoverySource
{
    public function collect(SourceCollector $collector): void
    {
        throw new \RuntimeException('source-secret-token');
    }
}

final readonly class ThrowingPublicFailureSource implements DiscoverySource
{
    public function __construct(private DiscoveryFailed $failure) {}

    public function collect(SourceCollector $collector): void
    {
        throw $this->failure;
    }
}

final readonly class ConflictingDiagnosticSource implements DiscoverySource
{
    public function collect(SourceCollector $collector): void
    {
        $collector->path(DiscoveryEngine::class, __DIR__ . '/../src/DiscoveryEngine.php');
        $collector->autoload(DiscoveryEngine::class);
    }
}

final readonly class WrongPathDiagnosticSource implements DiscoverySource
{
    public function collect(SourceCollector $collector): void
    {
        $collector->path(DiscoveryEngine::class, __DIR__ . '/Fixtures/AttributedCandidate.php');
    }
}

#[Test]
final class DiscoveryDiagnosticsTest
{
    #[DataProvider('invalidTargetListeners')]
    public function rejectsInvalidTargetTypesBeforeSourceMaterialization(DiscoveryListener $listener): void
    {
        $failure = $this->failure(fn() => $this->invoke(
            $this->throwingIterable(new \LogicException('sources-must-not-be-materialized')),
            [$listener],
        ));
        $diagnostic = $failure->diagnostics()[0];

        Assert::same($diagnostic->code, 'CD008');
        Assert::same($diagnostic->phase, DiscoveryPhase::Configuration);
        Assert::same($diagnostic->listenerClass, $listener::class);
        Assert::same($diagnostic->causeClass, \InvalidArgumentException::class);
        Assert::same($failure->getPrevious() instanceof \InvalidArgumentException, true);
    }

    /** @return iterable<string, array{DiscoveryListener}> */
    public static function invalidTargetListeners(): iterable
    {
        yield 'exact target is not an attribute' => [new NonAttributeExactTargetListener()];
        yield 'attribute target is a trait' => [new TraitAttributeTargetListener()];
        yield 'attribute target is an enum' => [new EnumAttributeTargetListener()];
        yield 'structural target is a trait' => [new TraitTypeTargetListener()];
        yield 'structural target is an enum' => [new EnumTypeTargetListener()];
    }

    public function exercisesEveryDocumentedDiagnosticCode(): void
    {
        $validSource = static fn(): ExplicitSymbolSource => new ExplicitSymbolSource([DiscoveryEngine::class]);
        $validListener = static fn(): PassiveDiagnosticListener => new PassiveDiagnosticListener();
        $sameListener = $validListener();
        $matchingFixture = $this->matchingFailureFixture();
        $matchingAutoloader = static function (string $class): void {
            if ($class === 'Wolfcharaa\ClassDiscovery\Tests\RuntimeExplodingAttribute') {
                throw new \RuntimeException('matching-secret-token');
            }
        };

        spl_autoload_register($matchingAutoloader, true, true);

        try {
            $failures = [
                $this->failure(static fn() => (new DiscoveryEngine())->run(
                    [$validSource()],
                    new PsrContainerListenerProvider(new ArrayContainer([]), ['missing']),
                )),
                $this->failure(static fn() => (new DiscoveryEngine())->run(
                    [$validSource()],
                    new PsrContainerListenerProvider(new ArrayContainer(['wrong' => new \stdClass()]), ['wrong']),
                )),
                $this->failure(fn() => $this->invoke([new \stdClass()], [$validListener()])),
                $this->failure(static fn() => (new DiscoveryEngine())->run([], [$validListener()])),
                $this->failure(fn() => $this->invoke([$validSource()], [new \stdClass()])),
                $this->failure(static fn() => (new DiscoveryEngine())->run([$validSource()], [$sameListener, $sameListener])),
                $this->failure(static fn() => (new DiscoveryEngine())->run([$validSource()], [])),
                $this->failure(static fn() => (new DiscoveryEngine())->run([$validSource()], [new WrongLocationDiagnosticListener()])),
                $this->failure(static fn() => (new DiscoveryEngine())->run([$validSource()], [new MissingTargetDiagnosticListener()])),
                $this->failure(static fn() => (new DiscoveryEngine())->run([new ThrowingDiagnosticSource()], [$validListener()])),
                $this->failure(fn() => $this->invoke(
                    $this->throwingIterable(new \LogicException('source-iterator-secret-token')),
                    [$validListener()],
                )),
                $this->failure(fn() => $this->invoke(
                    [$validSource()],
                    $this->throwingIterable(new \LogicException('listener-iterator-secret-token')),
                )),
                $this->failure(static fn() => (new DiscoveryEngine())->run(
                    [$validSource()],
                    [new PreparationFailureListener(new \RuntimeException('preparation-secret-token'))],
                )),
                $this->failure(static fn() => (new DiscoveryEngine())->run([new ConflictingDiagnosticSource()], [$validListener()])),
                $this->failure(static fn() => (new DiscoveryEngine())->run([new WrongPathDiagnosticSource()], [$validListener()])),
                $this->failure(static fn() => (new DiscoveryEngine())->run(
                    [$matchingFixture['source']],
                    [new MatchingFailureListener()],
                )),
                $this->failure(static fn() => (new DiscoveryEngine())->run(
                    [new ExplicitSymbolSource([Fixtures\AttributedCandidate::class])],
                    [new FailingListener()],
                )),
                $this->failure(static fn() => (new DiscoveryEngine())->run([$validSource()], [new FinalizationFailureListener()])),
            ];
        } finally {
            spl_autoload_unregister($matchingAutoloader);
            unlink($matchingFixture['path']);
            rmdir($matchingFixture['directory']);
        }

        Assert::same(array_map(
            static fn(DiscoveryFailed $failure): string => $failure->diagnostics()[0]->code,
            $failures,
        ), [
            'CD001', 'CD002', 'CD003', 'CD004', 'CD005', 'CD006', 'CD007',
            'CD008', 'CD009', 'CD010', 'CD011', 'CD012', 'CD013', 'CD020', 'CD021',
            'CD030', 'CD040', 'CD041',
        ]);
    }

    public function preservesIterableFailuresWithoutPublishingTheirMessages(): void
    {
        $sourceCause = new \LogicException('source-iterator-secret-token');
        $listenerCause = new \LogicException('listener-iterator-secret-token');
        $sourceFailure = $this->failure(fn() => $this->invoke(
            $this->throwingIterable($sourceCause),
            [new PassiveDiagnosticListener()],
        ));
        $listenerFailure = $this->failure(fn() => $this->invoke(
            [new ExplicitSymbolSource([DiscoveryEngine::class])],
            $this->throwingIterable($listenerCause),
        ));

        Assert::same($sourceFailure->getPrevious(), $sourceCause);
        Assert::same($listenerFailure->getPrevious(), $listenerCause);
        Assert::same(str_contains($sourceFailure->getMessage(), 'secret-token'), false);
        Assert::same(str_contains($listenerFailure->getMessage(), 'secret-token'), false);
    }

    public function normalizesPublicDiscoveryFailuresThrownByExtensions(): void
    {
        $sourceCause = $this->publicFailure('source-extension-secret-token');
        $sourceIterableCause = $this->publicFailure('source-iterable-secret-token');
        $listenerIterableCause = $this->publicFailure('listener-iterable-secret-token');
        $listener = new PassiveDiagnosticListener();
        $sourceFailure = $this->failure(static fn() => (new DiscoveryEngine())->run(
            [new ThrowingPublicFailureSource($sourceCause)],
            [$listener],
        ));
        $sourceIterableFailure = $this->failure(fn() => $this->invoke(
            $this->throwingIterable($sourceIterableCause),
            [new PassiveDiagnosticListener()],
        ));
        $listenerIterableFailure = $this->failure(fn() => $this->invoke(
            [new ExplicitSymbolSource([DiscoveryEngine::class])],
            $this->throwingIterable($listenerIterableCause),
        ));

        Assert::same(
            array_map(
                static fn(DiscoveryFailed $failure): string => $failure->diagnostics()[0]->code,
                [$sourceFailure, $sourceIterableFailure, $listenerIterableFailure],
            ),
            ['CD010', 'CD011', 'CD012'],
        );
        Assert::same($sourceFailure->getPrevious(), $sourceCause);
        Assert::same($sourceIterableFailure->getPrevious(), $sourceIterableCause);
        Assert::same($listenerIterableFailure->getPrevious(), $listenerIterableCause);
        Assert::same(str_contains($sourceFailure->getMessage(), 'secret-token'), false);
        Assert::same(str_contains($sourceIterableFailure->getMessage(), 'secret-token'), false);
        Assert::same(str_contains($listenerIterableFailure->getMessage(), 'secret-token'), false);
        Assert::same($listener->calls, 0);
        Assert::same($listener->finalized, false);
    }

    public function reportsTheExpectedAndActuallyLoadedPaths(): void
    {
        $failure = $this->failure(static fn() => (new DiscoveryEngine())->run(
            [new WrongPathDiagnosticSource()],
            [new PassiveDiagnosticListener()],
        ));
        $diagnostic = $failure->diagnostics()[0];

        Assert::same($diagnostic->code, 'CD021');
        Assert::same($diagnostic->expected, SourceCollector::canonicalPath(__DIR__ . '/Fixtures/AttributedCandidate.php'));
        Assert::same($diagnostic->actual, SourceCollector::canonicalPath(__DIR__ . '/../src/DiscoveryEngine.php'));
        Assert::same($diagnostic->causeClass, \RuntimeException::class);
    }

    /** @param \Closure(): mixed $operation */
    private function failure(\Closure $operation): DiscoveryFailed
    {
        try {
            $operation();
        } catch (DiscoveryFailed $failure) {
            return $failure;
        }

        throw new \LogicException('Expected DiscoveryFailed.');
    }

    private function publicFailure(string $message): DiscoveryFailed
    {
        return new DiscoveryFailed([new DiscoveryDiagnostic(
            code: 'CONSUMER001',
            phase: DiscoveryPhase::SourceCollection,
            message: $message,
            subjectKind: 'consumer_extension',
            subject: 'untrusted',
        )]);
    }

    /** @return \Generator<int, never, mixed, void> */
    private function throwingIterable(\Throwable $cause): \Generator
    {
        yield from [];

        throw $cause;
    }

    /**
     * @param iterable<mixed> $sources
     * @param iterable<mixed> $listeners
     */
    private function invoke(iterable $sources, iterable $listeners): void
    {
        (new \ReflectionMethod(DiscoveryEngine::class, 'run'))->invoke(
            new DiscoveryEngine(),
            $sources,
            $listeners,
        );
    }

    /** @return array{source: ExplicitRootSource, path: string, directory: string} */
    private function matchingFailureFixture(): array
    {
        $directory = sys_get_temp_dir() . '/class-discovery-matching-' . bin2hex(random_bytes(8));
        if (!mkdir($directory, 0o700) && !is_dir($directory)) {
            throw new \RuntimeException('Could not create the matching failure fixture directory.');
        }
        $path = $directory . '/RuntimeMatchingFailureCandidate.php';
        $source = <<<'PHP'
            <?php

            declare(strict_types=1);

            namespace Wolfcharaa\ClassDiscovery\Tests;

            #[RuntimeExplodingAttribute]
            final class RuntimeMatchingFailureCandidate {}
            PHP;
        if (file_put_contents($path, $source) === false) {
            throw new \RuntimeException('Could not write the matching failure fixture.');
        }

        return [
            'source' => new ExplicitRootSource([$path]),
            'path' => $path,
            'directory' => $directory,
        ];
    }
}
