<?php

declare(strict_types=1);

namespace Wolfcharaa\ClassDiscovery;

use Wolfcharaa\ClassDiscovery\Internal\ClassMatcher;

/**
 * Builds and dispatches one deterministic discovery plan.
 *
 * The engine materializes and validates every listener first. A
 * `CompiledListener` may load its own validated result and opt out of discovery.
 * If every listener is ready, sources are not materialized or collected. When
 * discovery remains necessary, the engine loads selected symbols from their
 * authoritative files and computes every match before the first callback. It
 * owns no cache or domain registry and remains reusable; listeners own their
 * result and reuse policy.
 *
 * Typical bootstrap:
 *
 *     $report = (new DiscoveryEngine())->run(
 *         [new ComposerJsonSource(__DIR__ . '/composer.json')],
 *         [$listener],
 *     );
 *
 * @see DiscoveryListener
 * @see ComposerJsonSource
 */
final class DiscoveryEngine
{
    /**
     * Runs discovery synchronously in the order supplied by the caller.
     *
     * A listener participating in discovery is finalized once after all of its
     * successful deliveries, including when it matched no classes. A compiled
     * listener returning `Ready` receives no callbacks and is not finalized.
     * Failures are fail-fast and retain the original throwable as
     * `DiscoveryFailed::getPrevious()`.
     *
     * Sources are materialized only when at least one listener requires
     * discovery. An empty source set is therefore valid only when every
     * listener prepares a ready result.
     *
     * @param iterable<DiscoverySource> $sources ordered source set
     * @param iterable<DiscoveryListener> $listeners ordered, non-empty ready instances
     * @throws DiscoveryFailed for invalid configuration, preparation, loading, matching, or listener failure
     */
    public function run(iterable $sources, iterable $listeners): DiscoveryReport
    {
        $listenerList = $this->materializeListeners($listeners);
        $targets = $this->listenerTargets($listenerList);
        [$discoveryListeners, $readyListenerCount] = $this->prepareListeners($listenerList);

        if ($discoveryListeners === []) {
            return new DiscoveryReport(
                resources: [],
                sourceCount: 0,
                listenerCount: \count($listenerList),
                readyListenerCount: $readyListenerCount,
                discoveryListenerCount: 0,
                cataloguedSymbolCount: 0,
                dispatchableClassCount: 0,
                matchingClassCount: 0,
                callbackCount: 0,
                matchCount: 0,
                finalizedListenerCount: 0,
            );
        }

        $sourceList = $this->materializeSources($sources);
        $collector = new SourceCollector();
        foreach ($sourceList as $index => $source) {
            try {
                $source->collect($collector);
            } catch (\Throwable $cause) {
                if ($cause instanceof DiscoveryFailed && $cause->isPackageOwned()) {
                    throw $cause;
                }

                throw $this->failure(
                    'CD010',
                    DiscoveryPhase::SourceCollection,
                    'A discovery source could not be collected; correct its configuration and inspect the protected cause.',
                    'source',
                    $source::class . '#' . $index,
                    cause: $cause,
                );
            }
        }
        $collector->seal();

        $catalog = $this->catalog($collector->candidates());
        $classes = [];
        foreach ($catalog as $candidate) {
            $classes[] = $this->load($candidate, $collector);
        }

        $dispatchable = array_values(array_filter(
            $classes,
            static fn(DiscoveredClass $class): bool => !$class->reflection->isInterface()
                && !$class->reflection->isTrait()
                && !$class->reflection->isEnum(),
        ));

        /** @var list<array{listener: DiscoveryListener, listenerIndex: int, class: DiscoveredClass, matches: MatchCollection}> $plan */
        $plan = [];
        $matchedClasses = [];
        $matchCount = 0;
        foreach ($dispatchable as $class) {
            $matcher = new ClassMatcher($class);
            foreach ($discoveryListeners as $listenerIndex => $listener) {
                try {
                    $listenerTargets = $targets[$listenerIndex] ?? throw new \LogicException('Listener target metadata is missing.');
                    $matches = $matcher->matches($listenerTargets);
                } catch (\Throwable $cause) {
                    throw $this->failure(
                        'CD030',
                        DiscoveryPhase::Matching,
                        'A listener target could not be matched; inspect its metadata and the protected cause.',
                        'class',
                        $class->name(),
                        sourcePath: $class->sourcePath,
                        listener: $listener,
                        listenerIndex: $listenerIndex,
                        cause: $cause,
                    );
                }
                if ($matches === []) {
                    continue;
                }
                $collection = new MatchCollection($matches);
                $plan[] = [
                    'listener' => $listener,
                    'listenerIndex' => $listenerIndex,
                    'class' => $class,
                    'matches' => $collection,
                ];
                $matchedClasses[$class->name()] = true;
                $matchCount += $collection->count();
            }
        }

        foreach ($plan as $entry) {
            try {
                $entry['listener']->listen($entry['class'], $entry['matches']);
            } catch (\Throwable $cause) {
                throw $this->failure(
                    'CD040',
                    DiscoveryPhase::ListenerDispatch,
                    'A discovery listener failed while receiving a class; reconcile earlier listener effects before retrying.',
                    'class',
                    $entry['class']->name(),
                    sourcePath: $entry['class']->sourcePath,
                    listener: $entry['listener'],
                    listenerIndex: $entry['listenerIndex'],
                    cause: $cause,
                );
            }
        }

        $finalized = 0;
        foreach ($discoveryListeners as $listenerIndex => $listener) {
            try {
                $listener->finalize();
                ++$finalized;
            } catch (\Throwable $cause) {
                throw $this->failure(
                    'CD041',
                    DiscoveryPhase::ListenerFinalization,
                    'A discovery listener failed during finalization; reconcile the partially finalized result before retrying.',
                    'listener',
                    $listener::class,
                    listener: $listener,
                    listenerIndex: $listenerIndex,
                    cause: $cause,
                );
            }
        }

        return new DiscoveryReport(
            resources: $collector->resources(),
            sourceCount: \count($sourceList),
            listenerCount: \count($listenerList),
            readyListenerCount: $readyListenerCount,
            discoveryListenerCount: \count($discoveryListeners),
            cataloguedSymbolCount: \count($catalog),
            dispatchableClassCount: \count($dispatchable),
            matchingClassCount: \count($matchedClasses),
            callbackCount: \count($plan),
            matchCount: $matchCount,
            finalizedListenerCount: $finalized,
        );
    }

