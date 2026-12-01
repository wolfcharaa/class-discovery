<?php

declare(strict_types=1);

namespace Wolfcharaa\ClassDiscovery;

/**
 * Receives precomputed matches and builds an application-owned result.
 *
 * Implementations declare one or more repeatable `ClassAttributeTarget`,
 * `MethodAttributeTarget`, or `TypeTarget` attributes on the listener class.
 * Targets combine with OR semantics for dispatch: if any target matches a
 * class, the engine calls `listen()` once with every match produced by all of
 * that listener's targets. A listener which requires several target groups at
 * once applies that AND condition to `MatchCollection` before side effects.
 * The engine calls `finalize()` once after every delivery succeeds. A
 * `CompiledListener` which prepares a ready result is skipped for that run.
 * Attribute matches remain reflection metadata until the listener explicitly
 * instantiates them.
 */
interface DiscoveryListener
{
    /** Receives one class and every match requested by this listener. */
    public function listen(DiscoveredClass $class, MatchCollection $matches): void;

    /** Publishes or validates the listener-owned result after discovery delivery. */
    public function finalize(): void;
}
