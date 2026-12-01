<?php

declare(strict_types=1);

namespace Wolfcharaa\ClassDiscovery\Tests;

use Psr\Container\ContainerInterface;
use Testo\Assert;
use Testo\Test;
use Wolfcharaa\ClassDiscovery\AttributeMatchMode;
use Wolfcharaa\ClassDiscovery\Bridge\Psr11\PsrContainerListenerProvider;
use Wolfcharaa\ClassDiscovery\ClassAttributeTarget;
use Wolfcharaa\ClassDiscovery\ComposerJsonSource;
use Wolfcharaa\ClassDiscovery\DiscoveredClass;
use Wolfcharaa\ClassDiscovery\DiscoveryEngine;
use Wolfcharaa\ClassDiscovery\DiscoveryFailed;
use Wolfcharaa\ClassDiscovery\DiscoveryListener;
use Wolfcharaa\ClassDiscovery\DiscoverySource;
use Wolfcharaa\ClassDiscovery\ExplicitRootSource;
use Wolfcharaa\ClassDiscovery\ExplicitSymbolSource;
use Wolfcharaa\ClassDiscovery\MatchCollection;
use Wolfcharaa\ClassDiscovery\MethodAttributeTarget;
use Wolfcharaa\ClassDiscovery\MethodScope;
use Wolfcharaa\ClassDiscovery\SourceCollector;
use Wolfcharaa\ClassDiscovery\TypeTarget;

abstract class RecordingListenerBase implements DiscoveryListener
{
    /** @var list<string> */
    public array $classes = [];

    /** @var list<string> */
    public array $methods = [];

    public int $typeMatches = 0;

    public bool $finalized = false;

    final public function listen(DiscoveredClass $class, MatchCollection $matches): void
    {
        $this->classes[] = $class->name();
        foreach ($matches->methodAttributes() as $match) {
            $this->methods[] = $match->method->getName();
        }
        $this->typeMatches += \count($matches->types());
    }

    final public function finalize(): void
    {
        $this->finalized = true;
    }
}

#[ClassAttributeTarget(MessageMarker::class)]
#[MethodAttributeTarget(HandlerMarker::class, MethodScope::Effective)]
final class RecordingListener extends RecordingListenerBase {}

#[ClassAttributeTarget(MessageMarker::class)]
final class FailingListener implements DiscoveryListener
{
    public function listen(DiscoveredClass $class, MatchCollection $matches): void
    {
        throw new \RuntimeException('secret-token-must-not-leak');
    }

    public function finalize(): void
    {
        throw new \LogicException('finalize must not be called');
    }
}

#[MethodAttributeTarget(HandlerMarker::class, MethodScope::Declared)]
final class DeclaredMethodListener extends RecordingListenerBase {}

#[MethodAttributeTarget(HandlerMarker::class, MethodScope::Effective)]
final class EffectiveMethodListener extends RecordingListenerBase {}

#[TypeTarget(CandidateContract::class)]
final class TypeListener extends RecordingListenerBase {}

#[ClassAttributeTarget(ParentMarker::class, AttributeMatchMode::InstanceOf)]
final class InheritedAttributeListener extends RecordingListenerBase {}

#[ClassAttributeTarget(MarkerContract::class, AttributeMatchMode::InstanceOf)]
final class AttributeInterfaceListener extends RecordingListenerBase {}

#[ClassAttributeTarget('wolfcharaa\classdiscovery\tests\messagemarker')]
final class LowercaseExactAttributeListener extends RecordingListenerBase {}

#[ClassAttributeTarget(MessageMarker::class)]
final class AttributeOrderListener implements DiscoveryListener
{
    /** @var list<string> */
    public array $names = [];

    public function listen(DiscoveredClass $class, MatchCollection $matches): void
    {
        foreach ($matches->classAttributes() as $match) {
            $arguments = $match->attribute->getArguments();
            $name = $arguments[0] ?? null;
            if (!\is_string($name)) {
                throw new \LogicException('Expected a string attribute argument.');
            }
            $this->names[] = $name;
        }
    }

    public function finalize(): void {}
}

#[MessageMarker('parent')]
class MarkedParentCandidate {}

final class UnmarkedChildCandidate extends MarkedParentCandidate {}

abstract class AbstractContractCandidate implements CandidateContract {}

class VisibilityCandidate
{
    #[HandlerMarker('private')]
    private function alphaPrivate(): void {}

    public function invokePrivateForStaticAnalysis(): void
    {
        $this->alphaPrivate();
    }

    #[HandlerMarker('protected')]
    protected function betaProtected(): void {}

    #[HandlerMarker('public')]
    public function gammaPublic(): void {}
}

#[MessageMarker('first')]
#[MessageMarker('second')]
final class RepeatedAttributeCandidate {}

final class ZzzLoadedFromWrongFile {}

interface PlanFailureAttributeContract {}