    /**
     * @param iterable<mixed> $sources
     * @return non-empty-list<DiscoverySource>
     */
    private function materializeSources(iterable $sources): array
    {
        $input = [];

        try {
            foreach ($sources as $source) {
                $input[] = $source;
            }
        } catch (\Throwable $cause) {
            if ($cause instanceof DiscoveryFailed && $cause->isPackageOwned()) {
                throw $cause;
            }

            throw $this->failure(
                'CD011',
                DiscoveryPhase::Configuration,
                'The source iterable could not be materialized; correct its generator or provider before retrying discovery.',
                'sources',
                'iterable',
                expected: 'iterable<DiscoverySource>',
                actual: $cause::class,
                cause: $cause,
            );
        }
        $list = [];
        foreach ($input as $source) {
            if (!$source instanceof DiscoverySource) {
                throw $this->failure('CD003', DiscoveryPhase::Configuration, 'Every configured source must implement DiscoverySource.', 'source', get_debug_type($source));
            }
            $list[] = $source;
        }
        if ($list === []) {
            throw $this->failure('CD004', DiscoveryPhase::Configuration, 'Pass at least one discovery source.', 'sources', 'empty');
        }

        return $list;
    }

    /**
     * @param iterable<mixed> $listeners
     * @return non-empty-list<DiscoveryListener>
     */
    private function materializeListeners(iterable $listeners): array
    {
        $input = [];

        try {
            foreach ($listeners as $listener) {
                $input[] = $listener;
            }
        } catch (\Throwable $cause) {
            if ($cause instanceof DiscoveryFailed && $cause->isPackageOwned()) {
                throw $cause;
            }

            throw $this->failure(
                'CD012',
                DiscoveryPhase::Configuration,
                'The listener iterable could not be materialized; correct its generator or provider before retrying discovery.',
                'listeners',
                'iterable',
                expected: 'iterable<DiscoveryListener>',
                actual: $cause::class,
                cause: $cause,
            );
        }
        $list = [];
        $objects = [];
        foreach ($input as $listener) {
            if (!$listener instanceof DiscoveryListener) {
                throw $this->failure('CD005', DiscoveryPhase::Configuration, 'Every configured listener must implement DiscoveryListener.', 'listener', get_debug_type($listener));
            }
            $id = spl_object_id($listener);
            if (isset($objects[$id])) {
                throw $this->failure('CD006', DiscoveryPhase::Configuration, 'Register each listener object only once.', 'listener', $listener::class);
            }
            $objects[$id] = true;
            $list[] = $listener;
        }
        if ($list === []) {
            throw $this->failure('CD007', DiscoveryPhase::Configuration, 'Pass at least one discovery listener.', 'listeners', 'empty');
        }

        return $list;
    }

