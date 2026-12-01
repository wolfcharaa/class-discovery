<?php

declare(strict_types=1);

namespace Wolfcharaa\ClassDiscovery\Bridge\Psr11;

use Psr\Container\ContainerInterface;
use Wolfcharaa\ClassDiscovery\DiscoveryDiagnostic;
use Wolfcharaa\ClassDiscovery\DiscoveryFailed;
use Wolfcharaa\ClassDiscovery\DiscoveryListener;
use Wolfcharaa\ClassDiscovery\DiscoveryPhase;

/**
 * Resolves an explicit ordered listener-ID list through a PSR-11 container.
 *
 * `DiscoveryEngine` materializes this iterable before source collection, so a
 * missing or wrongly typed service fails before filesystem scanning begins.
 * The provider never registers services or resolves discovered classes.
 *
 * @implements \IteratorAggregate<int, DiscoveryListener>
 */
final readonly class PsrContainerListenerProvider implements \IteratorAggregate
{
    /** @param non-empty-list<string> $listenerIds */
    public function __construct(
        private ContainerInterface $container,
        private array $listenerIds,
    ) {
        self::assertListenerIds($listenerIds);
    }

    /** @param array<array-key, mixed> $listenerIds */
    private static function assertListenerIds(array $listenerIds): void
    {
        if ($listenerIds === [] || !array_is_list($listenerIds)) {
            throw new \InvalidArgumentException('PsrContainerListenerProvider requires a non-empty list of listener service IDs.');
        }
        foreach ($listenerIds as $listenerId) {
            if (!\is_string($listenerId) || trim($listenerId) === '') {
                throw new \InvalidArgumentException('PsrContainerListenerProvider requires a non-empty list of listener service IDs.');
            }
        }
    }

    /** @return \Traversable<int, DiscoveryListener> */
    public function getIterator(): \Traversable
    {
        foreach ($this->listenerIds as $index => $id) {
            try {
                $listener = $this->container->get($id);
            } catch (\Throwable $cause) {
                throw DiscoveryFailed::fromPackage([new DiscoveryDiagnostic(
                    code: 'CD001',
                    phase: DiscoveryPhase::Configuration,
                    message: 'A configured listener service could not be resolved; fix its PSR-11 definition or dependencies before retrying discovery.',
                    subjectKind: 'listener_service_id',
                    subject: $id,
                    listenerIndex: $index,
                    expected: DiscoveryListener::class,
                    actual: $cause::class,
                    causeClass: $cause::class,
                )], $cause);
            }
            if (!$listener instanceof DiscoveryListener) {
                throw DiscoveryFailed::fromPackage([new DiscoveryDiagnostic(
                    code: 'CD002',
                    phase: DiscoveryPhase::Configuration,
                    message: 'A configured listener service must implement DiscoveryListener; correct the service binding before retrying discovery.',
                    subjectKind: 'listener_service_id',
                    subject: $id,
                    listenerIndex: $index,
                    expected: DiscoveryListener::class,
                    actual: get_debug_type($listener),
                )]);
            }
            yield $listener;
        }
    }
}