#[ClassAttributeTarget(MessageMarker::class)]
#[ClassAttributeTarget(PlanFailureAttributeContract::class, AttributeMatchMode::InstanceOf)]
final class PlanBoundaryListener implements DiscoveryListener
{
    /** @var list<string> */
    public array $classes = [];

    public bool $finalized = false;

    public function listen(DiscoveredClass $class, MatchCollection $matches): void
    {
        $this->classes[] = $class->name();
    }

    public function finalize(): void
    {
        $this->finalized = true;
    }
}

final readonly class BrokenPlanSource implements DiscoverySource
{
    public function collect(SourceCollector $collector): void
    {
        $collector->path(Fixtures\AttributedCandidate::class, __DIR__ . '/Fixtures/AttributedCandidate.php');
        $collector->path(ZzzLoadedFromWrongFile::class, __DIR__ . '/Fixtures/ZzzMissingCandidate.php');
    }
}

final readonly class ArrayContainer implements ContainerInterface
{
    /** @param array<string, object> $services */
    public function __construct(private array $services) {}

    public function get(string $id): mixed
    {
        return $this->services[$id] ?? throw new \RuntimeException('Unknown service.');
    }

    public function has(string $id): bool
    {
        return isset($this->services[$id]);
    }
}

#[Test]
final class DiscoveryEngineTest
{
    public function dispatchesOneClassWithPrecomputedClassAndMethodMatches(): void
    {
        $listener = new RecordingListener();

        $report = (new DiscoveryEngine())->run(
            [new ExplicitRootSource([__DIR__ . '/Fixtures/AttributedCandidate.php'])],
            [$listener],
        );

        Assert::same($listener->classes, [Fixtures\AttributedCandidate::class]);
        Assert::same($listener->methods, ['handle']);
        Assert::same($listener->finalized, true);
        Assert::same($report->cataloguedSymbolCount, 1);
        Assert::same($report->callbackCount, 1);
        Assert::same($report->matchCount, 2);
        Assert::same($report->finalizedListenerCount, 1);
        Assert::same(MessageMarker::$instances, 0);
    }

    public function preservesListenerFailureAndDoesNotFinalize(): void
    {
        $listener = new FailingListener();
        $caught = null;

        try {
            (new DiscoveryEngine())->run(
                [new ExplicitSymbolSource([Fixtures\AttributedCandidate::class])],
                [$listener],
            );
        } catch (DiscoveryFailed $failure) {
            $caught = $failure;
        }

        Assert::same($caught instanceof DiscoveryFailed, true);
        Assert::same($caught->diagnostics()[0]->code, 'CD040');
        Assert::same($caught->getPrevious() instanceof \RuntimeException, true);
        Assert::same(str_contains($caught->getMessage(), 'secret-token'), false);
    }

    public function readsOnlyComposerProductionMappingsAndHonorsExclusions(): void
    {
        $listener = new RecordingListener();

        $report = (new DiscoveryEngine())->run(
            [new ComposerJsonSource(__DIR__ . '/Fixtures/ComposerProject/composer.json')],
            [$listener],
        );

        Assert::same($listener->classes, [Fixtures\ComposerProject\IncludedCandidate::class]);
        Assert::same($report->cataloguedSymbolCount, 1);
        Assert::same($report->callbackCount, 1);
    }

    public function resolvesOrderedListenersFromAPsrContainerBeforeDiscovery(): void
    {
        $first = new RecordingListener();
        $second = new RecordingListener();
        $listeners = new PsrContainerListenerProvider(
            new ArrayContainer(['first' => $first, 'second' => $second]),
            ['first', 'second'],
        );

        $report = (new DiscoveryEngine())->run(
            [new ExplicitSymbolSource([Fixtures\AttributedCandidate::class])],
            $listeners,
        );

        Assert::same($first->classes, [Fixtures\AttributedCandidate::class]);
        Assert::same($second->classes, [Fixtures\AttributedCandidate::class]);
        Assert::same($report->listenerCount, 2);
        Assert::same($report->callbackCount, 2);
    }

    public function distinguishesDeclaredAndEffectiveMethodTargets(): void
    {
        $declared = new DeclaredMethodListener();
        $effective = new EffectiveMethodListener();

        $report = (new DiscoveryEngine())->run(
            [new ExplicitSymbolSource([Fixtures\ChildCandidate::class])],
            [$declared, $effective],
        );

        Assert::same($declared->methods, []);
        Assert::same($effective->methods, ['inheritedHandler']);
        Assert::same($declared->finalized, true);
        Assert::same($effective->finalized, true);
        Assert::same($report->callbackCount, 1);
    }

    public function doesNotDispatchAnythingWhenThePlanCannotBeBuilt(): void
    {
        $listener = new RecordingListener();
        $caught = null;

        try {
            (new DiscoveryEngine())->run([new BrokenPlanSource()], [$listener]);
        } catch (DiscoveryFailed $failure) {
            $caught = $failure;
        }

        Assert::same($caught instanceof DiscoveryFailed, true);
        Assert::same($caught->diagnostics()[0]->code, 'CD021');
        Assert::same($listener->classes, []);
        Assert::same($listener->finalized, false);
    }