    /**
     * @param non-empty-list<DiscoveryListener> $listeners
     * @return array{array<int, DiscoveryListener>, int}
     */
    private function prepareListeners(array $listeners): array
    {
        $discoveryListeners = [];
        $readyListenerCount = 0;

        foreach ($listeners as $index => $listener) {
            if (!$listener instanceof CompiledListener) {
                $discoveryListeners[$index] = $listener;

                continue;
            }

            try {
                $state = $listener->prepare();
            } catch (\Throwable $cause) {
                throw $this->failure(
                    'CD013',
                    DiscoveryPhase::ListenerPreparation,
                    'A compiled listener could not prepare its application-owned result; correct its artifact or cache policy and inspect the protected cause.',
                    'listener',
                    $listener::class,
                    listener: $listener,
                    listenerIndex: $index,
                    cause: $cause,
                );
            }

            if ($state === CompiledListenerState::Ready) {
                ++$readyListenerCount;

                continue;
            }

            $discoveryListeners[$index] = $listener;
        }

        return [$discoveryListeners, $readyListenerCount];
    }

    /**
     * @param non-empty-list<DiscoveryListener> $listeners
     * @return list<non-empty-list<ClassAttributeTarget|MethodAttributeTarget|TypeTarget>>
     */
    private function listenerTargets(array $listeners): array
    {
        $result = [];
        foreach ($listeners as $index => $listener) {
            $targets = [];

            try {
                $reflection = new \ReflectionClass($listener);
                foreach ($reflection->getAttributes() as $attribute) {
                    if (!\in_array($attribute->getName(), [ClassAttributeTarget::class, MethodAttributeTarget::class, TypeTarget::class], true)) {
                        continue;
                    }
                    $target = $attribute->newInstance();
                    if (!$target instanceof ClassAttributeTarget && !$target instanceof MethodAttributeTarget && !$target instanceof TypeTarget) {
                        throw new \LogicException('Unexpected listener target metadata type.');
                    }
                    if ($target instanceof ClassAttributeTarget || $target instanceof MethodAttributeTarget) {
                        $this->assertAttributeType(
                            $target->attribute,
                            $target->mode,
                            $target instanceof ClassAttributeTarget ? \Attribute::TARGET_CLASS : \Attribute::TARGET_METHOD,
                        );
                    } elseif ((!class_exists($target->type) && !interface_exists($target->type)) || trait_exists($target->type) || enum_exists($target->type)) {
                        throw new \InvalidArgumentException('Structural target must be an autoloadable class or interface: ' . $target->type);
                    }
                    $targets[] = $target;
                }
            } catch (\Throwable $cause) {
                throw $this->failure('CD008', DiscoveryPhase::Configuration, 'Listener targets must reference autoloadable attribute, class, or interface types.', 'listener', $listener::class, listener: $listener, listenerIndex: $index, cause: $cause);
            }
            if ($targets === []) {
                throw $this->failure('CD009', DiscoveryPhase::Configuration, 'A discovery listener must declare at least one typed target attribute.', 'listener', $listener::class, listener: $listener, listenerIndex: $index);
            }
            $result[] = $targets;
        }

        return $result;
    }

    /** @param class-string $attribute */
    private function assertAttributeType(string $attribute, AttributeMatchMode $mode, int $location): void
    {
        if ($mode === AttributeMatchMode::InstanceOf) {
            if ((!class_exists($attribute) && !interface_exists($attribute)) || trait_exists($attribute) || enum_exists($attribute)) {
                throw new \InvalidArgumentException('Instance-of attribute target must be an autoloadable class or interface: ' . $attribute);
            }

            return;
        }
        if (!class_exists($attribute) || interface_exists($attribute) || trait_exists($attribute) || enum_exists($attribute)) {
            throw new \InvalidArgumentException('Exact attribute target must be an autoloadable class: ' . $attribute);
        }
        $reflection = new \ReflectionClass($attribute);
        $declarations = $reflection->getAttributes(\Attribute::class);
        if ($declarations === []) {
            throw new \InvalidArgumentException('Target class is not a PHP attribute: ' . $attribute);
        }
        $declaration = $declarations[0]->newInstance();
        if (($declaration->flags & $location) === 0) {
            throw new \InvalidArgumentException('Exact attribute target does not allow the requested declaration location: ' . $attribute);
        }
    }