    public function completesMatchingForEveryClassBeforeTheFirstCallback(): void
    {
        $directory = sys_get_temp_dir() . '/class-discovery-plan-' . bin2hex(random_bytes(8));
        if (!mkdir($directory, 0o700) && !is_dir($directory)) {
            throw new \RuntimeException('Could not create the plan failure fixture directory.');
        }
        $path = $directory . '/ZzzRuntimePlanFailureCandidate.php';
        $fixture = <<<'PHP'
            <?php

            declare(strict_types=1);

            namespace Wolfcharaa\ClassDiscovery\Tests;

            #[RuntimePlanExplodingAttribute]
            final class ZzzRuntimePlanFailureCandidate {}
            PHP;
        if (file_put_contents($path, $fixture) === false) {
            throw new \RuntimeException('Could not write the plan failure fixture.');
        }
        $autoloader = static function (string $class): void {
            if ($class === 'Wolfcharaa\ClassDiscovery\Tests\RuntimePlanExplodingAttribute') {
                throw new \RuntimeException('plan-matching-secret-token');
            }
        };
        spl_autoload_register($autoloader, true, true);
        $listener = new PlanBoundaryListener();
        $caught = null;

        try {
            (new DiscoveryEngine())->run(
                [new ExplicitRootSource([
                    __DIR__ . '/Fixtures/AttributedCandidate.php',
                    $path,
                ])],
                [$listener],
            );
        } catch (DiscoveryFailed $failure) {
            $caught = $failure;
        } finally {
            spl_autoload_unregister($autoloader);
            unlink($path);
            rmdir($directory);
        }

        if (!$caught instanceof DiscoveryFailed) {
            throw new \LogicException('Expected matching to fail while the complete plan is built.');
        }
        Assert::same($caught->diagnostics()[0]->code, 'CD030');
        Assert::same($caught->getPrevious() instanceof \RuntimeException, true);
        Assert::same($listener->classes, []);
        Assert::same($listener->finalized, false);
    }

    public function matchesTypesAndInheritedAttributeClasses(): void
    {
        $typeListener = new TypeListener();
        $attributeListener = new InheritedAttributeListener();

        $report = (new DiscoveryEngine())->run(
            [new ExplicitSymbolSource([Fixtures\AttributedCandidate::class])],
            [$typeListener, $attributeListener],
        );

        Assert::same($typeListener->classes, [Fixtures\AttributedCandidate::class]);
        Assert::same($typeListener->typeMatches, 1);
        Assert::same($attributeListener->classes, [Fixtures\AttributedCandidate::class]);
        Assert::same($report->matchCount, 2);
    }

    public function matchesAttributeClassesThroughAnInterface(): void
    {
        $listener = new AttributeInterfaceListener();

        $report = (new DiscoveryEngine())->run(
            [new ExplicitSymbolSource([Fixtures\AttributedCandidate::class])],
            [$listener],
        );

        Assert::same($listener->classes, [Fixtures\AttributedCandidate::class]);
        Assert::same($report->matchCount, 1);
    }

    public function treatsExactAttributeClassNamesAsPhpCaseInsensitiveIdentifiers(): void
    {
        $listener = new LowercaseExactAttributeListener();

        $report = (new DiscoveryEngine())->run(
            [new ExplicitSymbolSource([Fixtures\AttributedCandidate::class])],
            [$listener],
        );

        Assert::same($listener->classes, [Fixtures\AttributedCandidate::class]);
        Assert::same($report->matchCount, 1);
    }

    public function keepsClassAttributesDirectAndDispatchesAbstractClasses(): void
    {
        $attributeListener = new RecordingListener();
        $typeListener = new TypeListener();

        $report = (new DiscoveryEngine())->run(
            [new ExplicitSymbolSource([UnmarkedChildCandidate::class, AbstractContractCandidate::class])],
            [$attributeListener, $typeListener],
        );

        Assert::same($attributeListener->classes, []);
        Assert::same($typeListener->classes, [AbstractContractCandidate::class]);
        Assert::same($report->dispatchableClassCount, 2);
        Assert::same($report->callbackCount, 1);
    }

    public function includesEveryDeclaredMethodVisibilityInCanonicalOrder(): void
    {
        $listener = new DeclaredMethodListener();

        (new DiscoveryEngine())->run(
            [new ExplicitSymbolSource([VisibilityCandidate::class])],
            [$listener],
        );

        Assert::same($listener->methods, ['alphaPrivate', 'betaProtected', 'gammaPublic']);
    }

    public function preservesRepeatedAttributeOrderWithoutInstantiatingAttributes(): void
    {
        $listener = new AttributeOrderListener();

        (new DiscoveryEngine())->run(
            [new ExplicitSymbolSource([RepeatedAttributeCandidate::class])],
            [$listener],
        );

        Assert::same($listener->names, ['first', 'second']);
        Assert::same(MessageMarker::$instances, 0);
    }
}