    /**
     * @param list<SourceCandidate> $candidates
     * @return list<SourceCandidate>
     */
    private function catalog(array $candidates): array
    {
        if ($candidates === []) {
            return [];
        }
        $catalog = [];
        foreach ($candidates as $candidate) {
            $folded = strtolower($candidate->symbol);
            $path = $candidate->sourcePath === null ? null : SourceCollector::canonicalPath($candidate->sourcePath);
            if (isset($catalog[$folded])) {
                $previous = $catalog[$folded];
                if ($previous->symbol === $candidate->symbol && $previous->sourcePath === $path) {
                    continue;
                }

                throw $this->failure('CD020', DiscoveryPhase::CatalogValidation, 'Remove the conflicting duplicate symbol declaration or mapping.', 'symbol', $candidate->symbol, sourcePath: $path, expected: $previous->sourcePath ?? 'autoload', actual: $path ?? 'autoload');
            }
            $catalog[$folded] = new SourceCandidate($candidate->symbol, $path);
        }
        $result = array_values($catalog);
        usort($result, static fn(SourceCandidate $a, SourceCandidate $b): int => [strtolower($a->symbol), $a->symbol, $a->sourcePath ?? ''] <=> [strtolower($b->symbol), $b->symbol, $b->sourcePath ?? '']);

        return $result;
    }

    private function load(SourceCandidate $candidate, SourceCollector $collector): DiscoveredClass
    {
        $actualPath = null;

        try {
            if ($candidate->sourcePath !== null) {
                if (!is_file($candidate->sourcePath) || !is_readable($candidate->sourcePath)) {
                    throw new \RuntimeException('The catalogued source file is not readable.');
                }
                if (!self::symbolExists($candidate->symbol, false)) {
                    require_once $candidate->sourcePath;
                }
                if (!self::symbolExists($candidate->symbol, false)) {
                    throw new \RuntimeException('The catalogued file did not declare the expected symbol.');
                }
            } elseif (!self::symbolExists($candidate->symbol, true)) {
                throw new \RuntimeException('The explicit symbol is not autoloadable.');
            }

            $reflection = new \ReflectionClass($candidate->symbol);
            if ($reflection->getName() !== $candidate->symbol) {
                throw new \RuntimeException('The declared symbol casing differs from the catalog.');
            }
            $file = $reflection->getFileName();
            if (!\is_string($file)) {
                throw new \RuntimeException('Internal and eval symbols are not supported.');
            }
            $actualPath = SourceCollector::canonicalPath($file);
            if ($candidate->sourcePath !== null && $actualPath !== $candidate->sourcePath) {
                throw new \RuntimeException('The loaded symbol came from a different source file.');
            }
            $collector->observeResource($actualPath);

            return new DiscoveredClass($reflection, $actualPath);
        } catch (\Throwable $cause) {
            throw $this->failure('CD021', DiscoveryPhase::Loading, 'Ensure the authoritative file is readable and declares the exact symbol and casing.', 'symbol', $candidate->symbol, sourcePath: $candidate->sourcePath, expected: $candidate->sourcePath, actual: $actualPath, cause: $cause);
        }
    }

    private static function symbolExists(string $symbol, bool $autoload): bool
    {
        return class_exists($symbol, $autoload)
            || interface_exists($symbol, $autoload)
            || trait_exists($symbol, $autoload)
            || enum_exists($symbol, $autoload);
    }

    private function failure(
        string $code,
        DiscoveryPhase $phase,
        string $message,
        string $subjectKind,
        string $subject,
        ?string $sourcePath = null,
        ?DiscoveryListener $listener = null,
        ?int $listenerIndex = null,
        ?string $expected = null,
        ?string $actual = null,
        ?\Throwable $cause = null,
    ): DiscoveryFailed {
        return DiscoveryFailed::fromPackage([new DiscoveryDiagnostic(
            code: $code,
            phase: $phase,
            message: $message,
            subjectKind: $subjectKind,
            subject: $subject,
            sourcePath: $sourcePath,
            listenerClass: $listener === null ? null : $listener::class,
            listenerIndex: $listenerIndex,
            expected: $expected,
            actual: $actual,
            causeClass: $cause === null ? null : $cause::class,
        )], $cause);
    }
}
